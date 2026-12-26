<?php

declare(strict_types=1);

namespace DDD\Domain\AI\Repo\DB\Conversations;

use DDD\Domain\AI\Entities\AgentSpaces\Anchors\AgentSpaceAnchor;
use DDD\Domain\AI\Repo\DB\Connections\AgentConnectionAddedColumnsRepoSetTrait;
use DDD\Domain\AI\Entities\AgentSpaces\Anchors\AgentSpaceConversationsFilter;
use DDD\Domain\AI\Entities\AgentSpaces\Anchors\AgentSpaceKindConversationCounts;
use DDD\Domain\Common\Entities\Accounts\Account;
use DDD\Infrastructure\Services\AuthService;
use DDD\Domain\AI\Services\AgentSpaces\AgentSpaceAnchorsService;
use DDD\Domain\AI\Entities\AgentSpaces\AgentSpace;
use DDD\Domain\AI\Entities\AgentSpaces\AgentSpaceSqlCondition;
use DDD\Domain\AI\Entities\Conversations\AIConversation;
use DDD\Domain\AI\Entities\Conversations\AIConversations;
use DDD\Domain\AI\Entities\Conversations\Purposes\AIConversationPurpose;
use DDD\Domain\AI\Entities\Conversations\Subjects\AIConversationSubject;
use DDD\Domain\AI\Entities\Conversations\Summaries\AIConversationSummaryBackfillScope;
use DDD\Domain\AI\Entities\Conversations\Messages\AIConversationMessage;
use DDD\Domain\AI\Repo\DB\Conversations\Messages\DBAIConversationMessageModel;
use DDD\Domain\AI\Services\AgentSpaces\AgentSpacesService;
use DDD\Domain\AI\Services\Conversations\AIConversationSubjectBindingsService;
use DDD\Domain\AI\Services\Conversations\AIConversationWorkedSubjectsService;
use DDD\Domain\AI\Services\Conversations\Environments\AgentEnvironmentNamesService;
use DDD\Domain\AI\Services\Conversations\Rights\AgentAccountRightsService;
use DDD\Domain\Base\Repo\DB\Attributes\EntityCache;
use DDD\Domain\Base\Repo\DB\DBEntitySet;
use DDD\Domain\Base\Repo\DB\Doctrine\EntityManagerFactory;
use DDD\Domain\AI\Entities\Connections\AgentConnectionsConfiguration;
use DDD\Domain\AI\Repo\DB\Connections\DBAgentConnectionThreadModel;
use DDD\Domain\Base\Repo\DB\Doctrine\DoctrineQueryBuilder;
use DDD\Infrastructure\Base\DateTime\DateTime;
use DDD\Infrastructure\Exceptions\BadRequestException;
use DDD\Infrastructure\Exceptions\InternalErrorException;
use DDD\Infrastructure\Services\DDDService;
use Psr\Cache\InvalidArgumentException;
use ReflectionException;

/**
 * @method AIConversations find(DoctrineQueryBuilder $queryBuilder = null, $useEntityRegistrCache = true)
 */
#[EntityCache(useExtendedRegistryCache: false, ttl: 0)]
class DBAIConversations extends DBEntitySet
{
    /** A list reads only the columns the table has while the DDL of an added column (the working context) is missing. */
    use AgentConnectionAddedColumnsRepoSetTrait;

    public const string BASE_REPO_CLASS = DBAIConversation::class;
    public const string BASE_ENTITY_SET_CLASS = AIConversations::class;

    /**
     * The SQL predicate that keeps a reaper read to the conversations of ONE environment (`$alias` = the conversations
     * table alias, `:environment` bound by the caller). The environment is the column `environment` (written by the won
     * run claim and by every write of the repository); a row whose column is still empty falls back to the stamp in
     * `agentWorkingState` (rows written before the column existed, until `app:agent:backfill-conversation-environment`
     * has copied every stamp). Rows without either were never driven since the stamp exists; only production treats
     * them as its own, so no conversation is orphaned. The alias and the columns are written in backticks, so a
     * statement that defines the alias writes it in backticks too.
     */
    public static function buildEnvironmentPredicate(string $alias, string $environment): string
    {
        $environmentStampSql = '(' . EntityManagerFactory::getDialect()->jsonFieldText('`' . $alias . '`.`agentWorkingState`', 'environment') . ')';
        // COALESCE reads the JSON stamp only for a row whose column is empty
        $environmentSql = '`' . $alias . '`.`environment`, ' . $environmentStampSql;
        return $environment === AgentEnvironmentNamesService::ENVIRONMENT_PRODUCTION
            ? "COALESCE({$environmentSql}, :environment) = :environment"
            : "COALESCE({$environmentSql}) = :environment";
    }

    /**
     * The SQL predicate that keeps evaluation runs out (`$alias` = the conversations table alias): the column
     * `evalRun`, the copy of the conversation's own `runSettings.evalRun` (stamped by the eval runner) that every write
     * of the repository keeps. Used e.g. by the owed-turn recovery: an eval drives its own turns; a lost re-fire is the
     * case's failure, never a turn the cron resumes — on a workspace whose re-fire fails, the failure path re-stamps
     * `agentTurnOwedAt` every tick and the tree never ages out of the eval purge.
     *
     * A row is an eval run when EITHER mark says so: the column, or the JSON mark `runSettings.evalRun` itself. Rows
     * written before the column existed carry only the JSON mark (the column was added as false) until
     * `app:agent:backfill-conversation-environment` has copied it; they stay out without that step. The index enters
     * through the column; the JSON mark is read only on the rows the column lets through.
     */
    public static function buildNotAnEvalRunPredicate(string $alias): string
    {
        $sqlDialect = EntityManagerFactory::getDialect();
        $evalRunMarkSql = '(' . $sqlDialect->jsonFieldText('`' . $alias . '`.`runSettings`', 'evalRun') . ')';
        return '(`' . $alias . '`.`evalRun` = ' . $sqlDialect->boolLiteral(false)
            . " AND ({$evalRunMarkSql} IS NULL OR {$evalRunMarkSql} <> 'true'))";
    }

    /**
     * The SQL predicate that is true for a conversation whose content is private (`$alias` = the conversations table
     * alias): the JSON mark `contextRetentionSettings.isContentPrivate` ({@see \DDD\Domain\AI\Entities\Conversations\Messages\ContextRetentionSettings::$isContentPrivate}).
     * Searches and reports exclude such rows with `NOT (…)`; {@see \DDD\Domain\AI\Services\Conversations\Privacy\AIConversationContentCodecService::buildConversationIsNotContentPrivateSqlPredicate()}
     * builds the exclusion for a table holding a conversation id.
     */
    public static function buildIsContentPrivatePredicate(string $alias): string
    {
        $contentPrivateMarkSql = '(' . EntityManagerFactory::getDialect()->jsonFieldText('`' . $alias . '`.`contextRetentionSettings`', 'isContentPrivate') . ')';
        return "COALESCE({$contentPrivateMarkSql}, 'false') = 'true'";
    }

    /**
     * {@see self::buildIsContentPrivatePredicate()} in DQL (`$conversationAlias` = the conversation alias of a query
     * builder): true for a conversation whose content is private.
     */
    public static function buildIsContentPrivateDqlCondition(string $conversationAlias): string
    {
        return "COALESCE(JSON_FIELD_TEXT($conversationAlias.contextRetentionSettings, 'isContentPrivate'), 'false') = 'true'";
    }

    /**
     * Leaves private conversations out of a search or report over conversations ({@see AIConversation::isContentPrivate()}):
     * their texts are stored encoded and are never searched, embedded or reported.
     */
    public static function restrictToConversationsWhoseContentIsNotPrivate(DoctrineQueryBuilder $queryBuilder, string $conversationAlias): void
    {
        $queryBuilder->andWhere('NOT (' . static::buildIsContentPrivateDqlCondition($conversationAlias) . ')');
    }

    /**
     * The DQL condition that `$conversationIdDql` (a field holding a conversation id, e.g. `message.aiConversationId`)
     * names no private conversation: for a search or report over a table that is not the conversation table.
     * `$subqueryAlias` keeps the alias of the subquery apart when one query uses the condition twice.
     */
    public static function buildConversationIdIsNotContentPrivateDqlCondition(string $conversationIdDql, string $subqueryAlias = 'privateContentConversation'): string
    {
        $modelClass = DBAIConversation::BASE_ORM_MODEL;
        return "($conversationIdDql IS NULL OR $conversationIdDql NOT IN (SELECT $subqueryAlias.id FROM {$modelClass} $subqueryAlias WHERE "
            . static::buildIsContentPrivateDqlCondition($subqueryAlias) . '))';
    }

