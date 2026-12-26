<?php

declare(strict_types=1);

namespace DDD\Domain\AI\Services\Conversations\ControlPanel;

use DDD\Domain\AI\Entities\Conversations\ControlPanel\AgentConversationPopulation;
use DDD\Domain\AI\Entities\Conversations\ControlPanel\AgentConversationPopulationScope;
use DDD\Domain\AI\Repo\DB\Conversations\DBAIConversationModel;
use DDD\Domain\AI\Repo\DB\Conversations\DBAIConversations;
use DDD\Domain\AI\Repo\DB\Conversations\Messages\DBAIConversationMessageModel;
use DDD\Domain\AI\Repo\DB\Conversations\TurnEvents\DBAIConversationTurnEventModel;
use DDD\Domain\Base\Repo\DB\Doctrine\EntityManagerFactory;
use DDD\Infrastructure\Base\DateTime\DateTime;
use DDD\Infrastructure\Services\DDDService;
use DDD\Infrastructure\Services\Service;

/**
 * Resolves the conversations of a population ({@see AgentConversationPopulation}) that were active in a window into a
 * scope ({@see AgentConversationPopulationScope}) the aggregates of an admin read restrict their rows with.
 *
 * WHY ONCE. The environment of a conversation is a key inside the JSON document of its working state and the
 * evaluation mark a key of its run settings; neither is a column with an index. A statement that filters on them
 * reads those documents for every conversation it touches. This service reads them once per window: it first takes
 * the conversations that have a message row, a turn event or their start in the window (three indexed range reads),
 * and reads the marks on the roots of only those. The result is kept for the request and, shared between the
 * processes, for {@see AgentAdminReadCacheService::POPULATION_SCOPE_TTL_SECONDS} seconds: a conversation started
 * within that time is counted on the next resolve.
 */
class AgentConversationPopulationService extends Service
{
    /**
     * @var int The most member ids a scope carries as a list. A window with more members gets a scope that selects
     *     them inside each statement.
     */
    public const int MAX_LISTED_MEMBER_CONVERSATION_IDS = 20000;

    /** @var AgentConversationPopulationScope[] The scopes resolved in this process, by their cache key; a cache of the service, never serialised */
    protected array $resolvedScopesByCacheKey = [];

    /** @var int[] When each scope of this process was resolved (a timestamp), by its cache key: a long-lived process resolves again after the cache lifetime; never serialised */
    protected array $resolvedAtByCacheKey = [];

    /**
     * The scope of a population for a window. A population without a restriction answers the unrestricted scope
     * without a read.
     *
     * @param AgentConversationPopulation $agentConversationPopulation
     * @param DateTime $windowFrom the start of the window: the earliest moment any statement of the read covers
     * @param DateTime $windowTo the end of the window
     * @param bool $useCache false = resolve again and store the result
     * @return AgentConversationPopulationScope
     * @throws \Doctrine\DBAL\Exception
     */
    public function resolveScope(
        AgentConversationPopulation $agentConversationPopulation,
        DateTime $windowFrom,
        DateTime $windowTo,
        bool $useCache = true
    ): AgentConversationPopulationScope {
        if (!$agentConversationPopulation->isRestricted()) {
            return AgentConversationPopulationScope::unrestricted($agentConversationPopulation);
        }
        $cacheKey = static::buildScopeCacheKey($agentConversationPopulation, $windowFrom, $windowTo);
        $isResolvedInThisProcess = isset($this->resolvedScopesByCacheKey[$cacheKey])
            && time() - ($this->resolvedAtByCacheKey[$cacheKey] ?? 0) < AgentAdminReadCacheService::POPULATION_SCOPE_TTL_SECONDS;
        if ($useCache && $isResolvedInThisProcess) {
            return $this->resolvedScopesByCacheKey[$cacheKey];
        }
        if ($useCache) {
            // a scope resolved for a wider window holds every member of a period inside it
            $coveringScope = $this->findResolvedScopeCoveringPeriod($agentConversationPopulation, $windowFrom, $windowTo);
            if ($coveringScope !== null) {
                return $coveringScope;
            }
        }
        $agentAdminReadCacheService = $this->getAgentAdminReadCacheService();
        $cachedConversationIds = $useCache ? $agentAdminReadCacheService->read($cacheKey) : null;
        if (is_array($cachedConversationIds)) {
            $agentConversationPopulationScope = AgentConversationPopulationScope::ofConversationIds($agentConversationPopulation, $windowFrom, $windowTo, $cachedConversationIds);
            $this->resolvedScopesByCacheKey[$cacheKey] = $agentConversationPopulationScope;
            $this->resolvedAtByCacheKey[$cacheKey] = time();
            return $agentConversationPopulationScope;
        }

        $memberConversationIds = $this->findMemberConversationIds($agentConversationPopulation, $windowFrom, $windowTo, static::MAX_LISTED_MEMBER_CONVERSATION_IDS + 1);
        if (count($memberConversationIds) > static::MAX_LISTED_MEMBER_CONVERSATION_IDS) {
            $agentConversationPopulationScope = AgentConversationPopulationScope::ofMemberConversationIdsSql(
                $agentConversationPopulation,
                $windowFrom,
                $windowTo,
                static::buildMemberConversationIdsSql($agentConversationPopulation, 'scope'),
                static::buildMemberConversationIdsSqlParameters($agentConversationPopulation, $windowFrom, $windowTo, 'scope')
            );
        } else {
            $agentConversationPopulationScope = AgentConversationPopulationScope::ofConversationIds($agentConversationPopulation, $windowFrom, $windowTo, $memberConversationIds);
            $agentAdminReadCacheService->write($cacheKey, $agentConversationPopulationScope->conversationIds, AgentAdminReadCacheService::POPULATION_SCOPE_TTL_SECONDS);
        }
        $this->resolvedScopesByCacheKey[$cacheKey] = $agentConversationPopulationScope;
        $this->resolvedAtByCacheKey[$cacheKey] = time();
        return $agentConversationPopulationScope;
    }

