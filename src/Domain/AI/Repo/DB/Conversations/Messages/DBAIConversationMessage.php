<?php

declare(strict_types=1);

namespace DDD\Domain\AI\Repo\DB\Conversations\Messages;

use DDD\Domain\AI\Repo\DB\Conversations\PrivateConversationContentMappingTrait;
use DDD\Domain\AI\Entities\Conversations\ControlPanel\AgentConversationPopulationScope;
use DDD\Domain\AI\Entities\Conversations\ControlPanel\AgentToolResponseSample;
use DDD\Domain\AI\Entities\Conversations\ControlPanel\AgentToolResponseSamples;
use DDD\Domain\AI\Entities\Conversations\ControlPanel\AgentToolResponseStat;
use DDD\Domain\AI\Entities\Conversations\ControlPanel\AgentToolResponseStats;
use DDD\Domain\AI\Entities\Conversations\Messages\AIConversationMessage;
use DDD\Domain\AI\Services\Conversations\Rights\AgentAccountRightsService;
use DDD\Domain\AI\Services\Conversations\Privacy\AIConversationContentCodecService;
use DDD\Domain\AI\Entities\Conversations\Messages\ToolCall;
use DDD\Domain\AI\Entities\MCPPackages\MCPToolEffectCatalog;
use DDD\Domain\Base\Entities\DefaultObject;
use DDD\Domain\Base\Repo\DB\Attributes\EntityCache;
use DDD\Domain\Base\Repo\DB\DBEntity;
use DDD\Domain\Base\Repo\DB\Dialect\Json\JsonPath;
use DDD\Domain\Base\Repo\DB\Doctrine\DoctrineModel;
use DDD\Domain\Base\Repo\DB\Doctrine\DoctrineQueryBuilder;
use DDD\Domain\Base\Repo\DB\Doctrine\EntityManagerFactory;
use DDD\Infrastructure\Base\DateTime\DateTime;
use DDD\Infrastructure\Exceptions\InternalErrorException;
use DDD\Infrastructure\Services\DDDService;
use Doctrine\DBAL\Exception as DBALException;

/**
 * @method AIConversationMessage find(DoctrineQueryBuilder|string|int $idOrQueryBuilder, bool $useEntityRegistryCache = true, ?DoctrineModel &$loadedOrmInstance = null, bool $deferredCaching = false)
 * @property DBAIConversationMessageModel $ormInstance
 */