    /**
     * Restrict a conversation query to what a CUSTOMER may see — the ONE visibility rule of every customer-facing
     * list: no supervisor tandem, no conversation of a platform-internal purpose
     * ({@see AIConversationPurpose::CUSTOMER_HIDDEN_PURPOSE_NAMES}) and no conversation of such a conversation's
     * delegation tree, no conversation the owner deleted ({@see AIConversation::$deletedAt}, also through its root).
     * Deliberately NOT part of the read rights: the worker that runs a hidden conversation loads it under the
     * customer's rights.
     */
    public static function restrictToCustomerVisibleConversations(DoctrineQueryBuilder $queryBuilder): void
    {
        $alias = static::getBaseModelAlias();
        $modelClass = DBAIConversation::BASE_ORM_MODEL;
        static::restrictToConversationsNotDeletedByOwner($queryBuilder, $alias, 'deletedRootOfVisibleConversation');
        $queryBuilder
            ->andWhere("$alias.supervisedConversationId IS NULL")
            ->andWhere("($alias.purposeName IS NULL OR $alias.purposeName NOT IN (:customerHiddenPurposeNames))")
            ->andWhere(
                "NOT EXISTS (SELECT hiddenRootConversation.id FROM {$modelClass} hiddenRootConversation"
                . " WHERE hiddenRootConversation.id = $alias.rootConversationId"
                . ' AND hiddenRootConversation.purposeName IN (:customerHiddenPurposeNames))'
            )
            ->setParameter('customerHiddenPurposeNames', AIConversationPurpose::getCustomerHiddenPurposeNames());
    }

    /**
     * Restrict a query on the conversation row `$conversationAlias` to the conversations the owner has not deleted
     * ({@see AIConversation::$deletedAt}): neither the row itself nor the root of its delegation tree (the deletion is
     * stamped on the root only). `$rootAlias` names the root row of the subquery: a query that applies this twice (the
     * customer-visible rule and the search rule on one builder) gives each its own alias, DQL refuses a repeated one.
     */
    public static function restrictToConversationsNotDeletedByOwner(
        DoctrineQueryBuilder $queryBuilder,
        string $conversationAlias,
        string $rootAlias = 'deletedRootConversation'
    ): void {
        $modelClass = DBAIConversation::BASE_ORM_MODEL;
        $queryBuilder
            ->andWhere("$conversationAlias.deletedAt IS NULL")
            ->andWhere(
                "NOT EXISTS (SELECT {$rootAlias}.id FROM {$modelClass} {$rootAlias}"
                . " WHERE {$rootAlias}.id = $conversationAlias.rootConversationId"
                . " AND {$rootAlias}.deletedAt IS NOT NULL)"
            );
    }

    /**
     * Restrict a query that joins the conversation row as `$conversationAlias` to the conversations the search across
     * an account's conversations answers from — the owner's dialogue. Left out, inside the query (so their rows are
     * neither read for a distance nor ranked):
     * - a conversation the owner deleted, or one whose root the owner deleted ({@see AIConversation::$deletedAt}):
     *   recall never brings back what the owner removed from the history;
     * - a sub-agent's conversation (`delegatedFromMessageId` set): never something the owner talked about, and a child
     *   of an eval run carries no eval mark of its own; what a sub-agent found reached its parent as a notification;
     * - an eval run (`runSettings.evalRun` true) unless it holds the history an eval seeded (`runSettings.evalSeededHistory`);
     * - a conversation whose own purpose or whose root's purpose is in
     *   {@see AIConversationPurpose::getPurposeNamesLeftOutOfTheSearchAcrossConversations()} (the customer-hidden purposes
     *   and the schedule run);
     * - a conversation whose own initiator type or whose root's is in
     *   {@see AIConversation::getInitiatorTypesLeftOutOfTheSearchAcrossConversations()} (a scheduled run).
     * Both lists are the application's, redeclared on its purpose and conversation class.
     */
    public static function restrictToConversationsTheSearchAcrossConversationsAnswersFrom(
        DoctrineQueryBuilder $queryBuilder,
        string $conversationAlias
    ): void {
        static::restrictToConversationsTheSearchAcrossConversationsAnswersFromIncludingEvalRuns($queryBuilder, $conversationAlias);
        static::restrictToConversationsThatAreNoEvalRunExceptSeededHistory($queryBuilder, $conversationAlias);
    }

    /**
     * The eval-run condition of {@see self::restrictToConversationsTheSearchAcrossConversationsAnswersFrom()}: no eval
     * run (`runSettings.evalRun` true) unless it holds the history an eval seeded (`runSettings.evalSeededHistory`), so
     * a recall case of an eval finds its seeded history.
     */
    public static function restrictToConversationsThatAreNoEvalRunExceptSeededHistory(DoctrineQueryBuilder $queryBuilder, string $conversationAlias): void
    {
        $evalRunMark = "JSON_FIELD_TEXT($conversationAlias.runSettings, 'evalRun')";
        $evalSeededHistoryMark = "JSON_FIELD_TEXT($conversationAlias.runSettings, 'evalSeededHistory')";
        $queryBuilder->andWhere("($evalRunMark IS NULL OR $evalRunMark <> 'true' OR $evalSeededHistoryMark = 'true')");
    }

    /**
     * {@see self::restrictToConversationsTheSearchAcrossConversationsAnswersFrom()} without its eval-run condition: the
     * search of a history filter that asks for the eval runs (`includeEvalRunConversations`).
     */
    public static function restrictToConversationsTheSearchAcrossConversationsAnswersFromIncludingEvalRuns(
        DoctrineQueryBuilder $queryBuilder,
        string $conversationAlias
    ): void {
        static::restrictToConversationsNotDeletedByOwner($queryBuilder, $conversationAlias, 'deletedRootOfSearchedConversation');
        $queryBuilder->andWhere("$conversationAlias.delegatedFromMessageId IS NULL");
        // a private conversation is never searched (recall, keyword and vector searches across conversations)
        static::restrictToConversationsWhoseContentIsNotPrivate($queryBuilder, $conversationAlias);

        $rootConditions = [];
        $leftOutPurposeNames = AIConversationPurpose::getPurposeNamesLeftOutOfTheSearchAcrossConversations();
        if ($leftOutPurposeNames !== []) {
            $queryBuilder
                ->andWhere("($conversationAlias.purposeName IS NULL OR $conversationAlias.purposeName NOT IN (:searchLeftOutPurposeNames))")
                ->setParameter('searchLeftOutPurposeNames', $leftOutPurposeNames);
            $rootConditions[] = 'searchLeftOutRootConversation.purposeName IN (:searchLeftOutPurposeNames)';
        }
        $leftOutInitiatorTypes = AIConversation::getInitiatorTypesLeftOutOfTheSearchAcrossConversations();
        if ($leftOutInitiatorTypes !== []) {
            $queryBuilder
                ->andWhere("($conversationAlias.initiatorType IS NULL OR $conversationAlias.initiatorType NOT IN (:searchLeftOutInitiatorTypes))")
                ->setParameter('searchLeftOutInitiatorTypes', $leftOutInitiatorTypes);
            $rootConditions[] = 'searchLeftOutRootConversation.initiatorType IN (:searchLeftOutInitiatorTypes)';
        }
        if ($rootConditions !== []) {
            $modelClass = DBAIConversation::BASE_ORM_MODEL;
            $queryBuilder->andWhere(
                "NOT EXISTS (SELECT searchLeftOutRootConversation.id FROM {$modelClass} searchLeftOutRootConversation"
                . " WHERE searchLeftOutRootConversation.id = $conversationAlias.rootConversationId"
                . ' AND (' . implode(' OR ', $rootConditions) . '))'
            );
        }
    }

    /**
     * Every conversation the authenticated account may read AND a customer may see, under the default query options.
     *
     * @throws BadRequestException
     * @throws InternalErrorException
     * @throws InvalidArgumentException
     * @throws ReflectionException
     */
    public function findAllVisibleToCustomer(): AIConversations
    {
        $queryBuilder = self::createQueryBuilder(true);
        static::restrictToCustomerVisibleConversations($queryBuilder);
        return $this->find($queryBuilder);
    }

    /**
     * {@see self::findAllVisibleToCustomer()} restricted to the space filter `$agentSpaceConversationsFilter` (root
     * conversations only by default, one space and/or one history kind: {@see AgentSpaceConversationsFilter}).
     *
     * @throws BadRequestException
     * @throws InternalErrorException
     * @throws InvalidArgumentException
     * @throws ReflectionException
     */
    public function findAllVisibleToCustomerInAgentSpaces(AgentSpaceConversationsFilter $agentSpaceConversationsFilter): AIConversations
    {
        $queryBuilder = self::createQueryBuilder(true);
        static::restrictToCustomerVisibleConversations($queryBuilder);
        static::restrictToAgentSpaces($queryBuilder, $agentSpaceConversationsFilter);
        return $this->find($queryBuilder);
    }