    /**
     * The scope of the environment of the process without evaluation runs — the population every admin figure counts
     * by default — for a window.
     *
     * @param DateTime $windowFrom
     * @param DateTime $windowTo
     * @return AgentConversationPopulationScope
     * @throws \Doctrine\DBAL\Exception
     */
    public function resolveScopeOfCurrentEnvironment(DateTime $windowFrom, DateTime $windowTo): AgentConversationPopulationScope
    {
        return $this->resolveScope(AgentConversationPopulation::ofCurrentEnvironment(), $windowFrom, $windowTo);
    }

    /**
     * A scope of the same population resolved in this process, still within its lifetime, whose window holds the
     * given period; null when there is none.
     *
     * @param AgentConversationPopulation $agentConversationPopulation
     * @param DateTime $from
     * @param DateTime $to
     * @return AgentConversationPopulationScope|null
     */
    protected function findResolvedScopeCoveringPeriod(AgentConversationPopulation $agentConversationPopulation, DateTime $from, DateTime $to): ?AgentConversationPopulationScope
    {
        $populationCacheKeyPart = $agentConversationPopulation->buildCacheKeyPart();
        foreach ($this->resolvedScopesByCacheKey as $resolvedCacheKey => $resolvedScope) {
            if (time() - ($this->resolvedAtByCacheKey[$resolvedCacheKey] ?? 0) >= AgentAdminReadCacheService::POPULATION_SCOPE_TTL_SECONDS) {
                continue;
            }
            if ($resolvedScope->population->buildCacheKeyPart() === $populationCacheKeyPart && $resolvedScope->coversPeriod($from, $to)) {
                return $resolvedScope;
            }
        }
        return null;
    }

    /**
     * The key a resolved scope is stored under: the population and the two moments of the window. Pure.
     *
     * @param AgentConversationPopulation $agentConversationPopulation
     * @param DateTime $windowFrom
     * @param DateTime $windowTo
     * @return string
     */
    public static function buildScopeCacheKey(AgentConversationPopulation $agentConversationPopulation, DateTime $windowFrom, DateTime $windowTo): string
    {
        return AgentAdminReadCacheService::buildCacheKey('populationScope', [
            'population' => $agentConversationPopulation->buildCacheKeyPart(),
            'from' => $windowFrom->format('Y-m-d H:i:s'),
            'to' => $windowTo->format('Y-m-d H:i:s'),
        ]);
    }

