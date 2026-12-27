<?php

declare(strict_types=1);

namespace DDD\Domain\AI\Repo\DB\Conversations;

use DDD\Domain\AI\Repo\DB\Conversations\PrivateConversationContentMappingTrait;
use DDD\Domain\AI\Entities\Conversations\AIConversation;
use DDD\Domain\AI\Entities\Conversations\ControlPanel\AgentControlPanelStatistics;
use DDD\Domain\AI\Entities\Conversations\ControlPanel\AgentConversationPopulationScope;
use DDD\Domain\AI\Entities\Conversations\ControlPanel\AgentConversationStat;
use DDD\Domain\AI\Entities\Conversations\ControlPanel\AgentConversationStats;
use DDD\Domain\AI\Entities\Conversations\Messages\AIConversationMessage;
use DDD\Domain\AI\Entities\Conversations\Messages\RunSettings;
use DDD\Domain\AI\Entities\Conversations\Scopes\AgentApplicationSqlFilter;
use DDD\Domain\AI\Repo\DB\Conversations\Messages\DBAIConversationMessage;
use DDD\Domain\AI\Repo\DB\Conversations\Messages\DBAIConversationMessageModel;
use DDD\Domain\AI\Entities\UsageLogs\AIUsageBookedCosts;
use DDD\Domain\AI\Entities\Conversations\Usage\AIUsageBookedCostsStoredForm;
use DDD\Domain\AI\Services\AgentSpaces\AgentWorkingContextSchemaService;
use DDD\Domain\AI\Services\Conversations\Rights\AgentAccountRightsService;
use DDD\Domain\Base\Entities\DefaultObject;
use DDD\Infrastructure\Services\DDDService;
use DDD\Domain\Common\Entities\Charts\DateValue;
use DDD\Domain\Common\Entities\Charts\DateValueSequence;
use DDD\Infrastructure\Base\DateTime\Date;
use DDD\Domain\Base\Repo\DB\Attributes\EntityCache;
use DDD\Domain\Base\Repo\DB\DBEntity;
use DDD\Domain\Base\Repo\DB\Doctrine\DoctrineModel;
use DDD\Domain\Base\Repo\DB\Doctrine\DoctrineQueryBuilder;
use DDD\Domain\Base\Repo\DB\Doctrine\EntityManagerFactory;
use DDD\Infrastructure\Base\DateTime\DateTime;
use Doctrine\DBAL\Exception as DBALException;
use Doctrine\DBAL\ParameterType;

/**
 * @method AIConversation find(DoctrineQueryBuilder|string|int $idOrQueryBuilder, bool $useEntityRegistryCache = true, ?DoctrineModel &$loadedOrmInstance = null, bool $deferredCaching = false)
 * @property DBAIConversationModel $ormInstance
 */
#[EntityCache(useExtendedRegistryCache: false, ttl: 0)]
class DBAIConversation extends DBEntity
{
    use PrivateConversationContentMappingTrait;

    /**
     * The read of the row into the entity with the content of a private conversation decoded for the read
     * ({@see PrivateConversationContentMappingTrait}); the model keeps the stored form.
     */
    public function mapToEntity(bool $useEntityRegistryCache = true, array $initiatorClasses = []): ?DefaultObject
    {
        $storedValuesByColumn = $this->decodePrivateContentOfOrmInstanceForRead();
        try {
            return $this->mapToEntityWithPlainContent($useEntityRegistryCache, $initiatorClasses);
        } finally {
            $this->restoreStoredContentOfOrmInstance($storedValuesByColumn);
        }
    }

    /**
     * The write of the entity onto the model with the content of a private conversation encoded
     * ({@see PrivateConversationContentMappingTrait}).
     */
    public function mapToRepository(DefaultObject &$entity, ?array $restrictToPropertyNames = null): bool
    {
        $mapped = $this->mapToRepositoryWithPlainContent($entity, $restrictToPropertyNames);
        if ($mapped) {
            $this->encodePrivateContentOfOrmInstance($entity);
        }
        return $mapped;
    }

    /** @var bool While the write rights are applied: the read rule is the owner rule ({@see self::applyUpdateRightsQuery()}) */
    protected static bool $isApplyingWriteRights = false;

    public const string BASE_ENTITY_CLASS = AIConversation::class;
    public const string BASE_ORM_MODEL = DBAIConversationModel::class;