    /**
     * How many rows {@see self::findAllVisibleToCustomerInAgentSpaces()} finds without a page: the same space filter,
     * the read rights and the request's `filters` (and the joins of its `expand`), no `top` / `skip`.
     *
     * @throws InternalErrorException
     * @throws ReflectionException
     */
    public function countVisibleToCustomerInAgentSpaces(AgentSpaceConversationsFilter $agentSpaceConversationsFilter): int
    {
        $queryBuilder = self::createQueryBuilder(true);
        static::restrictToCustomerVisibleConversations($queryBuilder);
        static::restrictToAgentSpaces($queryBuilder, $agentSpaceConversationsFilter);
        return $this->count($queryBuilder);
    }

    /**
     * The counts of the history chips ({@see AgentSpaceKindConversationCounts}): root conversations, customer-visible,
     * under the read rights and the request's own `filters` (the class defaults), one count per kind with exactly the
     * condition of the kind filter — each count is the `totalCount` of the list of its kind.
     *
     * @throws InternalErrorException
     * @throws ReflectionException
     */
    public function countVisibleToCustomerByAgentSpaceKind(): AgentSpaceKindConversationCounts
    {
        return $this->countVisibleToCustomerByAgentSpaceKindWithEvalRuns(false);
    }

    /**
     * {@see self::countVisibleToCustomerByAgentSpaceKind()}, the eval-run conversations counted when
     * `$includeEvalRunConversations` (as the list of the same request).
     *
     * @throws InternalErrorException
     * @throws ReflectionException
     */
    public function countVisibleToCustomerByAgentSpaceKindWithEvalRuns(bool $includeEvalRunConversations): AgentSpaceKindConversationCounts
    {
        $agentSpaceKindConversationCounts = new AgentSpaceKindConversationCounts();
        $agentSpaceKindConversationCounts->shared = $this->countRootConversationsVisibleToCustomerOfHistoryKindWithEvalRuns(AgentSpaceAnchor::KIND_SHARED, $includeEvalRunConversations);
        $agentSpaceKindConversationCounts->personal = $this->countRootConversationsVisibleToCustomerOfHistoryKindWithEvalRuns(AgentSpaceAnchor::KIND_PERSONAL, $includeEvalRunConversations);
        $agentSpaceKindConversationCounts->all = $this->countRootConversationsVisibleToCustomerOfHistoryKindWithEvalRuns(AgentSpaceConversationsFilter::KIND_ALL, $includeEvalRunConversations);
        return $agentSpaceKindConversationCounts;
    }

    /**
     * The root conversations of the history kind `$historyKind` (customer-visible, under the read rights and the
     * request's `filters`), counted: {@see self::countVisibleToCustomerInAgentSpaces()} of that kind.
     *
     * @throws InternalErrorException
     * @throws ReflectionException
     */
    protected function countRootConversationsVisibleToCustomerOfHistoryKind(string $historyKind): int
    {
        return $this->countRootConversationsVisibleToCustomerOfHistoryKindWithEvalRuns($historyKind, false);
    }

    /**
     * {@see self::countRootConversationsVisibleToCustomerOfHistoryKind()}, the eval runs counted when
     * `$includeEvalRunConversations`.
     *
     * @throws InternalErrorException
     * @throws ReflectionException
     */
    protected function countRootConversationsVisibleToCustomerOfHistoryKindWithEvalRuns(string $historyKind, bool $includeEvalRunConversations): int
    {
        $agentSpaceConversationsFilter = new AgentSpaceConversationsFilter();
        $agentSpaceConversationsFilter->kind = $historyKind;
        $agentSpaceConversationsFilter->includeEvalRunConversations = $includeEvalRunConversations;
        return $this->countVisibleToCustomerInAgentSpaces($agentSpaceConversationsFilter);
    }

    /**
     * How many ROOT conversations of the authenticated account's history (customer-visible, under its read rights)
     * work in each space: space id (null = account level) => count, one grouped query under the request's own `filters`
     * (the class defaults, as the list). The account-level row counts the account's OWN conversations without a space
     * only (a reader of every row reads everyone's, but they are no part of its history).
     *
     * @return array<int|string, int> space id ('' for account level) => count
     */
    public function countVisibleToCustomerByAgentSpaceId(): array
    {
        return $this->countVisibleToCustomerByAgentSpaceIdWithEvalRuns(false);
    }

    /**
     * {@see self::countVisibleToCustomerByAgentSpaceId()}, the eval-run conversations counted when
     * `$includeEvalRunConversations` (as the list of the same request).
     *
     * @return array<int|string, int> space id ('' for account level) => count
     */
    public function countVisibleToCustomerByAgentSpaceIdWithEvalRuns(bool $includeEvalRunConversations): array
    {
        $queryBuilder = self::createQueryBuilder(true);
        static::restrictToCustomerVisibleConversations($queryBuilder);
        $conversationRepositoryClass = AIConversation::getRepoClassInstance()::class;
        $conversationRepositoryClass::applyReadRightsQuery($queryBuilder);
        $alias = static::getBaseModelAlias();
        if (!$includeEvalRunConversations) {
            static::restrictToConversationsThatAreNoEvalRun($queryBuilder, $alias);
        }
        $queryBuilder->andWhere("{$alias}.rootConversationId IS NULL")
            ->andWhere("({$alias}.agentSpaceId IS NOT NULL OR {$alias}.accountId = :countingAccountLevelAccountId)")
            ->setParameter('countingAccountLevelAccountId', (int)(AuthService::instance()->getAccount()?->id ?? 0));
        static::applyQueryOptionsForCount($queryBuilder);
        $queryBuilder->select("{$alias}.agentSpaceId AS countedAgentSpaceId, COUNT(DISTINCT {$alias}.id) AS conversationCount")
            ->groupBy("{$alias}.agentSpaceId");
        $countsByAgentSpaceId = [];
        foreach ($queryBuilder->getQuery()->getScalarResult() as $row) {
            $countsByAgentSpaceId[$row['countedAgentSpaceId'] === null ? '' : (int)$row['countedAgentSpaceId']] = (int)$row['conversationCount'];
        }
        return $countsByAgentSpaceId;
    }

    /**
     * Leaves out the eval-run conversations (`runSettings.evalRun` is the text `true`; a seeded history of an eval is one
     * too) of a query that has the conversation row as `$conversationAlias`: the history list, its counts and the
     * search of a history filter, unless they ask for them (`includeEvalRunConversations`).
     */
    public static function restrictToConversationsThatAreNoEvalRun(DoctrineQueryBuilder $queryBuilder, string $conversationAlias): void
    {
        $evalRunMark = "JSON_FIELD_TEXT($conversationAlias.runSettings, 'evalRun')";
        $queryBuilder->andWhere("($evalRunMark IS NULL OR $evalRunMark <> 'true')");
    }

    /**
     * Restricts a conversation query to the space filter (see {@see AgentSpaceConversationsFilter}): root conversations
     * only unless the filter includes the delegated ones, no eval run unless it includes them, the space id, the
     * history kind. The kind conditions are
     * {@see self::buildHistoryKindCondition()}; the read rights are the caller's.
     */
    public static function restrictToAgentSpaces(DoctrineQueryBuilder $queryBuilder, AgentSpaceConversationsFilter $agentSpaceConversationsFilter): void
    {
        static::restrictConversationAliasToAgentSpaces($queryBuilder, static::getBaseModelAlias(), $agentSpaceConversationsFilter);
    }

    /**
     * {@see self::restrictToAgentSpaces()} on the conversation row `$conversationAlias` of any query (the base model of
     * this repository, or a conversation joined to a message or a compaction node: the search across conversations).
     *
     * @throws InternalErrorException
     */
    public static function restrictConversationAliasToAgentSpaces(
        DoctrineQueryBuilder $queryBuilder,
        string $conversationAlias,
        AgentSpaceConversationsFilter $agentSpaceConversationsFilter
    ): void {
        if (!$agentSpaceConversationsFilter->includeDelegatedConversations) {
            $queryBuilder->andWhere("$conversationAlias.rootConversationId IS NULL");
        }
        if (!$agentSpaceConversationsFilter->includeEvalRunConversations) {
            static::restrictToConversationsThatAreNoEvalRun($queryBuilder, $conversationAlias);
        }
        if ($agentSpaceConversationsFilter->agentSpaceId !== null) {
            $queryBuilder->andWhere("$conversationAlias.agentSpaceId = :filteredAgentSpaceId")
                ->setParameter('filteredAgentSpaceId', $agentSpaceConversationsFilter->agentSpaceId);
        }
        if ($agentSpaceConversationsFilter->kind === null) {
            return;
        }
        $queryBuilder->andWhere(static::buildHistoryKindCondition($queryBuilder, $conversationAlias, $agentSpaceConversationsFilter));
    }