    /**
     * The statement that selects the ids of the members of a window: every conversation with a message row, a turn
     * event or its start in the window whose tree root belongs to the population. Pure.
     *
     * The three candidate reads are range reads over indexed columns (the stored day of a message row, the creation
     * of a turn event and of a conversation); the marks of the population are read on the root of each candidate
     * only. The root of a conversation is the conversation its `rootConversationId` or `supervisedConversationId`
     * names, else itself.
     *
     * @param AgentConversationPopulation $agentConversationPopulation
     * @param string $parameterPrefix a prefix of the statement's parameter names, so the statement can stand inside
     *                                another one
     * @return string binds `<prefix>From`, `<prefix>To`, `<prefix>FromDay`, `<prefix>ToDay` and the population's
     *                parameters ({@see self::buildMemberConversationIdsSqlParameters()})
     */
    public static function buildMemberConversationIdsSql(AgentConversationPopulation $agentConversationPopulation, string $parameterPrefix = 'population'): string
    {
        $conversationsTable = DBAIConversationModel::getTableName();
        $messagesTable = DBAIConversationMessageModel::getTableName();
        $turnEventsTable = DBAIConversationTurnEventModel::getTableName();
        return 'SELECT `populationMember`.`id` FROM `' . $conversationsTable . '` `populationMember`'
            . ' JOIN `' . $conversationsTable . '` `populationRoot` ON `populationRoot`.`id` ='
            . ' COALESCE(`populationMember`.`rootConversationId`, `populationMember`.`supervisedConversationId`, `populationMember`.`id`)'
            . ' WHERE `populationMember`.`id` IN ('
            . 'SELECT `populationMessage`.`aiConversationId` FROM `' . $messagesTable . '` `populationMessage`'
            . " WHERE `populationMessage`.`virtualCreatedDate` >= :{$parameterPrefix}FromDay AND `populationMessage`.`virtualCreatedDate` <= :{$parameterPrefix}ToDay"
            . ' UNION ALL SELECT `populationStarted`.`id` FROM `' . $conversationsTable . '` `populationStarted`'
            . " WHERE `populationStarted`.`created` >= :{$parameterPrefix}From AND `populationStarted`.`created` <= :{$parameterPrefix}To"
            . ' UNION ALL SELECT `populationTurnEvent`.`aiConversationId` FROM `' . $turnEventsTable . '` `populationTurnEvent`'
            . " WHERE `populationTurnEvent`.`created` >= :{$parameterPrefix}From AND `populationTurnEvent`.`created` <= :{$parameterPrefix}To"
            . ') AND ' . $agentConversationPopulation->buildConversationConditionSql('populationRoot')
            // a private conversation is no member of a report: the mark is read on the root, like every mark of the
            // population (a delegated child inherits it, a supervisor conversation belongs to the conversation it watches)
            . ' AND NOT (' . DBAIConversations::buildIsContentPrivatePredicate('populationRoot') . ')';
    }

    /**
     * The values {@see self::buildMemberConversationIdsSql()} binds.
     *
     * @param AgentConversationPopulation $agentConversationPopulation
     * @param DateTime $windowFrom
     * @param DateTime $windowTo
     * @param string $parameterPrefix
     * @return array<string, mixed>
     */
    public static function buildMemberConversationIdsSqlParameters(
        AgentConversationPopulation $agentConversationPopulation,
        DateTime $windowFrom,
        DateTime $windowTo,
        string $parameterPrefix = 'population'
    ): array {
        return [
            $parameterPrefix . 'From' => $windowFrom->format('Y-m-d H:i:s'),
            $parameterPrefix . 'To' => $windowTo->format('Y-m-d H:i:s'),
            $parameterPrefix . 'FromDay' => $windowFrom->format('Y-m-d'),
            $parameterPrefix . 'ToDay' => $windowTo->format('Y-m-d'),
        ] + $agentConversationPopulation->getSqlParameters();
    }

    /**
     * The ids of the members of a window.
     *
     * @param AgentConversationPopulation $agentConversationPopulation
     * @param DateTime $windowFrom
     * @param DateTime $windowTo
     * @param int $limit
     * @return int[]
     * @throws \Doctrine\DBAL\Exception
     */
    protected function findMemberConversationIds(AgentConversationPopulation $agentConversationPopulation, DateTime $windowFrom, DateTime $windowTo, int $limit): array
    {
        $memberConversationIds = EntityManagerFactory::getInstance()->getConnection()->fetchFirstColumn(
            static::buildMemberConversationIdsSql($agentConversationPopulation) . ' LIMIT ' . max(1, $limit),
            static::buildMemberConversationIdsSqlParameters($agentConversationPopulation, $windowFrom, $windowTo)
        );
        return array_map('intval', $memberConversationIds);
    }

    protected function getAgentAdminReadCacheService(): AgentAdminReadCacheService
    {
        /** @var AgentAdminReadCacheService $agentAdminReadCacheService */
        $agentAdminReadCacheService = DDDService::instance()->getService(AgentAdminReadCacheService::class);
        return $agentAdminReadCacheService;
    }
}