    /**
     * The account read rights of the conversation's own `accountId` column, through the account-rights service
     * ({@see AgentAccountRightsService::applyConversationReadRights()}: no account → nothing, a full admin → everything,
     * otherwise the account's rows and the conversations of the shared spaces it is a member of; the application's
     * subclass adds its account hierarchy).
     *
     * @param DoctrineQueryBuilder $queryBuilder
     * @return bool
     */
    public static function applyReadRightsQuery(DoctrineQueryBuilder &$queryBuilder): bool
    {
        if (!self::$applyRightsRestrictions) {
            return false;
        }
        /** @var AgentAccountRightsService $agentAccountRightsService */
        $agentAccountRightsService = DDDService::instance()->getService(AgentAccountRightsService::class);
        if (static::$isApplyingWriteRights) {
            return $agentAccountRightsService->applyAccountReadRights($queryBuilder, static::getBaseModelAlias());
        }
        return $agentAccountRightsService->applyConversationReadRights($queryBuilder, static::getBaseModelAlias());
    }

    /**
     * Update and delete through the rights: the owner rule alone ({@see AgentAccountRightsService::applyAccountReadRights()}) —
     * a member of a shared space reads a colleague's conversation, never changes or deletes it.
     *
     * @param DoctrineQueryBuilder $queryBuilder
     * @return bool
     */
    public static function applyUpdateRightsQuery(DoctrineQueryBuilder &$queryBuilder): bool
    {
        $wasApplyingWriteRights = static::$isApplyingWriteRights;
        static::$isApplyingWriteRights = true;
        try {
            return static::applyReadRightsQuery($queryBuilder);
        } finally {
            static::$isApplyingWriteRights = $wasApplyingWriteRights;
        }
    }

    /**
     * The conversation `$aiConversationId` under the write rights (the owner rule of {@see self::applyUpdateRightsQuery()};
     * a member of a shared space who reads a colleague's conversation gets null), read fresh past the entity registry:
     * the lookup of every path that writes into a conversation on a caller's behalf.
     *
     * @param int $aiConversationId
     * @return AIConversation|null
     */
    public function findUnderUpdateRights(int $aiConversationId): ?AIConversation
    {
        $wasApplyingWriteRights = static::$isApplyingWriteRights;
        static::$isApplyingWriteRights = true;
        try {
            $aIConversation = $this->find($aiConversationId, false);
        } finally {
            static::$isApplyingWriteRights = $wasApplyingWriteRights;
        }
        return $aIConversation instanceof AIConversation ? $aIConversation : null;
    }

    /**
     * The loaded row's overhead costs come from the column's keyed form ({@see AIUsageBookedCostsStoredForm}): the
     * per-scope amounts land in {@see AIUsageBookedCosts::$scopeBookedCosts}.
     */
    protected function mapToEntityWithPlainContent(bool $useEntityRegistryCache = true, array $initiatorClasses = []): ?DefaultObject
    {
        $aIConversation = parent::mapToEntity($useEntityRegistryCache, $initiatorClasses);
        if ($aIConversation instanceof AIConversation) {
            $this->mapOverheadBookedCostsColumnToEntity($aIConversation);
        }
        return $aIConversation;
    }

    /**
     * Writes the overhead costs in the column's keyed form ({@see AIUsageBookedCostsStoredForm::buildKeyedForm()}),
     * the form the atomic increment of {@see \DDD\Domain\AI\Services\Conversations\AIConversationsService::addOverheadCostsToConversation()}
     * adds to. Every other property maps as usual.
     */
    public function mapPropertyToRepository(DefaultObject &$entity, string $propertyName): void
    {
        parent::mapPropertyToRepository($entity, $propertyName);
        if (
            $propertyName === 'overheadBookedCosts'
            && $entity instanceof AIConversation
            && isset($entity->overheadBookedCosts)
        ) {
            $this->ormInstance->overheadBookedCosts = AIUsageBookedCostsStoredForm::buildKeyedForm($entity->overheadBookedCosts);
        }
    }

    /** The overhead costs of the loaded row, read from the column in either stored form; a NULL column stays null. */
    /**
     * Before the mapping, the two indexed columns are derived from the documents they copy
     * ({@see self::deriveIndexedMarksFromDocuments()}), so no writer can store a run setting or a stamp without its
     * column.
     *
     * @param DefaultObject $entity
     * @param string[]|null $restrictToPropertyNames
     * @return bool
     */
    protected function mapToRepositoryWithPlainContent(DefaultObject &$entity, ?array $restrictToPropertyNames = null): bool
    {
        if ($entity instanceof AIConversation) {
            $this->deriveIndexedMarksFromDocuments($entity);
            if ($restrictToPropertyNames !== null) {
                $restrictToPropertyNames = static::addIndexedMarkPropertyNames($restrictToPropertyNames);
            }
        }
        $mapped = parent::mapToRepository($entity, $restrictToPropertyNames);
        // before the DDL of an added column (the working context) the write leaves it out
        if (isset($this->ormInstance)) {
            static::getAddedColumnsSchemaService()->removeMissingColumnsFromModel($this->ormInstance);
        }
        return $mapped;
    }