    /**
     * The DQL condition of one history kind for the authenticated account (the viewer), parameters set on
     * `$queryBuilder`:
     * - SHARED: the space is a shared space whose audience the viewer belongs to
     *   ({@see AgentSpaceAnchorsService::findSharedAgentSpaceIdsOfMember()}; none while the shared kind is off or the
     *   anchor table is missing);
     * - PERSONAL: the row is the viewer's own (`accountId`) and has no space (the conversations from before the anchored
     *   spaces) or the viewer's personal space;
     * - ALL: SHARED or PERSONAL;
     * - RECORD (reserved): the anchored spaces of that kind (and record kind); nothing while the table is missing.
     * Without an authenticated account no row; without anchored spaces in use (no kind switched on, or the anchor table
     * missing) no row either: a history kind exists only with the anchored spaces, a host without them filters by
     * `agentSpaceId`.
     *
     * @throws InternalErrorException
     */
    protected static function buildHistoryKindCondition(
        DoctrineQueryBuilder $queryBuilder,
        string $alias,
        AgentSpaceConversationsFilter $agentSpaceConversationsFilter
    ): string {
        $viewerAccount = AuthService::instance()->getAccount();
        if (!$viewerAccount instanceof Account || !isset($viewerAccount->id)) {
            return "$alias.id IS NULL";
        }
        /** @var AgentSpaceAnchorsService $agentSpaceAnchorsService */
        $agentSpaceAnchorsService = DDDService::instance()->getService(AgentSpaceAnchorsService::class);
        if (!$agentSpaceAnchorsService->areAnchorsUsable()) {
            return "$alias.id IS NULL";
        }
        $anchorModelClass = AgentSpaceAnchor::getRepoClassInstance()::BASE_ORM_MODEL;
        $kind = $agentSpaceConversationsFilter->kind;
        if ($kind === AgentSpaceAnchor::KIND_RECORD) {
            $recordKindCondition = '';
            if ($agentSpaceConversationsFilter->recordKind !== null) {
                $recordKindCondition = ' AND filteredSpaceAnchor.recordKind = :filteredSpaceRecordKind';
                $queryBuilder->setParameter('filteredSpaceRecordKind', $agentSpaceConversationsFilter->recordKind);
            }
            $queryBuilder->setParameter('filteredSpaceKind', AgentSpaceAnchor::KIND_RECORD);
            return "$alias.agentSpaceId IN (SELECT filteredSpaceAnchor.agentSpaceId FROM {$anchorModelClass} filteredSpaceAnchor"
                . " WHERE filteredSpaceAnchor.kind = :filteredSpaceKind{$recordKindCondition})";
        }

        $sharedAgentSpaceIds = $agentSpaceAnchorsService->findSharedAgentSpaceIdsOfMember($viewerAccount);
        $sharedCondition = "$alias.id IS NULL";
        if ($sharedAgentSpaceIds !== []) {
            $sharedCondition = "$alias.agentSpaceId IN (:historySharedAgentSpaceIds)";
        }
        $personalSpaceCondition = "($alias.agentSpaceId IS NULL OR $alias.agentSpaceId IN ("
            . "SELECT historyPersonalSpaceAnchor.agentSpaceId FROM {$anchorModelClass} historyPersonalSpaceAnchor"
            . ' WHERE historyPersonalSpaceAnchor.kind = :historyPersonalKind'
            . ' AND historyPersonalSpaceAnchor.personalAccountId = :historyViewerAccountId))';
        $personalCondition = "($alias.accountId = :historyViewerAccountId AND $personalSpaceCondition)";

        $condition = match ($kind) {
            AgentSpaceAnchor::KIND_SHARED => $sharedCondition,
            AgentSpaceAnchor::KIND_PERSONAL => $personalCondition,
            default => "($sharedCondition OR $personalCondition)",
        };
        if ($sharedAgentSpaceIds !== [] && $kind !== AgentSpaceAnchor::KIND_PERSONAL) {
            $queryBuilder->setParameter('historySharedAgentSpaceIds', $sharedAgentSpaceIds);
        }
        if ($kind !== AgentSpaceAnchor::KIND_SHARED) {
            $queryBuilder->setParameter('historyViewerAccountId', (int)$viewerAccount->id)
                ->setParameter('historyPersonalKind', AgentSpaceAnchor::KIND_PERSONAL);
        }
        return $condition;
    }

    /**
     * Every conversation about one record ({@see AIConversationSubject}) that the authenticated account may read AND
     * a customer may see, under the default query options (a list read orders it newest first): the free
     * conversations started about the record and the purposed ones started for it, of every space of the account.
     * With `$includeWorkedOn` also the runs (root conversations) that WORKED on the record
     * ({@see AIConversationWorkedSubjectsService}): the record changed by a run about something else.
     * Empty where the subject table (and, with `$includeWorkedOn`, the worked-records table) is missing.
     *
     * @throws BadRequestException
     * @throws InternalErrorException
     * @throws InvalidArgumentException
     * @throws ReflectionException
     */
    public function findAllVisibleToCustomerOfSubject(AIConversationSubject $aIConversationSubject, bool $includeWorkedOn = false): AIConversations
    {
        /** @var AIConversationSubjectBindingsService $aIConversationSubjectBindingsService */
        $aIConversationSubjectBindingsService = DDDService::instance()->getService(AIConversationSubjectBindingsService::class);
        $queryBuilder = self::createQueryBuilder(true);
        static::restrictToCustomerVisibleConversations($queryBuilder);
        $conditions = [];
        if ($aIConversationSubjectBindingsService->isBindingTableAvailable()) {
            $conditions[] = AIConversationSubjectBindingsService::buildSubjectBindingCondition($queryBuilder, static::getBaseModelAlias(), $aIConversationSubject);
        }
        if ($includeWorkedOn) {
            /** @var AIConversationWorkedSubjectsService $aIConversationWorkedSubjectsService */
            $aIConversationWorkedSubjectsService = DDDService::instance()->getService(AIConversationWorkedSubjectsService::class);
            if ($aIConversationWorkedSubjectsService->isWorkedSubjectTableAvailable()) {
                $conditions[] = AIConversationWorkedSubjectsService::buildWorkedOnSubjectCondition($queryBuilder, static::getBaseModelAlias(), $aIConversationSubject);
            }
        }
        if ($conditions === []) {
            // no table, no subjects: the read answers an empty set and never names the missing table
            $queryBuilder->andWhere(static::getBaseModelAlias() . '.id IS NULL');
        } else {
            $queryBuilder->andWhere('(' . implode(' OR ', $conditions) . ')');
        }
        return $this->find($queryBuilder);
    }

    /**
     * Restrict a conversation query to the conversations OF `$agentSpace`. The space fixes the account (a conversation
     * is stored with a space only after {@see AgentSpacesService::requireAgentSpaceUsableByAccount()}), so the query
     * needs no account condition of its own.
     *
     * A read that may be asked WITHOUT a space does not use this method: it goes through
     * {@see self::restrictToConversationsOfAccountInAgentSpacePartition()}, which filters the account in the same
     * statement.
     *
     * @param DoctrineQueryBuilder $queryBuilder a builder on the conversation model (of this repository or of {@see DBAIConversation})
     * @param AgentSpace $agentSpace
     * @param string $parameterName the name of the bound parameter; a query that carries two space conditions gives each its own
     * @return void
     * @throws InternalErrorException
     */
    public static function restrictToConversationsOfAgentSpace(
        DoctrineQueryBuilder $queryBuilder,
        AgentSpace $agentSpace,
        string $parameterName = AgentSpaceSqlCondition::COLUMN_NAME
    ): void {
        static::applyAgentSpaceSqlCondition($queryBuilder, AgentSpaceSqlCondition::forAgentSpace($agentSpace, $parameterName));
    }

