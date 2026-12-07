<?php

declare(strict_types=1);

namespace DDD\Domain\AI\Services\Connections;

use DDD\Domain\AI\Entities\Connections\AgentConnection;
use DDD\Domain\AI\Entities\Connections\AgentConnectionActionTarget;
use DDD\Domain\AI\Entities\Connections\AgentConnectionActionTargets;
use DDD\Domain\AI\Entities\Connections\AgentConnectionLastActivities;
use DDD\Domain\Base\Services\EntitiesService;
use DDD\Infrastructure\Services\DDDService;

/**
 * Reads and writes of {@see AgentConnectionActionTarget}.
 *
 * @method AgentConnectionActionTarget|null find(int|string|null $entityId, bool $useEntityRegistrCache = true)
 * @method AgentConnectionActionTargets findAll(?int $offset = null, $limit = null, bool $useEntityRegistrCache = true)
 * @method AgentConnectionActionTarget update(AgentConnectionActionTarget &$entity)
 */
class AgentConnectionActionTargetsService extends EntitiesService
{
    public const string DEFAULT_ENTITY_CLASS = AgentConnectionActionTarget::class;

    /**
     * Per target of a connection (a channel id: the audit keeps an internal target in clear) the last outward step done
     * to it, read without rights for the admin screens; targets without one are missing
     *
     * @param string[] $targets
     */
    public function findLastDoneByTargetOfConnection(AgentConnection $agentConnection, array $targets): AgentConnectionLastActivities
    {
        $agentConnectionLastActivities = new AgentConnectionLastActivities();
        $targets = array_values(array_unique(array_filter(array_map(static fn (string $target): string => mb_substr($target, 0, 255), $targets), static fn (string $target): bool => $target !== '')));
        if ($targets === []) {
            return $agentConnectionLastActivities;
        }
        DDDService::instance()->deactivateEntityRightsRestrictions();
        try {
            $repository = AgentConnectionActionTargets::getRepoClassInstance();
            $alias = $repository::getBaseModelAlias();
            $queryBuilder = $repository::createQueryBuilder(true);
            $queryBuilder->select("$alias.target AS activityKey, MAX($alias.doneAt) AS lastActiveAt")
                ->andWhere("$alias.agentConnectionId = :agentConnectionId")->setParameter('agentConnectionId', (int)$agentConnection->id)
                ->andWhere("$alias.target IN (:targets)")->setParameter('targets', $targets)
                ->groupBy("$alias.target");
            $rows = $queryBuilder->getQuery()->getArrayResult();
        } finally {
            DDDService::instance()->restoreEntityRightsRestrictionsStateSnapshot();
        }
        foreach ($rows as $row) {
            $agentConnectionLastActivities->addLaterOf((string)$row['activityKey'], AgentConnectionThreadsService::toDateTime($row['lastActiveAt'] ?? null));
        }
        return $agentConnectionLastActivities;
    }
}