    /**
     * The schema probe of the columns the conversation table gained after its first release (the working context,
     * {@see AgentWorkingContextSchemaService}): before their DDL a read selects only the columns the table has and the
     * new properties keep their entity defaults, a write leaves them out. Nothing changes once the schema is complete.
     */
    public static function getAddedColumnsSchemaService(): AgentWorkingContextSchemaService
    {
        /** @var AgentWorkingContextSchemaService $agentWorkingContextSchemaService */
        $agentWorkingContextSchemaService = DDDService::instance()->getService(AgentWorkingContextSchemaService::class);
        return $agentWorkingContextSchemaService;
    }

    /** A read selects only the columns the table has (before the DDL of an added column). */
    protected function buildFindQueryBuilder(DoctrineQueryBuilder|string|int $idOrQueryBuilder): DoctrineQueryBuilder
    {
        $queryBuilder = parent::buildFindQueryBuilder($idOrQueryBuilder);
        static::getAddedColumnsSchemaService()->narrowSelectToStoredColumns($queryBuilder, static::BASE_ORM_MODEL);
        return $queryBuilder;
    }

    /** A column the table does not have yet is not mapped: the entity keeps its default. */
    public function mapPropertyToEntity(
        DefaultObject &$entity,
        string $propertyName,
        array $initiatorClasses = [],
        bool $useEntityRegistryCache = true
    ) {
        if (static::getAddedColumnsSchemaService()->isMissingColumnOfModel(static::BASE_ORM_MODEL, $propertyName)) {
            return;
        }
        return parent::mapPropertyToEntity($entity, $propertyName, $initiatorClasses, $useEntityRegistryCache);
    }

    /**
     * A partial write of `runSettings` also writes `evalRun`, one of `agentWorkingState` also `environment`: the
     * columns follow the documents in the same statement.
     *
     * @param DefaultObject $entity
     * @param string ...$propertyNames
     * @return int|null
     */
    public function updatePartialIgnoringRights(DefaultObject &$entity, string ...$propertyNames): ?int
    {
        if ($entity instanceof AIConversation) {
            $propertyNames = static::addIndexedMarkPropertyNames($propertyNames);
        }
        return parent::updatePartialIgnoringRights($entity, ...$propertyNames);
    }

    /**
     * The property names of a partial write plus the indexed marks of the documents it names.
     *
     * @param string[] $propertyNames
     * @return string[]
     */
    public static function addIndexedMarkPropertyNames(array $propertyNames): array
    {
        if (in_array('runSettings', $propertyNames, true) && !in_array('evalRun', $propertyNames, true)) {
            $propertyNames[] = 'evalRun';
        }
        if (in_array('agentWorkingState', $propertyNames, true) && !in_array('environment', $propertyNames, true)) {
            $propertyNames[] = 'environment';
        }
        return $propertyNames;
    }

    /**
     * `evalRun` = the run settings' eval mark whenever the run settings are loaded; `environment` = the working state's
     * stamp when the entity carries one and no column value yet (the column is never cleared by a working-state slice
     * without a stamp).
     */
    protected function deriveIndexedMarksFromDocuments(AIConversation $aIConversation): void
    {
        if (isset($aIConversation->runSettings)) {
            $aIConversation->evalRun = $aIConversation->isEvalRun();
        }
        $environmentStamp = $aIConversation->getAgentWorkingState()?->environment;
        if ($environmentStamp !== null && $environmentStamp !== '' && ($aIConversation->environment ?? null) === null) {
            $aIConversation->environment = $environmentStamp;
        }
    }

    protected function mapOverheadBookedCostsColumnToEntity(AIConversation $aIConversation): void
    {
        if (!isset($this->ormInstance->overheadBookedCosts)) {
            return;
        }
        $overheadBookedCostsColumnValue = $this->ormInstance->overheadBookedCosts;
        if (is_string($overheadBookedCostsColumnValue)) {
            $overheadBookedCostsColumnValue = json_decode($overheadBookedCostsColumnValue);
        }
        if (!is_array($overheadBookedCostsColumnValue) && !is_object($overheadBookedCostsColumnValue)) {
            return;
        }
        $aIConversation->overheadBookedCosts = AIUsageBookedCostsStoredForm::buildBookedCostsFromStoredForm($overheadBookedCostsColumnValue);
    }