    /**
     * Restrict a conversation query to ONE partition of ONE account: the conversations of account `$accountId` in the
     * space of `$agentSpaceSqlCondition`, or — when the condition names no space — the ACCOUNT-LEVEL conversations of
     * that account (`agentSpaceId IS NULL`).
     *
     * The account and the space condition are added TOGETHER, on purpose: a conversation without a space belongs to
     * one account, so a read without a space that did not filter the account would select the account-level
     * conversations of every account. "No space" never selects the conversations of all spaces of the account.
     *
     * @param DoctrineQueryBuilder $queryBuilder a builder on the conversation model (of this repository or of {@see DBAIConversation})
     * @param int $accountId
     * @param AgentSpaceSqlCondition $agentSpaceSqlCondition the rows OF a space ({@see AgentSpaceSqlCondition::forAgentSpace()} / {@see AgentSpaceSqlCondition::forAgentSpaceId()})
     * @param string $accountIdParameterName the name of the bound account parameter
     * @return void
     * @throws InternalErrorException when the condition is of the "or account-wide" mode
     */
    public static function restrictToConversationsOfAccountInAgentSpacePartition(
        DoctrineQueryBuilder $queryBuilder,
        int $accountId,
        AgentSpaceSqlCondition $agentSpaceSqlCondition,
        string $accountIdParameterName = 'accountId'
    ): void {
        $alias = static::getBaseModelAlias();
        $queryBuilder
            ->andWhere("$alias.accountId = :$accountIdParameterName")
            ->setParameter($accountIdParameterName, $accountId);
        static::applyAgentSpaceSqlCondition($queryBuilder, $agentSpaceSqlCondition);
    }

    /**
     * Adds the partition condition of `$agentSpaceSqlCondition` and its bound value to a conversation query.
     *
     * @param DoctrineQueryBuilder $queryBuilder
     * @param AgentSpaceSqlCondition $agentSpaceSqlCondition
     * @return void
     * @throws InternalErrorException when the condition is of the "or account-wide" mode: an empty reference on a
     *                                conversation means account level, never "applies to every space"
     */
    protected static function applyAgentSpaceSqlCondition(
        DoctrineQueryBuilder $queryBuilder,
        AgentSpaceSqlCondition $agentSpaceSqlCondition
    ): void {
        if ($agentSpaceSqlCondition->includesRowsWithoutSpace) {
            throw new InternalErrorException('A conversation read takes the conversations OF a space, never the "or account-wide" condition.');
        }
        $queryBuilder->andWhere($agentSpaceSqlCondition->getConditionDql(static::getBaseModelAlias()));
        foreach ($agentSpaceSqlCondition->getParameters() as $parameterName => $parameterValue) {
            $queryBuilder->setParameter($parameterName, $parameterValue);
        }
    }

    /**
     * The customer-visible conversations of a space, optionally narrowed by a search term. The read filters the
     * space, which fixes the account, under the read rights of the caller.
     *
     * @param AgentSpace $agentSpace
     * @param string|null $searchTerm
     * @param bool $includeUnsummarized When true, also return conversations whose summary is still null (a
     *                                  just-started agentic conversation gets its summary only after the async drive
     *                                  completes). The default keeps the summary-gated AI-Extensions chat-history view.
     *
     * @return AIConversations|null
     * @throws BadRequestException
     * @throws InternalErrorException
     * @throws InvalidArgumentException
     * @throws ReflectionException
     */
    public function findByAgentSpaceAndSearchTerm(
        AgentSpace $agentSpace,
        ?string $searchTerm = null,
        bool $includeUnsummarized = false,
    ): ?AIConversations
    {
        $alias = static::getBaseModelAlias();
        $queryBuilder = self::createQueryBuilder(true);
        static::restrictToConversationsOfAgentSpace($queryBuilder, $agentSpace);

        // CUSTOMER-VISIBLE conversations only — the system-internal rails never surface in the client history
        // (this is the CLIENT list endpoint; the admin lists load without these filters):
        //  - supervisor tandem conversations (purpose Supervisor.Checkpoint; they also carry the observed
        //    conversation's id in supervisedConversationId — filtered on BOTH marks for robustness),
        //  - delegation children (delegatedFromMessageId set — sub-agent conversations of a customer dialog),
        //  - background mechanical children (system-spawned fire-and-forget operations).
        $queryBuilder->andWhere("$alias.delegatedFromMessageId IS NULL");
        static::restrictToCustomerVisibleConversations($queryBuilder);

        if (!$includeUnsummarized) {
            $queryBuilder->andWhere("$alias.summary is not null");
        }

        // the summary is a JSON column: its title, text and outcome are read as text, decoded (an umlaut is a letter,
        // not its JSON escape) and on both databases (LOWER over json fails on PostgreSQL)
        if ($searchTerm) {
            // a search by text never answers from a private conversation (its summary is stored encoded); the list
            // without a search term keeps the owner's private conversations
            static::restrictToConversationsWhoseContentIsNotPrivate($queryBuilder, $alias);
            $searchTermLower = mb_strtolower(trim(urldecode($searchTerm)));
            $summaryTextConditions = [];
            foreach (['title', 'text', 'outcome'] as $summaryFieldName) {
                $summaryTextConditions[] = "LOWER(JSON_FIELD_TEXT($alias.summary, '$summaryFieldName')) LIKE :search_term";
            }
            $queryBuilder
                ->andWhere('(' . implode(' OR ', $summaryTextConditions) . ')')
                ->setParameter('search_term', '%' . addcslashes($searchTermLower, '%_\\') . '%');
        }

        return $this->find($queryBuilder);
    }

    /**
     * The scope of the search across conversations: the conversations of account `$accountId`, and with
     * `$agentSpaceIds` also every conversation of those spaces (any account). `$conversationAlias` is the alias of the
     * conversation table in `$queryBuilder` (the root, or a joined conversation); `$parameterPrefix` keeps the
     * parameter names apart when one query applies it twice. A filter of the search, not a right.
     *
     * A conversation of another account in such a space is left out when a thread of a connection marks it as read
     * by its owner only (a direct message with the bot, `AgentConnectionThread::$readByOwnerOnly`), whatever space it
     * is stored in. `$extraConditionOfOtherAccounts` (DQL) narrows the rows of other accounts further, e.g. to the
     * dialogue messages.
     *
     * The reader's rule: while a {@see ConversationSearchReaderRule} of account `$accountId` is open (the search opens
     * one where a searchable space does not authorize the read), a conversation of another account in such a space is
     * in scope only when the reader may read it under its conversation read rights
     * ({@see buildConditionOfConversationsReadableByReader()}), inside this query. Without an open rule, or when every
     * space of `$agentSpaceIds` authorizes the read, the condition is the one above, unchanged.
     *
     * A personal space of another account is never a space of the scope, whatever `$agentSpaceIds` names (a host's
     * {@see \DDD\Domain\AI\Services\Conversations\AgentConversationRecallService::findSearchableAgentSpaceIds()}
     * included): {@see withoutPersonalAgentSpacesOfOtherAccounts()}.
     *
     * @param int[] $agentSpaceIds
     */
    public static function restrictToConversationsOfAccountOrAgentSpaces(
        DoctrineQueryBuilder $queryBuilder,
        string $conversationAlias,
        int $accountId,
        array $agentSpaceIds,
        string $parameterPrefix,
        ?string $extraConditionOfOtherAccounts = null
    ): void {
        $accountParameter = $parameterPrefix . 'ScopeAccountId';
        $queryBuilder->setParameter($accountParameter, $accountId);
        $agentSpaceIds = static::withoutPersonalAgentSpacesOfOtherAccounts(static::normalizePositiveIds($agentSpaceIds), $accountId);
        if ($agentSpaceIds === []) {
            $queryBuilder->andWhere("$conversationAlias.accountId = :$accountParameter");
            return;
        }
        $otherAccountsCondition = static::buildAgentSpacesConditionOfOtherAccounts(
            $queryBuilder,
            $conversationAlias,
            $accountId,
            $agentSpaceIds,
            $parameterPrefix
        );
        if (AgentConnectionsConfiguration::current()->isEnabled()) {
            // without connections there is no thread (and an application may leave the table out)
            $threadModelClass = DBAgentConnectionThreadModel::class;
            $threadAlias = $parameterPrefix . 'ScopeOwnerOnlyThread';
            $otherAccountsCondition .= " AND NOT EXISTS (SELECT $threadAlias.id FROM $threadModelClass $threadAlias"
                . " WHERE $threadAlias.aiConversationId = $conversationAlias.id AND $threadAlias.readByOwnerOnly = true)";
        }
        if ($extraConditionOfOtherAccounts !== null && $extraConditionOfOtherAccounts !== '') {
            $otherAccountsCondition .= " AND ($extraConditionOfOtherAccounts)";
        }
        $queryBuilder->andWhere("($conversationAlias.accountId = :$accountParameter OR ($otherAccountsCondition))");
    }

