<?php

declare(strict_types=1);

namespace DDD\Domain\AI\Repo\DB\Chronicles;

use DDD\Domain\AI\Entities\Chronicles\ChronicleNode;
use DDD\Domain\AI\Services\Chronicles\ChronicleAreasService;
use DDD\Domain\Base\Entities\DefaultObject;
use DDD\Domain\Base\Repo\DB\DBEntity;
use DDD\Domain\Base\Repo\DB\Doctrine\DoctrineModel;
use DDD\Domain\Base\Repo\DB\Doctrine\DoctrineQueryBuilder;
use DDD\Infrastructure\Services\AuthService;
use DDD\Infrastructure\Services\DDDService;

/**
 * Who reads the chronicle: the authenticated account reads the entries of the areas
 * {@see ChronicleAreasService::findReadableAreaNamesOfAccount()} answers (the rule of each area is
 * {@see \DDD\Domain\AI\Services\Conversations\Rights\AgentAccountRightsService::isAccountReaderOfChronicleArea()}: by
 * default a reader of every agent row reads every area); nobody else any. No account writes an entry with its own
 * rights: {@see \DDD\Domain\AI\Services\Chronicles\ChronicleNodesService::storeNode()} stores it as the system.
 *
 * @method ChronicleNode find(DoctrineQueryBuilder|string|int $idOrQueryBuilder, bool $useEntityRegistryCache = true, ?DoctrineModel &$loadedOrmInstance = null, bool $deferredCaching = false)
 * @method ChronicleNode update(DefaultObject &$entity, int $depth = 1)
 * @property DBChronicleNodeModel $ormInstance
 */
class DBChronicleNode extends DBEntity
{
    public const string BASE_ENTITY_CLASS = ChronicleNode::class;

    public const string BASE_ORM_MODEL = DBChronicleNodeModel::class;

    /**
     * @param DoctrineQueryBuilder $queryBuilder
     * @return bool
     */
    public static function applyReadRightsQuery(DoctrineQueryBuilder &$queryBuilder): bool
    {
        if (!self::$applyRightsRestrictions) {
            return false;
        }
        /** @var ChronicleAreasService $chronicleAreasService */
        $chronicleAreasService = DDDService::instance()->getService(ChronicleAreasService::class);
        $readableAreaNames = $chronicleAreasService->findReadableAreaNamesOfAccount(AuthService::instance()->getAccount());
        $baseModelAlias = static::getBaseModelAlias();
        if ($readableAreaNames === []) {
            $queryBuilder->andWhere("$baseModelAlias.id is null");
            return true;
        }
        $queryBuilder->andWhere("$baseModelAlias.area IN (:{$baseModelAlias}_chronicleReadableAreas)")
            ->setParameter($baseModelAlias . '_chronicleReadableAreas', $readableAreaNames);
        return true;
    }

    /**
     * No account writes an entry with its own rights.
     *
     * @param DoctrineQueryBuilder $queryBuilder
     * @return bool
     */
    public static function applyUpdateRightsQuery(DoctrineQueryBuilder &$queryBuilder): bool
    {
        if (!self::$applyRightsRestrictions) {
            return false;
        }
        $baseModelAlias = static::getBaseModelAlias();
        $queryBuilder->andWhere("$baseModelAlias.id is null");
        return true;
    }

    /**
     * @param DoctrineQueryBuilder $queryBuilder
     * @return bool
     */
    public static function applyCreateRightsQuery(DoctrineQueryBuilder &$queryBuilder): bool
    {
        return static::applyUpdateRightsQuery($queryBuilder);
    }

    /**
     * @param DoctrineQueryBuilder $queryBuilder
     * @return bool
     */
    public static function applyDeleteRightsQuery(DoctrineQueryBuilder &$queryBuilder): bool
    {
        return static::applyUpdateRightsQuery($queryBuilder);
    }
}