    /**
     * Override point: the join and the condition that leave test accounts out of the statistics readers
     * ({@see findConversationCountsPerBucket()}, {@see findActiveAccountCountsPerBucket()},
     * {@see findEarliestConversationDate()}). The statements name the conversation table `conversation`; the account of
     * a conversation is `conversation.accountId`.
     *
     * The package knows no account table, so the default is the empty filter and `$excludeTestUsers` changes nothing.
     * An application that marks test accounts returns its join and condition from its same-path subclass. Keep both
     * tolerant of a conversation without an account (a LEFT JOIN and an `IS NULL OR …` condition): only a row that is
     * proven to belong to a test account may be dropped. An application that runs on PostgreSQL writes its identifiers
     * in backticks, as the statements here do: an unquoted camelCase name is read in lower case there.
     *
     * @return AgentApplicationSqlFilter
     */
    protected function buildTestAccountsExclusionSqlFilter(): AgentApplicationSqlFilter
    {
        return AgentApplicationSqlFilter::none();
    }

    /**
     * Builds the SQL for {@see findConversationCountsPerBucket()}.
     *
     * The bucket key is the bucket's START DATE in both granularities — the calendar day, or the ISO week's
     * Monday — which is exactly what the KPI cube's period buckets carry as `startDate`, so a caller can re-key
     * the result onto its own period keys without a second lookup.
     *
     * BOTH customer-scoping predicates are NULL-TOLERANT on purpose — only a row we can positively prove is
     * out of scope is dropped: an account-less conversation (admin/ephemeral) is neither the excluded account
     * nor a test account, and a bare `accountId <> :excludedAccountId` / an INNER join on an account table would silently
     * drop it. Hence the explicit `IS NULL OR` and the LEFT JOIN.
     *
     * Every column is table-qualified because the optional join makes bare column names ambiguous.
     *
     * Pure: depends only on its arguments, performs no DB access.
     *
     * @param bool $byWeek Bucket by the ISO week's Monday instead of the calendar day.
     * @param bool $filterByExcludedAccount Add the `:excludedAccountId` predicate.
     * @param bool $excludeTestUsers Add the application's test account filter
     * ({@see buildTestAccountsExclusionSqlFilter()}; empty in the package) — what makes this an aggregate CUSTOMER figure.
     * @param AgentConversationPopulationScope|null $populationScope Only the conversations of this scope; null = every
     * conversation.
     */
    protected function buildConversationCountsPerBucketSql(
        bool $byWeek,
        bool $filterByExcludedAccount,
        bool $excludeTestUsers,
        ?AgentConversationPopulationScope $populationScope = null
    ): string {
        $tableName = DBAIConversationModel::getTableName();
        $bucketExpression = EntityManagerFactory::getDialect()->dateBucket('`conversation`.`created`', $byWeek ? 'week' : 'day');
        $excludedAccountFilter = $filterByExcludedAccount
            ? 'AND (`conversation`.`accountId` IS NULL OR `conversation`.`accountId` <> :excludedAccountId)'
            : '';
        $testAccountsFilter = $excludeTestUsers ? $this->buildTestAccountsExclusionSqlFilter() : AgentApplicationSqlFilter::none();
        $testUserJoin = $testAccountsFilter->joinSql;
        $testUserFilter = $testAccountsFilter->getConditionSqlConnectedByAnd();
        $populationFilter = $populationScope !== null ? 'AND ' . $populationScope->buildMembershipConditionSql('`conversation`.`id`') : '';

        // Grouped by the bucket expression itself, not by its alias: a column named like the alias in a table the
        // application joins would otherwise take its place.
        return <<<SQL
            SELECT
                $bucketExpression AS `bucket`,
                COUNT(*) AS `conversationCount`
            FROM `$tableName` `conversation`
            $testUserJoin
            WHERE `conversation`.`created` >= :from
            AND `conversation`.`created` <= :to
            AND `conversation`.`delegatedFromMessageId` IS NULL
            $excludedAccountFilter
            $testUserFilter
            $populationFilter
            GROUP BY $bucketExpression
            ORDER BY `bucket` ASC
        SQL;
    }

    /**
     * Builds the SQL for {@see findEarliestConversationDate()}: `MIN(created)` under exactly the customer
     * scoping {@see buildConversationCountsPerBucketSql()} applies, so the date it returns is the first
     * bucket that reader could ever have reported a count for.
     *
     * Pure: depends only on its arguments, performs no DB access.
     *
     * @param bool $filterByExcludedAccount Add the `:excludedAccountId` predicate.
     * @param bool $excludeTestUsers Add the application's test account filter ({@see buildTestAccountsExclusionSqlFilter()}).
     */
    protected function buildEarliestConversationDateSql(
        bool $filterByExcludedAccount,
        bool $excludeTestUsers
    ): string {
        $tableName = DBAIConversationModel::getTableName();
        $excludedAccountFilter = $filterByExcludedAccount
            ? 'AND (`conversation`.`accountId` IS NULL OR `conversation`.`accountId` <> :excludedAccountId)'
            : '';
        $testAccountsFilter = $excludeTestUsers ? $this->buildTestAccountsExclusionSqlFilter() : AgentApplicationSqlFilter::none();
        $testUserJoin = $testAccountsFilter->joinSql;
        $testUserFilter = $testAccountsFilter->getConditionSqlConnectedByAnd();

        return <<<SQL
            SELECT MIN(`conversation`.`created`) AS `earliestConversationCreated`
            FROM `$tableName` `conversation`
            $testUserJoin
            WHERE `conversation`.`delegatedFromMessageId` IS NULL
            $excludedAccountFilter
            $testUserFilter
        SQL;
    }