    /**
     * `$agentSpaceIds` without the personal spaces of accounts other than `$accountId` and without the shared spaces
     * whose audience `$accountId` does not belong to
     * ({@see AgentSpaceAnchorsService::findAgentSpaceIdsNotSearchableByAccountIdAmong()}): a personal space never
     * authorizes another account to find or read its conversations, a shared space (a team space of another customer)
     * only its members, whatever space ids a host's hook lists, in every configuration. Kept only for a reader of every row ({@see AgentAccountRightsService::isAccountReaderOfAllAgentRows()},
     * as the conversation read rights allow): the reader of the open {@see ConversationSearchReaderRule} of
     * `$accountId`, else the authenticated account when it is `$accountId` (fail closed: no such reader, no exemption).
     * The own personal space stays. Ascending when `$agentSpaceIds` is.
     *
     * @param int[] $agentSpaceIds
     * @return int[]
     */
    public static function withoutPersonalAgentSpacesOfOtherAccounts(array $agentSpaceIds, int $accountId): array
    {
        if ($agentSpaceIds === [] || static::isScopeReaderOfAllConversationRows($accountId)) {
            return $agentSpaceIds;
        }
        /** @var AgentSpaceAnchorsService $agentSpaceAnchorsService */
        $agentSpaceAnchorsService = DDDService::instance()->getService(AgentSpaceAnchorsService::class);
        $notSearchableAgentSpaceIds = $agentSpaceAnchorsService->findAgentSpaceIdsNotSearchableByAccountIdAmong($agentSpaceIds, $accountId);
        if ($notSearchableAgentSpaceIds === []) {
            return $agentSpaceIds;
        }
        return array_values(array_diff($agentSpaceIds, $notSearchableAgentSpaceIds));
    }

    /**
     * Whether the reader of a scope of account `$accountId` reads every row: the reader of the open
     * {@see ConversationSearchReaderRule} of that account, else the authenticated account when it is that account.
     * False without such a reader.
     */
    protected static function isScopeReaderOfAllConversationRows(int $accountId): bool
    {
        if ($accountId < 1) {
            return false;
        }
        $readerAccount = ConversationSearchReaderRule::findOpenRuleOfReader($accountId)?->readerAccount;
        if (!$readerAccount instanceof Account) {
            $authAccount = AuthService::instance()->getAccount();
            $readerAccount = $authAccount instanceof Account && (int)($authAccount->id ?? 0) === $accountId ? $authAccount : null;
        }
        if (!$readerAccount instanceof Account) {
            return false;
        }
        /** @var AgentAccountRightsService $agentAccountRightsService */
        $agentAccountRightsService = DDDService::instance()->getService(AgentAccountRightsService::class);
        return $agentAccountRightsService->isAccountReaderOfAllAgentRows($readerAccount);
    }

    /**
     * The space part of {@see restrictToConversationsOfAccountOrAgentSpaces()} for the conversations of other accounts,
     * its parameters set on `$queryBuilder`.
     *
     * - No open {@see ConversationSearchReaderRule} of account `$accountId`, or none of `$agentSpaceIds` is a space
     *   that does not authorize the read: `<alias>.agentSpaceId IN (:<prefix>ScopeAgentSpaceIds)` (as before).
     * - Otherwise the authorizing spaces as above, OR a not authorizing space AND the reader's rights
     *   (`<alias>.agentSpaceId IN (:<prefix>ScopeReaderRuleAgentSpaceIds) AND <alias>.id IN (<readable by the reader>)`).
     *   A reader who reads every conversation turns those spaces into authorizing ones (no subquery).
     *
     * @param int[] $agentSpaceIds positive, normalized
     */
    protected static function buildAgentSpacesConditionOfOtherAccounts(
        DoctrineQueryBuilder $queryBuilder,
        string $conversationAlias,
        int $accountId,
        array $agentSpaceIds,
        string $parameterPrefix
    ): string {
        $agentSpacesParameter = $parameterPrefix . 'ScopeAgentSpaceIds';
        $conversationSearchReaderRule = ConversationSearchReaderRule::findOpenRuleOfReader($accountId);
        $agentSpaceIdsNotAuthorizingReads = $conversationSearchReaderRule === null
            ? []
            : array_values(array_intersect($agentSpaceIds, $conversationSearchReaderRule->agentSpaceIdsNotAuthorizingReads));
        $readableByReaderCondition = $agentSpaceIdsNotAuthorizingReads === []
            ? null
            : static::buildConditionOfConversationsReadableByReader(
                $queryBuilder,
                $conversationAlias,
                $conversationSearchReaderRule->readerAccount,
                $parameterPrefix
            );
        if ($readableByReaderCondition === null) {
            $queryBuilder->setParameter($agentSpacesParameter, $agentSpaceIds);
            return "$conversationAlias.agentSpaceId IN (:$agentSpacesParameter)";
        }
        $spaceConditions = [];
        $authorizingAgentSpaceIds = array_values(array_diff($agentSpaceIds, $agentSpaceIdsNotAuthorizingReads));
        if ($authorizingAgentSpaceIds !== []) {
            $spaceConditions[] = "$conversationAlias.agentSpaceId IN (:$agentSpacesParameter)";
            $queryBuilder->setParameter($agentSpacesParameter, $authorizingAgentSpaceIds);
        }
        $readerRuleAgentSpacesParameter = $parameterPrefix . 'ScopeReaderRuleAgentSpaceIds';
        $spaceConditions[] = "($conversationAlias.agentSpaceId IN (:$readerRuleAgentSpacesParameter) AND $readableByReaderCondition)";
        $queryBuilder->setParameter($readerRuleAgentSpacesParameter, $agentSpaceIdsNotAuthorizingReads);
        return '(' . implode(' OR ', $spaceConditions) . ')';
    }

    /**
     * The DQL condition "the conversation `<conversationAlias>` is readable by `$readerAccount`": `<alias>.id IN
     * (SELECT … WHERE <the reader's conversation read rights>)`, the rights of
     * {@see AgentAccountRightsService::applyConversationReadRightsOfReader()} (the host's same-path service included)
     * with the reader passed explicitly — never the authenticated account, so it holds in a worker and with the row
     * rights lifted. The subquery's parameters are copied onto `$queryBuilder` under names prefixed with
     * `<prefix>ReaderRule_`, its alias is `<prefix>ReaderRule`, so it never collides with the outer query or a second
     * scope of the same query. Null when the reader reads every conversation (the rights add no condition).
     */
    public static function buildConditionOfConversationsReadableByReader(
        DoctrineQueryBuilder $queryBuilder,
        string $conversationAlias,
        Account $readerAccount,
        string $parameterPrefix
    ): ?string {
        $readerRuleAlias = $parameterPrefix . 'ReaderRule';
        $readableQueryBuilder = new DoctrineQueryBuilder($queryBuilder->getEntityManager());
        $readableQueryBuilder->select("$readerRuleAlias.id")->from(static::getConversationModelClassOfReaderRule(), $readerRuleAlias);
        /** @var AgentAccountRightsService $agentAccountRightsService */
        $agentAccountRightsService = DDDService::instance()->getService(AgentAccountRightsService::class);
        $agentAccountRightsService->applyConversationReadRightsOfReader($readableQueryBuilder, $readerRuleAlias, $readerAccount);
        // after a host's override of the reader's rule too: never a conversation of another account's personal space, nor
        // one of a shared space the reader is no member of (unless its own)
        $agentAccountRightsService->applyPersonalAgentSpacesOfOtherAccountsExclusion($readableQueryBuilder, $readerRuleAlias, $readerAccount);
        $agentAccountRightsService->applySharedAgentSpacesOfNonMembersExclusion($readableQueryBuilder, $readerRuleAlias, $readerAccount);
        if ($readableQueryBuilder->getDQLPart('where') === null) {
            return null;
        }
        // positional parameters of a host's rule included; one pass, so a renamed name is never renamed again
        $readableDql = $agentAccountRightsService->buildSubqueryDqlWithParametersMovedToQuery(
            $readableQueryBuilder,
            $queryBuilder,
            $parameterPrefix . 'ReaderRule_'
        );
        return "$conversationAlias.id IN ($readableDql)";
    }

    /** The conversation model the reader's subquery reads: the model of the conversation repository in use (a host's included) */
    protected static function getConversationModelClassOfReaderRule(): string
    {
        $conversationRepository = AIConversation::getRepoClassInstance();
        return $conversationRepository !== null ? $conversationRepository::BASE_ORM_MODEL : DBAIConversation::BASE_ORM_MODEL;
    }