#[EntityCache(useExtendedRegistryCache: false, ttl: 0)]
class DBAIConversationMessage extends DBEntity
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
        $mapped = parent::mapToRepository($entity, $restrictToPropertyNames);
        if ($mapped) {
            $this->encodePrivateContentOfOrmInstance($entity);
        }
        return $mapped;
    }

    /** @var bool While the write rights are applied: the read rule takes the conversation's owner rule ({@see self::applyUpdateRightsQuery()}) */
    protected static bool $isApplyingWriteRights = false;

    public const string BASE_ENTITY_CLASS = AIConversationMessage::class;
    public const string BASE_ORM_MODEL = DBAIConversationMessageModel::class;


    /**
     * Set true to INCLUDE soft-deleted (truncated) messages in reads — used ONLY by
     * {@see \DDD\Domain\AI\Services\Conversations\AIConversationMessagesService::truncateFrom} while it persists the
     * marker: update()'s post-write re-find would otherwise apply the truncatedAt filter to the row it just truncated,
     * find null, and crash. Toggled within a try/finally; PHP-FPM serves one request per worker, so it never leaks.
     */
    public static bool $includeTruncated = false;

    /** The key of a tool call's booked execution costs in its stored document ({@see ToolCall::$executionCosts}). */
    public const string TOOL_CALL_EXECUTION_COSTS_JSON_KEY = 'executionCosts';

    /** @var string[] The keys of {@see ToolCall::$executionCosts}' total inside the `toolCall` column, outermost first */
    public const array TOOL_CALL_EXECUTION_COST_JSON_KEYS = [self::TOOL_CALL_EXECUTION_COSTS_JSON_KEY, 'totalCostInUSD'];

    /**
     * The SQL of one row's contribution to its conversation's total cost — the SQL twin of
     * {@see AIConversationMessage::getCostInUSDIncludingToolCallExecution()}: the row's `costInUSD` plus the costs its
     * tool call's execution booked outside the model call (the web search fee, the page readings), read from the
     * `toolCall` JSON. Every raw-SQL reader of a conversation total sums THIS instead of `costInUSD`, so each amount
     * counts once. The execution cost reads NULL for a missing key and for a JSON null on both engines, so a row
     * without a tool call or without execution costs adds 0. The alias and the columns are written in backticks.
     *
     * The alias is written into the statement, so it must be a plain SQL identifier (letters, digits, underscore); any
     * other text is refused.
     *
     * @param string $messageTableAlias the alias of the message table in the caller's statement (`m`, `message`, …)
     * @return string
     * @throws InternalErrorException when the alias is no plain identifier
     */
    public static function buildCostInUSDIncludingToolCallExecutionSql(string $messageTableAlias): string
    {
        $toolCallExecutionCostInUSDSql = static::buildToolCallExecutionCostInUSDSql($messageTableAlias);
        return '(COALESCE(`' . $messageTableAlias . '`.`costInUSD`, 0) + ' . $toolCallExecutionCostInUSDSql . ')';
    }

    /**
     * The SQL of what one row's tool call booked while it ran ({@see ToolCall::$executionCosts}), 0 for a row without a
     * tool call or without execution costs — the second half of {@see buildCostInUSDIncludingToolCallExecutionSql()},
     * for a reader that shows the tool executions apart from the model steps.
     *
     * The alias is written into the statement, so it must be a plain SQL identifier (letters, digits, underscore); any
     * other text is refused.
     *
     * @param string $messageTableAlias the alias of the message table in the caller's statement (`m`, `message`, …)
     * @return string
     * @throws InternalErrorException when the alias is no plain identifier
     */
    public static function buildToolCallExecutionCostInUSDSql(string $messageTableAlias): string
    {
        if (preg_match('/^[A-Za-z_][A-Za-z0-9_]*$/', $messageTableAlias) !== 1) {
            throw new InternalErrorException('The message table alias must be a plain SQL identifier.');
        }
        $toolCallExecutionCostSql = static::buildToolCallExecutionCostSql('`' . $messageTableAlias . '`.`toolCall`');
        return 'COALESCE(' . $toolCallExecutionCostSql . ', 0)';
    }

    /**
     * The SQL that reads the execution cost of a row's tool call as a decimal, NULL where the document carries none.
     *
     * This fragment sits inside sums over every row of a conversation and over the rows of many conversations, and a
     * `toolCall` document carries the tool's whole result, so the cost of the read is the number of times the engine
     * parses the document. The dialect's decimal read parses it once per row on both engines.
     *
     * @param string $toolCallColumnSql the quoted `toolCall` column of the caller's statement
     * @return string
     */
    protected static function buildToolCallExecutionCostSql(string $toolCallColumnSql): string
    {
        return EntityManagerFactory::getDialect()->jsonDecimal(
            $toolCallColumnSql,
            JsonPath::fromKeys(...self::TOOL_CALL_EXECUTION_COST_JSON_KEYS),
            16,
            8
        );
    }

    /**
     * A row stored before tool calls carried their effect gets its tool's effect from the code
     * metadata as it is loaded — the row's readers ask the call itself; a stamped row (including a declared "none") keeps
     * the kind it ran with.
     */
    protected function mapToEntityWithPlainContent(bool $useEntityRegistryCache = true, array $initiatorClasses = []): ?DefaultObject
    {
        $aIConversationMessage = parent::mapToEntity($useEntityRegistryCache, $initiatorClasses);
        if ($aIConversationMessage instanceof AIConversationMessage) {
            static::fillUnstampedToolCallEffect($aIConversationMessage);
        }
        return $aIConversationMessage;
    }

    /** The loaded row's tool call gets its tool's effect when it carries no stamp at all. */
    protected static function fillUnstampedToolCallEffect(AIConversationMessage $aIConversationMessage): void
    {
        $toolCall = isset($aIConversationMessage->toolCall) ? $aIConversationMessage->toolCall : null;
        if ($toolCall instanceof ToolCall && !$toolCall->isEffectStamped()) {
            $toolCall->stampEffect(MCPToolEffectCatalog::getEffectForToolName((string)($toolCall->name ?? '')));
        }
    }

    /**
     * Applies restrictions based on Auth::instance()->getAccount: the truncated filter on every read, then the account
     * read rights of the owning conversation ({@see AgentAccountRightsService::applyConversationReadRights()}: the
     * owner, and the members of the shared space it works in).
     * @param DoctrineQueryBuilder $queryBuilder
     * @return bool
     */
    public static function applyReadRightsQuery(DoctrineQueryBuilder &$queryBuilder): bool
    {
        $baseModelAlias = static::getBaseModelAlias();

        // Exclude soft-deleted (truncated) messages from EVERY read — independent of rights. Admin/eval/CLI bypass
        // rights ($applyRightsRestrictions = false) but must STILL never load a truncated tail, else the agent loop
        // re-drives the pruned messages and the edit/delete-from is a no-op. Added before the rights
        // gate; the method returns true when applied so the expand-merge includes it on nested message loads too.
        // EXCEPT while truncateFrom is persisting the marker (see $includeTruncated): update()'s post-write re-find
        // would otherwise apply this filter to the row it just truncated, find null, and crash.
        $truncatedFilterApplied = false;
        if (!self::$includeTruncated) {
            $queryBuilder->andWhere("$baseModelAlias.truncatedAt is null");
            $truncatedFilterApplied = true;
        }

        if (!self::$applyRightsRestrictions) {
            return $truncatedFilterApplied;
        }

        /** @var AgentAccountRightsService $agentAccountRightsService */
        $agentAccountRightsService = DDDService::instance()->getService(AgentAccountRightsService::class);
        if (static::$isApplyingWriteRights) {
            return $agentAccountRightsService->applyAccountReadRights($queryBuilder, $baseModelAlias, 'aiConversation');
        }
        return $agentAccountRightsService->applyConversationReadRights($queryBuilder, $baseModelAlias, 'aiConversation');
    }

    /**
     * Update and delete through the rights: the read rule with the owner rule of the conversation — a member of a
     * shared space reads a colleague's transcript, never changes it.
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
     * FLEET-WIDE tool-response TOTALS per tool over one range for the agent admin control panel, as the
     * {@see AgentToolResponseStats} set: per tool the call count and the sum / average / max of the tool-result
     * character lengths — the "which tool must be optimised" ranking (`toLlmMarkdown` / payload-reduction lever),
     * heaviest total first. Served by the STORED generated columns `virtualCreatedDate` / `virtualToolName` /
     * `virtualToolResultChars` and their covering composite index (index-only aggregation).
     *
     * ⚠️ Throws while the `virtual*` columns are not applied on the database yet — the caller
     * maps that to `AgentControlPanelStatistics::$toolResponseDataAvailable = false` instead of failing the panel.
     *
     * @param AgentConversationPopulationScope|null $populationScope Only the calls of the conversations of this scope
     * (the control panel passes the environment of the process without evaluation runs); null = every call of the
     * table. With a scope the read is no longer served by the covering index alone.
     * @throws DBALException
     */
    public function findToolResponseStats(DateTime $from, DateTime $to, ?AgentConversationPopulationScope $populationScope = null): AgentToolResponseStats
    {
        $connection = EntityManagerFactory::getInstance()->getConnection();
        $tableName = DBAIConversationMessageModel::getTableName();
        $populationFilter = $populationScope !== null ? 'AND ' . $populationScope->buildMembershipConditionSql('`aiConversationId`') : '';

        // The sum of a tool whose calls all carry no result reads 0, not NULL: a NULL sorts last in a descending
        // order on MariaDB and first on PostgreSQL.
        $sql = <<<SQL
            SELECT
                `virtualToolName` AS `toolName`,
                COUNT(*) AS `callCount`,
                COALESCE(SUM(`virtualToolResultChars`), 0) AS `sumResultChars`,
                AVG(`virtualToolResultChars`) AS `avgResultChars`,
                MAX(`virtualToolResultChars`) AS `maxResultChars`
            FROM `$tableName`
            WHERE `virtualCreatedDate` >= :fromDay
            AND `virtualCreatedDate` <= :toDay
            AND `virtualToolName` IS NOT NULL
            $populationFilter
            GROUP BY `virtualToolName`
            ORDER BY `sumResultChars` DESC
        SQL;

        $statement = $connection->prepare($sql);
        $statement->bindValue('fromDay', $from->format('Y-m-d'));
        $statement->bindValue('toDay', $to->format('Y-m-d'));
        foreach ($populationScope?->getSqlParameters() ?? [] as $parameterName => $parameterValue) {
            $statement->bindValue($parameterName, $parameterValue);
        }

        $agentToolResponseStats = new AgentToolResponseStats();
        foreach ($statement->executeQuery()->fetchAllAssociative() as $toolStatRow) {
            $agentToolResponseStat = new AgentToolResponseStat();
            $agentToolResponseStat->toolName = (string)$toolStatRow['toolName'];
            $agentToolResponseStat->callCount = (int)$toolStatRow['callCount'];
            $agentToolResponseStat->sumResultChars = (int)$toolStatRow['sumResultChars'];
            $agentToolResponseStat->avgResultChars = (int)round((float)$toolStatRow['avgResultChars']);
            $agentToolResponseStat->maxResultChars = (int)$toolStatRow['maxResultChars'];
            $agentToolResponseStats->add($agentToolResponseStat);
        }
        return $agentToolResponseStats;
    }

    /**
     * The percentile of the result length per tool over a range of days, by the nearest-rank rule: the smallest
     * result length that at least `$percentile` percent of the tool's calls do not exceed (for 95: the length 19 of
     * 20 calls stay at or below). Calls without a stored result are left out, as in the average of
     * {@see self::findToolResponseStats()}.
     *
     * Exact, and the same statement on both engines: the calls of a tool are numbered by their result length
     * (`ROW_NUMBER()` and `COUNT(*)` as window functions, MariaDB 10.2 and PostgreSQL), and the call at the rank
     * `CEIL(percentile / 100 × calls)` is read. The ordered-set aggregate `PERCENTILE_CONT` is an aggregate on
     * PostgreSQL and a window function on MariaDB, so it has no common form.
     *
     * @param DateTime $from
     * @param DateTime $to
     * @param int $percentile 1–100
     * @param AgentConversationPopulationScope|null $populationScope Only the calls of the conversations of this
     * scope; null = every call of the table.
     * @return array<string, int> tool name => result length in characters
     * @throws DBALException while the `virtual*` columns are not applied on the database, or on an engine without
     *                       window functions
     */
    public function findToolResultCharsPercentileByToolName(
        DateTime $from,
        DateTime $to,
        int $percentile = 95,
        ?AgentConversationPopulationScope $populationScope = null
    ): array {
        $tableName = DBAIConversationMessageModel::getTableName();
        $percentile = max(1, min(100, $percentile));
        // an exact decimal on both engines (`0.95`), written into the statement: it is a clamped integer
        $percentileFraction = number_format($percentile / 100, 2, '.', '');
        $populationFilter = $populationScope !== null ? 'AND ' . $populationScope->buildMembershipConditionSql('`aiConversationId`') : '';

        $sql = <<<SQL
            SELECT `rankedCall`.`toolName` AS `toolName`, `rankedCall`.`resultChars` AS `resultChars`
            FROM (
                SELECT
                    `virtualToolName` AS `toolName`,
                    `virtualToolResultChars` AS `resultChars`,
                    ROW_NUMBER() OVER (PARTITION BY `virtualToolName` ORDER BY `virtualToolResultChars` ASC, `id` ASC) AS `rankInTool`,
                    COUNT(*) OVER (PARTITION BY `virtualToolName`) AS `callsOfTool`
                FROM `$tableName`
                WHERE `virtualCreatedDate` >= :fromDay
                AND `virtualCreatedDate` <= :toDay
                AND `virtualToolName` IS NOT NULL
                AND `virtualToolResultChars` IS NOT NULL
                $populationFilter
            ) `rankedCall`
            WHERE `rankedCall`.`rankInTool` = CEIL($percentileFraction * `rankedCall`.`callsOfTool`)
        SQL;

        $percentileRows = EntityManagerFactory::getInstance()->getConnection()->fetchAllAssociative(
            $sql,
            ['fromDay' => $from->format('Y-m-d'), 'toDay' => $to->format('Y-m-d')] + ($populationScope?->getSqlParameters() ?? [])
        );
        $resultCharsByToolName = [];
        foreach ($percentileRows as $percentileRow) {
            $resultCharsByToolName[(string)$percentileRow['toolName']] = (int)$percentileRow['resultChars'];
        }
        return $resultCharsByToolName;
    }

    /**
     * The nearest-rank percentile of a list of values: the value at the rank `ceil(percentile / 100 × count)` of the
     * ascending list — the rule of {@see self::findToolResultCharsPercentileByToolName()}, for a caller that holds
     * the values. Null for an empty list.
     *
     * @param int[] $values
     * @param int $percentile 1–100
     * @return int|null
     */
    public static function calculateNearestRankPercentile(array $values, int $percentile = 95): ?int
    {
        if ($values === []) {
            return null;
        }
        $values = array_map('intval', array_values($values));
        sort($values);
        $percentile = max(1, min(100, $percentile));
        $rank = (int)ceil($percentile / 100 * count($values));
        return $values[max(1, $rank) - 1];
    }

    /**
     * The drill-down behind ONE row of {@see self::findToolResponseStats()}: every tool-call occurrence of ONE tool
     * over a range as {@see AgentToolResponseSamples} — message id, conversation id, when, result/arguments chars —
     * LARGEST result first, so the fattest real payloads are on top for inspection (the
     * per-tool view of an application's debug console command). Served by the `virtual*` tool-size columns.
     *
     * @throws DBALException
     */
    public function findLargestToolResponseSamples(string $toolName, DateTime $from, DateTime $to, int $limit = 20): AgentToolResponseSamples
    {
        $connection = EntityManagerFactory::getInstance()->getConnection();
        $tableName = DBAIConversationMessageModel::getTableName();
        $limit = max(1, min(500, $limit));
        // a sample points at a message to inspect: never one of a private conversation
        $notPrivateConditionSql = AIConversationContentCodecService::buildConversationIsNotContentPrivateSqlPredicate('`aiConversationId`');

        // A call without a result sorts as 0 characters, so it comes last on both engines (a NULL sorts last in a
        // descending order on MariaDB and first on PostgreSQL).
        $sql = <<<SQL
            SELECT
                `id`,
                `aiConversationId`,
                `created`,
                `virtualToolResultChars` AS `resultChars`,
                COALESCE(`virtualToolArgumentsChars`, 0) AS `argumentsChars`
            FROM `$tableName`
            WHERE `virtualCreatedDate` >= :fromDay
            AND `virtualCreatedDate` <= :toDay
            AND `virtualToolName` = :toolName
            AND $notPrivateConditionSql
            ORDER BY COALESCE(`virtualToolResultChars`, 0) DESC
            LIMIT $limit
        SQL;

        $statement = $connection->prepare($sql);
        $statement->bindValue('fromDay', $from->format('Y-m-d'));
        $statement->bindValue('toDay', $to->format('Y-m-d'));
        $statement->bindValue('toolName', $toolName);

        $agentToolResponseSamples = new AgentToolResponseSamples();
        foreach ($statement->executeQuery()->fetchAllAssociative() as $sampleRow) {
            $agentToolResponseSample = new AgentToolResponseSample();
            $agentToolResponseSample->messageId = (int)$sampleRow['id'];
            $agentToolResponseSample->conversationId = (int)$sampleRow['aiConversationId'];
            $agentToolResponseSample->created = $sampleRow['created'] !== null ? new DateTime((string)$sampleRow['created']) : null;
            $agentToolResponseSample->resultChars = (int)$sampleRow['resultChars'];
            $agentToolResponseSample->argumentsChars = (int)$sampleRow['argumentsChars'];
            $agentToolResponseSamples->add($agentToolResponseSample);
        }
        return $agentToolResponseSamples;
    }
}