    /**
     * The earliest date the agent conversation records reach back to under the SAME customer scoping as
     * {@see findConversationCountsPerBucket()} — or `null` when no conversation matches at all.
     *
     * WHY THE KPI CUBE NEEDS THIS. The dashboard's agent section composes two sources with DIFFERENT
     * history depth: cost, tokens and operations come from the usage log, which predates the agent,
     * while `activeAccounts` and `conversationsStarted` come from these conversation tables. The two
     * per-bucket readers `GROUP BY bucket`, so a bucket with no rows is OMITTED rather than reported
     * as zero — which makes "the agent served nobody that week" and "these tables do not reach back
     * that far" indistinguishable downstream. Both currently render as a flat `0` next to a
     * five-figure operation count. This date is the fact that separates them.
     *
     * `MIN(conversation.created)` is a sound lower bound for BOTH figures: a user message cannot exist
     * without its owning conversation, so no user message predates the first conversation either.
     *
     * Uncached, like the two per-bucket readers it accompanies — one indexed `MIN()` over a single
     * column, and there is no cached payload here to fork per test-user toggle.
     *
     * @param int|null $excludedAccountId Account id to leave out — see {@see findConversationCountsPerBucket()}.
     * @param bool $excludeTestUsers Leave test accounts out — see {@see findConversationCountsPerBucket()}.
     * @throws DBALException
     */
    public function findEarliestConversationDate(
        ?int $excludedAccountId = null,
        bool $excludeTestUsers = false
    ): ?Date {
        $connection = EntityManagerFactory::getInstance()->getConnection();

        $statement = $connection->prepare(
            $this->buildEarliestConversationDateSql($excludedAccountId !== null, $excludeTestUsers)
        );
        if ($excludedAccountId !== null) {
            $statement->bindValue('excludedAccountId', $excludedAccountId, ParameterType::INTEGER);
        }

        $earliestConversationCreated = $statement->executeQuery()->fetchOne();
        if ($earliestConversationCreated === false || $earliestConversationCreated === null) {
            return null;
        }

        return Date::fromString(substr((string)$earliestConversationCreated, 0, 10));
    }

    /**
     * FLEET-WIDE conversation starts per time bucket for the agent admin control panel, as a chart-ready
     * {@see DateValueSequence}: `COUNT(*)` over the agent conversation table grouped by calendar day or ISO week
     * (`$byWeek` — bucket keyed by the week's Monday). Delegation children are EXCLUDED
     * (`delegatedFromMessageId IS NULL`) — a customer conversation that fans out into 6 sub-agents is still ONE
     * conversation in the volume trend. Buckets ascending.
     *
     * @param int|null $excludedAccountId Account id to leave out (the admin AI usage KPI dashboard passes the
     * internal-provisioning account, which every other customer figure excludes); `null` counts every account,
     * the pre-existing control-panel behaviour.
     * @param bool $excludeTestUsers Leave test accounts out — what turns this fleet-wide figure into a CUSTOMER
     * figure, matching every aggregate reader on the host's AI usage log. Off by
     * default so the control panel's fleet view is unchanged.
     * @param AgentConversationPopulationScope|null $populationScope Only the conversations of this scope (the
     * environment of the process without evaluation runs, for the control panel); null = every conversation of the
     * table, as before.
     * @throws DBALException
     */
    public function findConversationCountsPerBucket(
        DateTime $from,
        DateTime $to,
        bool $byWeek = false,
        ?int $excludedAccountId = null,
        bool $excludeTestUsers = false,
        ?AgentConversationPopulationScope $populationScope = null
    ): DateValueSequence {
        $connection = EntityManagerFactory::getInstance()->getConnection();

        $statement = $connection->prepare(
            $this->buildConversationCountsPerBucketSql($byWeek, $excludedAccountId !== null, $excludeTestUsers, $populationScope)
        );
        $statement->bindValue('from', $from->format('Y-m-d H:i:s'));
        $statement->bindValue('to', $to->format('Y-m-d H:i:s'));
        if ($excludedAccountId !== null) {
            $statement->bindValue('excludedAccountId', $excludedAccountId, ParameterType::INTEGER);
        }
        foreach ($populationScope?->getSqlParameters() ?? [] as $parameterName => $parameterValue) {
            $statement->bindValue($parameterName, $parameterValue);
        }

        $conversationsPerBucket = new DateValueSequence(AgentControlPanelStatistics::METRIC_CONVERSATIONS);
        foreach ($statement->executeQuery()->fetchAllAssociative() as $countRow) {
            $conversationCountDateValue = new DateValue();
            $conversationCountDateValue->x = Date::fromString((string)$countRow['bucket']);
            $conversationCountDateValue->y = (float)$countRow['conversationCount'];
            $conversationsPerBucket->add($conversationCountDateValue);
        }
        return $conversationsPerBucket;
    }