    /**
     * The positive, distinct ids of `$ids` (agent spaces, conversations), ascending. Pure.
     *
     * @param array<int|string> $ids
     * @return int[]
     */
    public static function normalizePositiveIds(array $ids): array
    {
        $normalizedIds = [];
        foreach ($ids as $id) {
            $id = (int)$id;
            if ($id > 0) {
                $normalizedIds[$id] = $id;
            }
        }
        sort($normalizedIds);
        return $normalizedIds;
    }

    /**
     * Of `$conversationIds`, the ids of the conversations whose `accountId` is `$accountId`; ascending. No rights: ids
     * in, ids out — the caller already holds the ids from a scoped query.
     *
     * @param int[] $conversationIds
     * @return int[]
     */
    public function findIdsOfConversationsOfAccountAmong(array $conversationIds, int $accountId): array
    {
        $conversationIds = static::normalizePositiveIds($conversationIds);
        if ($conversationIds === [] || $accountId < 1) {
            return [];
        }
        $alias = static::getBaseModelAlias();
        $queryBuilder = self::createQueryBuilder(true);
        $queryBuilder
            ->select("$alias.id")
            ->andWhere("$alias.id IN (:ownershipConversationIds)")
            ->andWhere("$alias.accountId = :ownershipAccountId")
            ->setParameter('ownershipConversationIds', $conversationIds)
            ->setParameter('ownershipAccountId', $accountId);
        return static::normalizePositiveIds($queryBuilder->getQuery()->getSingleColumnResult());
    }

    /**
     * Of `$conversationIds`, the ids of the conversations that lie in one of `$agentSpaceIds`; ascending. No rights:
     * ids in, ids out.
     *
     * @param int[] $conversationIds
     * @param int[] $agentSpaceIds
     * @return int[]
     */
    public function findIdsOfConversationsInAgentSpacesAmong(array $conversationIds, array $agentSpaceIds): array
    {
        $conversationIds = static::normalizePositiveIds($conversationIds);
        $agentSpaceIds = static::normalizePositiveIds($agentSpaceIds);
        if ($conversationIds === [] || $agentSpaceIds === []) {
            return [];
        }
        $alias = static::getBaseModelAlias();
        $queryBuilder = self::createQueryBuilder(true);
        $queryBuilder
            ->select("$alias.id")
            ->andWhere("$alias.id IN (:spaceMemberConversationIds)")
            ->andWhere("$alias.agentSpaceId IN (:spaceMemberAgentSpaceIds)")
            ->setParameter('spaceMemberConversationIds', $conversationIds)
            ->setParameter('spaceMemberAgentSpaceIds', $agentSpaceIds);
        return static::normalizePositiveIds($queryBuilder->getQuery()->getSingleColumnResult());
    }

    /**
     * The distinct agent spaces the conversations `$conversationIds` lie in (a conversation at account level adds
     * none); ascending. No rights: ids in, ids out.
     *
     * @param int[] $conversationIds
     * @return int[]
     */
    public function findAgentSpaceIdsOfConversations(array $conversationIds): array
    {
        $conversationIds = static::normalizePositiveIds($conversationIds);
        if ($conversationIds === []) {
            return [];
        }
        $alias = static::getBaseModelAlias();
        $queryBuilder = self::createQueryBuilder(true);
        $queryBuilder
            ->select("DISTINCT $alias.agentSpaceId")
            ->andWhere("$alias.id IN (:spacesOfConversationIds)")
            ->andWhere("$alias.agentSpaceId IS NOT NULL")
            ->setParameter('spacesOfConversationIds', $conversationIds);
        return static::normalizePositiveIds($queryBuilder->getQuery()->getSingleColumnResult());
    }

    /**
     * Of `$conversationIds`, the ids of the conversations `$readerAccount` may read under the conversation read rights
     * ({@see AgentAccountRightsService::applyConversationReadRightsOfReader()} with `$readerAccount` as the reader, the host's
     * same-path service included); ascending. The rights of the reader apply whatever account is authenticated and
     * whether the row rights are lifted or not: the query is a scalar query, which applies no rights by itself.
     *
     * @param int[] $conversationIds
     * @param Account $readerAccount
     * @return int[]
     */
    public function findIdsOfConversationsReadableByAccountAmong(array $conversationIds, Account $readerAccount): array
    {
        $conversationIds = static::normalizePositiveIds($conversationIds);
        if ($conversationIds === [] || (int)($readerAccount->id ?? 0) < 1) {
            return [];
        }
        $alias = static::getBaseModelAlias();
        $queryBuilder = self::createQueryBuilder(true);
        $queryBuilder
            ->select("$alias.id")
            ->andWhere("$alias.id IN (:readableConversationIds)")
            ->setParameter('readableConversationIds', $conversationIds);
        /** @var AgentAccountRightsService $agentAccountRightsService */
        $agentAccountRightsService = DDDService::instance()->getService(AgentAccountRightsService::class);
        $agentAccountRightsService->applyConversationReadRightsOfReader($queryBuilder, $alias, $readerAccount);
        $agentAccountRightsService->applyPersonalAgentSpacesOfOtherAccountsExclusion($queryBuilder, $alias, $readerAccount);
        $agentAccountRightsService->applySharedAgentSpacesOfNonMembersExclusion($queryBuilder, $alias, $readerAccount);
        return static::normalizePositiveIds($queryBuilder->getQuery()->getSingleColumnResult());
    }

    /**
     * The ids of the conversations `$scope` names for a display-summary backfill, newest first: the root conversations
     * a customer's history list shows ({@see self::restrictToCustomerVisibleConversations()}, delegation roots only),
     * with a TEXT row of the owner or the assistant (a conversation without one has nothing to summarize), without a
     * summary — or, with {@see AIConversationSummaryBackfillScope::$includeConversationsWithSummary}, every one whose
     * title was not edited by hand. No rights: the caller lifts them or reads under its own.
     *
     * @param AIConversationSummaryBackfillScope $scope
     * @return int[]
     */
    public function findConversationIdsForDisplaySummaryBackfill(AIConversationSummaryBackfillScope $scope): array
    {
        $conversationIds = [];
        foreach (static::buildDisplaySummaryBackfillQueryBuilder($scope)->getQuery()->getSingleColumnResult() as $conversationId) {
            $conversationIds[] = (int)$conversationId;
        }
        return $conversationIds;
    }

    /**
     * The query of {@see findConversationIdsForDisplaySummaryBackfill()}: it selects the ids only. Pure (no database).
     *
     * @param AIConversationSummaryBackfillScope $scope
     * @return DoctrineQueryBuilder
     */
    public static function buildDisplaySummaryBackfillQueryBuilder(AIConversationSummaryBackfillScope $scope): DoctrineQueryBuilder
    {
        $alias = static::getBaseModelAlias();
        $messageModelClass = DBAIConversationMessageModel::class;
        $queryBuilder = self::createQueryBuilder(true);
        static::restrictToCustomerVisibleConversations($queryBuilder);
        $queryBuilder
            ->select("$alias.id")
            ->andWhere("$alias.rootConversationId IS NULL")
            ->andWhere(
                "EXISTS (SELECT summaryBackfillTextRow.id FROM {$messageModelClass} summaryBackfillTextRow"
                . " WHERE summaryBackfillTextRow.aiConversationId = $alias.id"
                . ' AND summaryBackfillTextRow.messageType = :summaryBackfillTextMessageType'
                . ' AND summaryBackfillTextRow.role IN (:summaryBackfillTextRoles))'
            )
            ->setParameter('summaryBackfillTextMessageType', AIConversationMessage::MESSAGE_TEXT)
            ->setParameter('summaryBackfillTextRoles', [AIConversationMessage::ROLE_USER, AIConversationMessage::ROLE_ASSISTANT])
            ->orderBy("$alias.id", 'DESC');
        if ($scope->includeConversationsWithSummary) {
            $manuallyEditedMark = "JSON_FIELD_TEXT($alias.summary, 'manuallyEdited')";
            $queryBuilder->andWhere("($alias.summary IS NULL OR $manuallyEditedMark IS NULL OR $manuallyEditedMark <> 'true')");
        } else {
            $queryBuilder->andWhere("$alias.summary IS NULL");
        }
        if ($scope->agentSpaceId !== null) {
            $queryBuilder->andWhere("$alias.agentSpaceId = :summaryBackfillAgentSpaceId")
                ->setParameter('summaryBackfillAgentSpaceId', $scope->agentSpaceId);
        }
        if ($scope->accountId !== null) {
            $queryBuilder->andWhere("$alias.accountId = :summaryBackfillAccountId")
                ->setParameter('summaryBackfillAccountId', $scope->accountId);
        }
        $conversationIds = $scope->getNormalizedConversationIds();
        if ($conversationIds !== []) {
            $queryBuilder->andWhere("$alias.id IN (:summaryBackfillConversationIds)")
                ->setParameter('summaryBackfillConversationIds', $conversationIds);
        }
        if ($scope->createdFrom !== null) {
            $queryBuilder->andWhere("$alias.created >= :summaryBackfillCreatedFrom")
                ->setParameter('summaryBackfillCreatedFrom', $scope->createdFrom->format('Y-m-d H:i:s'));
        }
        if ($scope->createdUntil !== null) {
            $queryBuilder->andWhere("$alias.created <= :summaryBackfillCreatedUntil")
                ->setParameter('summaryBackfillCreatedUntil', $scope->createdUntil->format('Y-m-d H:i:s'));
        }
        if ($scope->limit > 0) {
            $queryBuilder->setMaxResults($scope->limit);
        }
        return $queryBuilder;
    }

