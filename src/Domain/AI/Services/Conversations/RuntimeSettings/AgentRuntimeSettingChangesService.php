<?php

declare(strict_types=1);

namespace DDD\Domain\AI\Services\Conversations\RuntimeSettings;

use DDD\Domain\AI\Entities\Conversations\RuntimeSettings\AgentRuntimeSettingChange;
use DDD\Domain\AI\Entities\Conversations\RuntimeSettings\AgentRuntimeSettingChanges;
use DDD\Domain\AI\Repo\DB\Conversations\RuntimeSettings\DBAgentRuntimeSettingChange;
use DDD\Domain\AI\Repo\DB\Conversations\RuntimeSettings\DBAgentRuntimeSettingChanges;
use DDD\Domain\Base\Services\EntitiesService;
use DDD\Infrastructure\Exceptions\BadRequestException;
use DDD\Infrastructure\Exceptions\InternalErrorException;
use Psr\Cache\InvalidArgumentException;
use ReflectionException;

/**
 * The recorded changes of the runtime settings ({@see AgentRuntimeSettingChange}). The rows are written by
 * {@see AgentRuntimeSettingsService::updateSettings()}; this service reads them.
 *
 * @method AgentRuntimeSettingChange|null find(int|string|null $entityId, bool $useEntityRegistrCache = true)
 * @method AgentRuntimeSettingChanges|null findAll(?int $offset = null, $limit = null, bool $useEntityRegistrCache = true)
 * @method DBAgentRuntimeSettingChange getEntityRepoClassInstance()
 * @method DBAgentRuntimeSettingChanges getEntitySetRepoClassInstance()
 */
class AgentRuntimeSettingChangesService extends EntitiesService
{
    public const string DEFAULT_ENTITY_CLASS = AgentRuntimeSettingChange::class;

    /**
     * The newest changes of one environment's settings, the newest first, under the caller's read rights.
     *
     * @param string $environment
     * @param int $limit at most 200
     * @return AgentRuntimeSettingChanges
     * @throws BadRequestException
     * @throws InternalErrorException
     * @throws InvalidArgumentException
     * @throws ReflectionException
     */
    public function findNewestChangesOfEnvironment(string $environment, int $limit = 20): AgentRuntimeSettingChanges
    {
        $repoClass = $this->getEntitySetRepoClassInstance();
        $queryBuilder = $repoClass::createQueryBuilder();
        $baseModelAlias = $repoClass::getBaseModelAlias();
        $queryBuilder->andWhere("{$baseModelAlias}.environment = :environment")
            ->setParameter('environment', $environment)
            ->orderBy("{$baseModelAlias}.id", 'DESC')
            ->setMaxResults(max(1, min(200, $limit)));
        return $repoClass->find($queryBuilder, false) ?? AgentRuntimeSettingChanges::newInstance();
    }
}