    /**
     * Builds the SQL for {@see findActiveAccountCountsPerBucket()}. Same bucket-key and NULL-tolerant
     * customer-scoping rules as {@see buildConversationCountsPerBucketSql()}, with the account read through the
     * owning conversation (`conversation.accountId`).
     *
     * Pure: depends only on its arguments, performs no DB access.
     *
     * @param bool $byWeek Bucket by the ISO week's Monday instead of the calendar day.
     * @param bool $filterByExcludedAccount Add the `:excludedAccountId` predicate.
     * @param bool $excludeTestUsers Add the application's test account filter ({@see buildTestAccountsExclusionSqlFilter()}).
     * @param AgentConversationPopulationScope|null $populationScope Only the messages of the conversations of this
     * scope; null = every conversation.
     */
    protected function buildActiveAccountCountsPerBucketSql(
        bool $byWeek,
        bool $filterByExcludedAccount,
        bool $excludeTestUsers,
        ?AgentConversationPopulationScope $populationScope = null
    ): string {
        $conversationsTableName = DBAIConversationModel::getTableName();
        $messagesTableName = DBAIConversationMessageModel::getTableName();
        $bucketExpression = EntityManagerFactory::getDialect()->dateBucket('`message`.`created`', $byWeek ? 'week' : 'day');
        $excludedAccountFilter = $filterByExcludedAccount
            ? 'AND (`conversation`.`accountId` IS NULL OR `conversation`.`accountId` <> :excludedAccountId)'
            : '';
        $testAccountsFilter = $excludeTestUsers ? $this->buildTestAccountsExclusionSqlFilter() : AgentApplicationSqlFilter::none();
        $testUserJoin = $testAccountsFilter->joinSql;
        $testUserFilter = $testAccountsFilter->getConditionSqlConnectedByAnd();
        $populationFilter = $populationScope !== null ? 'AND ' . $populationScope->buildMembershipConditionSql('`message`.`aiConversationId`') : '';

        return <<<SQL
            SELECT
                $bucketExpression AS `bucket`,
                COUNT(DISTINCT `conversation`.`accountId`) AS `activeAccountCount`
            FROM `$messagesTableName` `message`
            JOIN `$conversationsTableName` `conversation` ON `conversation`.`id` = `message`.`aiConversationId`
            $testUserJoin
            WHERE `message`.`created` >= :from
            AND `message`.`created` <= :to
            AND `message`.`authorType` = :authorType
            $excludedAccountFilter
            $testUserFilter
            $populationFilter
            GROUP BY $bucketExpression
            ORDER BY `bucket` ASC
        SQL;
    }

    /**
     * ACTIVE accounts per time bucket for the agent admin control panel, as a chart-ready
     * {@see DateValueSequence} — the agreed active-user definition: an ACCOUNT that SENT at least one user message
     * in the bucket (`authorType = 'USER'` on the message, account via the owning conversation).
     * `COUNT(DISTINCT accountId)` per calendar day, or per ISO week (`$byWeek`, keyed by the week's Monday) — the
     * weekly number is a REAL distinct count over the week, never a sum of daily counts. Buckets ascending.
     *
     * @param int|null $excludedAccountId Account id to leave out — see {@see findConversationCountsPerBucket()}.
     * @param bool $excludeTestUsers Leave test accounts out — see {@see findConversationCountsPerBucket()}.
     * @param AgentConversationPopulationScope|null $populationScope Only the conversations of this scope — see
     * {@see findConversationCountsPerBucket()}.
     * @throws DBALException
     */
    public function findActiveAccountCountsPerBucket(
        DateTime $from,
        DateTime $to,
        bool $byWeek = false,
        ?int $excludedAccountId = null,
        bool $excludeTestUsers = false,
        ?AgentConversationPopulationScope $populationScope = null
    ): DateValueSequence {
        $connection = EntityManagerFactory::getInstance()->getConnection();

        $statement = $connection->prepare(
            $this->buildActiveAccountCountsPerBucketSql($byWeek, $excludedAccountId !== null, $excludeTestUsers, $populationScope)
        );
        $statement->bindValue('from', $from->format('Y-m-d H:i:s'));
        $statement->bindValue('to', $to->format('Y-m-d H:i:s'));
        $statement->bindValue('authorType', AIConversationMessage::AUTHOR_USER);
        if ($excludedAccountId !== null) {
            $statement->bindValue('excludedAccountId', $excludedAccountId, ParameterType::INTEGER);
        }
        foreach ($populationScope?->getSqlParameters() ?? [] as $parameterName => $parameterValue) {
            $statement->bindValue($parameterName, $parameterValue);
        }

        $activeAccountsPerBucket = new DateValueSequence(AgentControlPanelStatistics::METRIC_ACTIVE_ACCOUNTS);
        foreach ($statement->executeQuery()->fetchAllAssociative() as $activeAccountsRow) {
            $activeAccountCountDateValue = new DateValue();
            $activeAccountCountDateValue->x = Date::fromString((string)$activeAccountsRow['bucket']);
            $activeAccountCountDateValue->y = (float)$activeAccountsRow['activeAccountCount'];
            $activeAccountsPerBucket->add($activeAccountCountDateValue);
        }
        return $activeAccountsPerBucket;
    }