    /**
     * The conversation `$conversationId` when it is in the scope of the search across conversations: the account's
     * own or one of `$agentSpaceIds`, visible to a customer and one the search answers from
     * ({@see self::restrictToConversationsTheSearchAcrossConversationsAnswersFrom()}: no eval run, no sub-agent, no
     * left-out purpose or initiator). The read of a conversation the search found for another account; the caller
     * lifts the row rights, the scope is the authorization. Null outside the scope.
     *
     * @param int[] $agentSpaceIds
     * @throws BadRequestException
     * @throws InternalErrorException
     * @throws InvalidArgumentException
     * @throws ReflectionException
     */
    public function findConversationInSearchScope(int $conversationId, int $accountId, array $agentSpaceIds): ?AIConversation
    {
        $alias = static::getBaseModelAlias();
        $queryBuilder = self::createQueryBuilder(true);
        $queryBuilder->andWhere("$alias.id = :scopeConversationId")->setParameter('scopeConversationId', $conversationId);
        static::restrictToConversationsOfAccountOrAgentSpaces($queryBuilder, $alias, $accountId, $agentSpaceIds, 'readScope');
        static::restrictToCustomerVisibleConversations($queryBuilder);
        static::restrictToConversationsTheSearchAcrossConversationsAnswersFrom($queryBuilder, $alias);
        $queryBuilder->setMaxResults(1);
        $conversation = $this->find($queryBuilder)?->first();
        return $conversation instanceof AIConversation ? $conversation : null;
    }

    /**
     * {@see findConversationInSearchScope()} for several conversations in ONE query: of `$conversationIds`, the
     * conversations in the scope of the search across conversations (the account's own or one of `$agentSpaceIds`,
     * visible to a customer, one the search answers from). The caller lifts the row rights, the scope is the
     * authorization (and opens the reader's rule where a space does not authorize the read). Unordered.
     *
     * @param int[] $conversationIds
     * @param int[] $agentSpaceIds
     * @throws BadRequestException
     * @throws InternalErrorException
     * @throws InvalidArgumentException
     * @throws ReflectionException
     */
    public function findConversationsInSearchScope(array $conversationIds, int $accountId, array $agentSpaceIds): AIConversations
    {
        $conversationIds = static::normalizePositiveIds($conversationIds);
        if ($conversationIds === []) {
            return AIConversations::newInstance();
        }
        $alias = static::getBaseModelAlias();
        $queryBuilder = self::createQueryBuilder(true);
        $queryBuilder->andWhere("$alias.id IN (:scopeConversationIds)")->setParameter('scopeConversationIds', $conversationIds);
        static::restrictToConversationsOfAccountOrAgentSpaces($queryBuilder, $alias, $accountId, $agentSpaceIds, 'readScope');
        static::restrictToCustomerVisibleConversations($queryBuilder);
        static::restrictToConversationsTheSearchAcrossConversationsAnswersFrom($queryBuilder, $alias);
        // every row: without an own limit the default page size of the query options cuts the set
        $queryBuilder->setMaxResults(count($conversationIds));
        return $this->find($queryBuilder);
    }

    /**
     * The conversations `$conversationIds` in ONE query under the read rights of the caller (what
     * `AIConversation::getService()->find()` reads per id; no visibility filter); an id that cannot be read is left out.
     * Unordered.
     *
     * @param int[] $conversationIds
     * @throws BadRequestException
     * @throws InternalErrorException
     * @throws InvalidArgumentException
     * @throws ReflectionException
     */
    public function findConversationsByIds(array $conversationIds): AIConversations
    {
        $conversationIds = static::normalizePositiveIds($conversationIds);
        if ($conversationIds === []) {
            return AIConversations::newInstance();
        }
        $alias = static::getBaseModelAlias();
        $queryBuilder = self::createQueryBuilder(true);
        $queryBuilder
            ->andWhere("$alias.id IN (:conversationIdsToRead)")
            ->setParameter('conversationIdsToRead', $conversationIds)
            // every row: without an own limit the default page size of the query options cuts the set
            ->setMaxResults(count($conversationIds));
        return $this->find($queryBuilder);
    }

    /**
     * The conversations of account `$accountId` the agent's conversation recall answers from
     * ({@see \DDD\Domain\AI\Services\Conversations\AgentConversationRecallService}), newest activity first: under the
     * read rights of the caller, visible to a customer, and only the owner's dialogue
     * ({@see self::restrictToConversationsTheSearchAcrossConversationsAnswersFrom()}). Optional narrowing: a title or
     * summary holding ANY of `$words` (case-insensitive), one space, and an activity window (`$from` ≤ updated,
     * created ≤ `$to`).
     *
     * With `$searchableAgentSpaceIds` the scope is the account's conversations OR the conversations of those spaces
     * (any account): {@see \DDD\Domain\AI\Services\Conversations\AgentConversationRecallService::findSearchableAgentSpaceIds()}.
     * The caller lifts the row rights for such a call; the scope condition is then the authorization.
     *
     * @param int $accountId
     * @param string[] $words lower-case words; empty = no text condition
     * @param int|null $agentSpaceId
     * @param DateTime|null $from
     * @param DateTime|null $to
     * @param int $limit
     * @param int[] $searchableAgentSpaceIds spaces whose conversations of other accounts are in scope; [] = the account's alone
     * @return AIConversations|null
     * @throws BadRequestException
     * @throws InternalErrorException
     * @throws InvalidArgumentException
     * @throws ReflectionException
     */
    public function findRecallCandidatesOfAccount(
        int $accountId,
        array $words,
        ?int $agentSpaceId,
        ?DateTime $from,
        ?DateTime $to,
        int $limit,
        array $searchableAgentSpaceIds = []
    ): ?AIConversations {
        $alias = static::getBaseModelAlias();
        $queryBuilder = self::createQueryBuilder(true);
        static::restrictToConversationsOfAccountOrAgentSpaces($queryBuilder, $alias, $accountId, $searchableAgentSpaceIds, 'recall');
        static::restrictToCustomerVisibleConversations($queryBuilder);
        static::restrictToConversationsTheSearchAcrossConversationsAnswersFrom($queryBuilder, $alias);
        // the summary is a JSON column: its title and text are read as text (LOWER over json fails on PostgreSQL)
        $summaryTitleSql = "LOWER(JSON_FIELD_TEXT($alias.summary, 'title'))";
        $summaryTextSql = "LOWER(JSON_FIELD_TEXT($alias.summary, 'text'))";
        $wordConditions = [];
        foreach (array_values($words) as $wordIndex => $word) {
            $wordConditions[] = "$summaryTitleSql LIKE :recallWord$wordIndex OR $summaryTextSql LIKE :recallWord$wordIndex";
            $queryBuilder->setParameter("recallWord$wordIndex", '%' . addcslashes($word, '%_\\') . '%');
        }
        if ($wordConditions !== []) {
            $queryBuilder->andWhere('(' . implode(' OR ', $wordConditions) . ')');
        }
        if ($agentSpaceId !== null) {
            $queryBuilder->andWhere("$alias.agentSpaceId = :recallAgentSpaceId")->setParameter('recallAgentSpaceId', $agentSpaceId);
        }
        if ($from !== null) {
            $queryBuilder->andWhere("$alias.updated >= :recallFrom")->setParameter('recallFrom', $from->format('Y-m-d H:i:s'));
        }
        if ($to !== null) {
            $queryBuilder->andWhere("$alias.created <= :recallTo")->setParameter('recallTo', $to->format('Y-m-d H:i:s'));
        }
        $queryBuilder->orderBy("$alias.updated", 'DESC')->addOrderBy("$alias.id", 'DESC')->setMaxResults(max(1, $limit));
        return $this->find($queryBuilder);
    }
}
