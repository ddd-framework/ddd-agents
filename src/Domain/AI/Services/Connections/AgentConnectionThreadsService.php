<?php

declare(strict_types=1);

namespace DDD\Domain\AI\Services\Connections;

use DDD\Domain\AI\Entities\Connections\AgentConnection;
use DDD\Domain\AI\Entities\Connections\AgentConnectionLastActivities;
use DDD\Domain\AI\Entities\Connections\AgentConnectionThread;
use DDD\Domain\AI\Entities\Connections\AgentConnectionThreads;
use DDD\Domain\Base\Services\EntitiesService;
use DDD\Infrastructure\Base\DateTime\DateTime;
use DDD\Infrastructure\Services\DDDService;

/**
 * Reads and writes of {@see AgentConnectionThread}.
 *
 * @method AgentConnectionThread|null find(int|string|null $entityId, bool $useEntityRegistrCache = true)
 * @method AgentConnectionThreads findAll(?int $offset = null, $limit = null, bool $useEntityRegistrCache = true)
 * @method AgentConnectionThread update(AgentConnectionThread &$entity)
 */
class AgentConnectionThreadsService extends EntitiesService
{
    public const string DEFAULT_ENTITY_CLASS = AgentConnectionThread::class;

    /**
     * Per channel of a connection the last message received there (the latest `lastInboundAt` of its threads), read
     * without rights for the admin screens; channels without a received message are missing
     */
    public function findLastInboundByChannelOfConnection(AgentConnection $agentConnection): AgentConnectionLastActivities
    {
        return $this->findLastInboundGroupedBy($agentConnection, 'externalChannelId');
    }

    /**
     * Per account the last message it sent the agent through a connection (the latest `lastInboundAt` of the threads it
     * opened), keyed by the account id as text; read without rights for the admin screens
     */
    public function findLastInboundByOpeningAccountOfConnection(AgentConnection $agentConnection): AgentConnectionLastActivities
    {
        return $this->findLastInboundGroupedBy($agentConnection, 'openedByAccountId');
    }

    /** The latest `lastInboundAt` of the connection's threads per value of one column (`externalChannelId`, `openedByAccountId`) */
    protected function findLastInboundGroupedBy(AgentConnection $agentConnection, string $groupColumn): AgentConnectionLastActivities
    {
        $agentConnectionLastActivities = new AgentConnectionLastActivities();
        DDDService::instance()->deactivateEntityRightsRestrictions();
        try {
            $repository = AgentConnectionThreads::getRepoClassInstance();
            $alias = $repository::getBaseModelAlias();
            $queryBuilder = $repository::createQueryBuilder(true);
            $queryBuilder->select("$alias.$groupColumn AS activityKey, MAX($alias.lastInboundAt) AS lastActiveAt")
                ->andWhere("$alias.agentConnectionId = :agentConnectionId")->setParameter('agentConnectionId', (int)$agentConnection->id)
                ->andWhere("$alias.$groupColumn IS NOT NULL")
                ->andWhere("$alias.lastInboundAt IS NOT NULL")
                ->groupBy("$alias.$groupColumn");
            $rows = $queryBuilder->getQuery()->getArrayResult();
        } finally {
            DDDService::instance()->restoreEntityRightsRestrictionsStateSnapshot();
        }
        foreach ($rows as $row) {
            $agentConnectionLastActivities->addLaterOf((string)$row['activityKey'], static::toDateTime($row['lastActiveAt'] ?? null));
        }
        return $agentConnectionLastActivities;
    }

    /** A time of an aggregate result (a string on MariaDB and PostgreSQL, a date object on some drivers) */
    public static function toDateTime(mixed $value): ?DateTime
    {
        if ($value instanceof \DateTimeInterface) {
            return DateTime::fromTimestamp($value->getTimestamp());
        }
        if (!is_string($value) || trim($value) === '') {
            return null;
        }
        $timestamp = strtotime($value . (preg_match('/(Z|[+-]\d{2}:?\d{2})$/', $value) === 1 ? '' : ' UTC'));
        return $timestamp === false ? null : DateTime::fromTimestamp($timestamp);
    }
}