    /**
     * The TOP conversations of a range for the agent admin control panel, as the
     * {@see AgentConversationStats} set — per ROOT conversation the whole TREE's totals (delegation children folded
     * in via `COALESCE(rootConversationId, id)`, so a fork-join's spend lands on the customer conversation that
     * caused it): message count, tokens, cost. Ordered by one of the whitelisted columns (default: costliest
     * first), limited (default 50) — the "which conversations are expensive/long" breakdown, each row linkable to
     * the admin inspector. Counts the rows written within the range that are not truncated: a branch soft-deleted by an
     * edit or a rewind is no longer part of the conversation, as in the conversation's own totals.
     *
     * @param string $orderBy 'totalCostInUSD' | 'totalTokens' | 'messageCount' (whitelisted; anything else falls back to cost)
     * @param AgentConversationPopulationScope|null $populationScope Only the conversations of this scope — see
     * {@see findConversationCountsPerBucket()}.
     * @throws DBALException
     */
    public function findTopConversationStats(
        DateTime $from,
        DateTime $to,
        string $orderBy = 'totalCostInUSD',
        int $limit = 50,
        ?AgentConversationPopulationScope $populationScope = null
    ): AgentConversationStats {
        $connection = EntityManagerFactory::getInstance()->getConnection();
        $conversationsTableName = DBAIConversationModel::getTableName();
        $messagesTableName = DBAIConversationMessageModel::getTableName();

        // Whitelist — $orderBy is interpolated into SQL, so it must never pass through unchecked.
        $orderByColumn = in_array($orderBy, ['totalCostInUSD', 'totalTokens', 'messageCount'], true)
            ? $orderBy
            : 'totalCostInUSD';
        $limit = max(1, min(200, $limit));
        $messageCostInUSDSql = DBAIConversationMessage::buildCostInUSDIncludingToolCallExecutionSql('message');

        // A tree = the root, its delegation children and its supervisor conversation (supervisedConversationId). The
        // overhead costs (AIConversation::$overheadCostsInUSD — decision calls, summary, compaction, …) are added per
        // tree OUTSIDE the message join, which would repeat a conversation's overhead once per message row — and only
        // for the ranked rows: the inner query ranks and limits by the message cost (overhead is ~5 % of it), so the
        // per-tree overhead lookup runs at most $limit times instead of once per tree of the range.
        $innerOrderByColumn = $orderByColumn === 'totalCostInUSD' ? 'messageCostInUSD' : $orderByColumn;
        $populationFilter = $populationScope !== null ? 'AND ' . $populationScope->buildMembershipConditionSql('`message`.`aiConversationId`') : '';
        // The overhead of a tree is read with three lookups, each over one index: one OR over the three columns is
        // about five times slower per row. The inner query groups by the root row itself — the join condition makes
        // its id the tree's id — because the name `rootConversationId` is also a column of both joined tables.
        $sql = <<<SQL
            SELECT `tree`.*,
                `tree`.`messageCostInUSD`
                    + COALESCE((SELECT `rootOfTree`.`overheadCostsInUSD` FROM `$conversationsTableName` `rootOfTree` WHERE `rootOfTree`.`id` = `tree`.`rootConversationId`), 0)
                    + COALESCE((SELECT SUM(`childOfTree`.`overheadCostsInUSD`) FROM `$conversationsTableName` `childOfTree` WHERE `childOfTree`.`rootConversationId` = `tree`.`rootConversationId`), 0)
                    + COALESCE((SELECT SUM(`supervisorOfTree`.`overheadCostsInUSD`) FROM `$conversationsTableName` `supervisorOfTree` WHERE `supervisorOfTree`.`supervisedConversationId` = `tree`.`rootConversationId`), 0)
                    AS `totalCostInUSD`
            FROM (
                SELECT
                    `root`.`id` AS `rootConversationId`,
                    `root`.`accountId` AS `accountId`,
                    `root`.`agentSpaceId` AS `agentSpaceId`,
                    `root`.`created` AS `rootCreated`,
                    COUNT(`message`.`id`) AS `messageCount`,
                    SUM(COALESCE(`message`.`inputTokens`, 0) + COALESCE(`message`.`outputTokens`, 0)) AS `totalTokens`,
                    SUM($messageCostInUSDSql) AS `messageCostInUSD`
                FROM `$messagesTableName` `message`
                JOIN `$conversationsTableName` `conversation` ON `conversation`.`id` = `message`.`aiConversationId`
                JOIN `$conversationsTableName` `root` ON `root`.`id` = COALESCE(`conversation`.`rootConversationId`, `conversation`.`supervisedConversationId`, `conversation`.`id`)
                WHERE `message`.`created` >= :from
                AND `message`.`created` <= :to
                AND `message`.`truncatedAt` IS NULL
                $populationFilter
                GROUP BY `root`.`id`, `root`.`accountId`, `root`.`agentSpaceId`, `root`.`created`
                ORDER BY `$innerOrderByColumn` DESC
                LIMIT $limit
            ) `tree`
            ORDER BY `$orderByColumn` DESC
        SQL;

        $statement = $connection->prepare($sql);
        $statement->bindValue('from', $from->format('Y-m-d H:i:s'));
        $statement->bindValue('to', $to->format('Y-m-d H:i:s'));
        foreach ($populationScope?->getSqlParameters() ?? [] as $parameterName => $parameterValue) {
            $statement->bindValue($parameterName, $parameterValue);
        }

        $agentConversationStats = AgentConversationStats::newInstance();
        foreach ($statement->executeQuery()->fetchAllAssociative() as $conversationStatRow) {
            $agentConversationStat = AgentConversationStat::newInstance();
            $agentConversationStat->conversationId = (int)$conversationStatRow['rootConversationId'];
            $agentConversationStat->accountId = (int)$conversationStatRow['accountId'];
            $agentConversationStat->agentSpaceId = $conversationStatRow['agentSpaceId'] !== null ? (int)$conversationStatRow['agentSpaceId'] : null;
            $agentConversationStat->messageCount = (int)$conversationStatRow['messageCount'];
            $agentConversationStat->totalTokens = (int)$conversationStatRow['totalTokens'];
            $agentConversationStat->totalCostInUSD = round((float)$conversationStatRow['totalCostInUSD'], 4);
            $agentConversationStat->created = $conversationStatRow['rootCreated'] !== null
                ? new DateTime((string)$conversationStatRow['rootCreated'])
                : null;
            $agentConversationStats->add($agentConversationStat);
        }
        return $agentConversationStats;
    }

