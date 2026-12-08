<?php

declare(strict_types=1);

namespace DDD\Domain\AI\Repo\DB\Connections;

use DDD\Domain\Base\Entities\EntitySet;
use DDD\Domain\Base\Repo\DB\Doctrine\DoctrineQueryBuilder;
use DDD\Domain\Base\Repo\DB\Doctrine\EntityManagerFactory;
use Doctrine\ORM\Query\Expr\From;

/**
 * The set repository beside {@see AgentConnectionAddedColumnsRepoTrait}: a list reads only the columns the table has
 * while the DDL of the added columns is missing. The select is narrowed before the set's own find, which adds the
 * model's select only when the query has none.
 */
trait AgentConnectionAddedColumnsRepoSetTrait
{
    public function find(
        ?DoctrineQueryBuilder $queryBuilder = null,
        bool $useEntityRegistrCache = true,
        array $initiatorClasses = []
    ): ?EntitySet {
        /** @var AgentConnectionAddedColumnsRepoTrait $baseRepoClass */
        $baseRepoClass = static::BASE_REPO_CLASS;
        $baseOrmModel = $baseRepoClass::BASE_ORM_MODEL;
        $addedColumnsSchemaService = $baseRepoClass::getAddedColumnsSchemaService();
        if ($addedColumnsSchemaService->findMissingColumnsOfModel($baseOrmModel) !== []) {
            $queryBuilder ??= EntityManagerFactory::getInstance()->createQueryBuilder();
            $selectsModel = false;
            foreach ($queryBuilder->getDQLPart('from') as $fromPart) {
                /** @var From $fromPart */
                if ($fromPart->getFrom() === $baseOrmModel) {
                    $selectsModel = true;
                }
            }
            if (!$selectsModel) {
                $queryBuilder->addSelect($baseOrmModel::MODEL_ALIAS)->from($baseOrmModel, $baseOrmModel::MODEL_ALIAS);
            }
            $addedColumnsSchemaService->narrowSelectToStoredColumns($queryBuilder, $baseOrmModel);
        }
        return parent::find($queryBuilder, $useEntityRegistrCache, $initiatorClasses);
    }
}