    /**
     * DISTINCT active accounts over ONE window for the agent admin control panel (the WAU/MAU number): accounts that
     * sent at least one user message between `$from` and `$to` (same active-user definition as
     * {@see self::findActiveAccountCountsPerDay()}).
     *
     * @param AgentConversationPopulationScope|null $populationScope Only the conversations of this scope — see
     * {@see findConversationCountsPerBucket()}.
     * @throws DBALException
     */
    public function countDistinctActiveAccounts(DateTime $from, DateTime $to, ?AgentConversationPopulationScope $populationScope = null): int
    {
        $connection = EntityManagerFactory::getInstance()->getConnection();
        $conversationsTableName = DBAIConversationModel::getTableName();
        $messagesTableName = DBAIConversationMessageModel::getTableName();
        $populationFilter = $populationScope !== null ? 'AND ' . $populationScope->buildMembershipConditionSql('`message`.`aiConversationId`') : '';

        $sql = <<<SQL
            SELECT COUNT(DISTINCT `conversation`.`accountId`)
            FROM `$messagesTableName` `message`
            JOIN `$conversationsTableName` `conversation` ON `conversation`.`id` = `message`.`aiConversationId`
            WHERE `message`.`created` >= :from
            AND `message`.`created` <= :to
            AND `message`.`authorType` = :authorType
            $populationFilter
        SQL;

        $statement = $connection->prepare($sql);
        $statement->bindValue('from', $from->format('Y-m-d H:i:s'));
        $statement->bindValue('to', $to->format('Y-m-d H:i:s'));
        $statement->bindValue('authorType', AIConversationMessage::AUTHOR_USER);
        foreach ($populationScope?->getSqlParameters() ?? [] as $parameterName => $parameterValue) {
            $statement->bindValue($parameterName, $parameterValue);
        }

        return (int)$statement->executeQuery()->fetchOne();
    }
}