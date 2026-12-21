<?php

declare(strict_types=1);

namespace DDD\Domain\AI\Services\Chronicles;

use DDD\Domain\AI\Entities\Chronicles\ChronicleNode;
use DDD\Domain\AI\Entities\Chronicles\ChronicleNodes;
use DDD\Domain\AI\Repo\DB\Chronicles\DBChronicleNode;
use DDD\Domain\AI\Repo\DB\Chronicles\DBChronicleNodes;
use DDD\Domain\Base\Repo\DB\Doctrine\DoctrineQueryBuilder;
use DDD\Domain\Base\Services\EntitiesService;
use DDD\Infrastructure\Base\DateTime\Date;
use DDD\Infrastructure\Exceptions\BadRequestException;
use DDD\Infrastructure\Exceptions\InternalErrorException;
use DDD\Infrastructure\Exceptions\NotFoundException;
use DDD\Infrastructure\Services\DDDService;
use Doctrine\ORM\Exception\ORMException;
use Doctrine\ORM\NonUniqueResultException;
use Doctrine\ORM\OptimisticLockException;
use Psr\Cache\InvalidArgumentException;
use ReflectionException;

/**
 * The entries of the agent's chronicle: reads with the caller's rights ({@see DBChronicleNode}), the one write as the
 * system ({@see storeNode()}, called only by {@see ChronicleWriterService}), and the reads of the writer as the system.
 *
 * @method ChronicleNode find(int|string|null $entityId, bool $useEntityRegistrCache = true)
 * @method ChronicleNodes findAll(?int $offset = null, $limit = null, bool $useEntityRegistrCache = true)
 * @method DBChronicleNode getEntityRepoClassInstance()
 * @method DBChronicleNodes getEntitySetRepoClassInstance()
 */
class ChronicleNodesService extends EntitiesService
{
    public const string DEFAULT_ENTITY_CLASS = ChronicleNode::class;

    /** @var int The most entries one list returns */
    public const int MAX_LIST_ROWS = 100;

    /** @var int The most covered entries a roll-up reads */
    public const int MAX_COVERED_NODES = 400;

    /**
     * @param int|null $chronicleNodeId
     * @return ChronicleNode The entry, read with the caller's rights
     * @throws NotFoundException When it does not exist or the caller may not read it
     * @throws BadRequestException
     * @throws InternalErrorException
     * @throws InvalidArgumentException
     * @throws ReflectionException
     */
    public function findOrFail(?int $chronicleNodeId): ChronicleNode
    {
        $throwErrorsBefore = $this->disableThrowErrors();
        try {
            $chronicleNode = $chronicleNodeId !== null && $chronicleNodeId > 0 ? $this->find($chronicleNodeId) : null;
        } finally {
            $this->restoreThrowErrors($throwErrorsBefore);
        }
        if (!$chronicleNode instanceof ChronicleNode) {
            throw new NotFoundException('Chronicle entry #' . ($chronicleNodeId ?? '?') . ' not found or not readable for this account (listChronicleNodes lists the readable ones)');
        }
        return $chronicleNode;
    }

    /**
     * Entries by criteria with the caller's rights, newest period first. A period filter selects the entries that
     * overlap [from, to].
     *
     * @param string[] $areas empty = every readable area
     * @param string[] $periodTypes empty = every interval
     * @param Date|null $from
     * @param Date|null $to
     * @param int $limit
     * @param int $offset
     * @return ChronicleNodes
     * @throws BadRequestException
     * @throws InternalErrorException
     * @throws InvalidArgumentException
     * @throws ReflectionException
     */
    public function findByCriteria(array $areas = [], array $periodTypes = [], ?Date $from = null, ?Date $to = null, int $limit = 30, int $offset = 0): ChronicleNodes
    {
        $repoClass = $this->getEntitySetRepoClassInstance();
        $baseModelAlias = $repoClass::getBaseModelAlias();
        $queryBuilder = $repoClass::createQueryBuilder();
        $this->addCriteria($queryBuilder, $baseModelAlias, $areas, $periodTypes, $from, $to);
        $queryBuilder->addOrderBy("$baseModelAlias.periodTo", 'DESC')
            ->addOrderBy("$baseModelAlias.periodFrom", 'DESC')
            ->addOrderBy("$baseModelAlias.area", 'ASC')
            ->setMaxResults(max(1, min(static::MAX_LIST_ROWS, $limit)))
            ->setFirstResult(max(0, $offset));
        return $repoClass->find($queryBuilder) ?? ChronicleNodes::newInstance();
    }

    /**
     * The total of {@see findByCriteria()} without the window, with the caller's rights.
     *
     * @param string[] $areas
     * @param string[] $periodTypes
     * @param Date|null $from
     * @param Date|null $to
     * @return int
     * @throws BadRequestException
     * @throws InternalErrorException
     * @throws InvalidArgumentException
     * @throws ReflectionException
     */
    public function countByCriteria(array $areas = [], array $periodTypes = [], ?Date $from = null, ?Date $to = null): int
    {
        $repoClass = $this->getEntitySetRepoClassInstance();
        $baseModelAlias = $repoClass::getBaseModelAlias();
        $queryBuilder = $repoClass::createQueryBuilder(true)->select("COUNT($baseModelAlias.id)");
        DBChronicleNode::applyReadRightsQuery($queryBuilder);
        $this->addCriteria($queryBuilder, $baseModelAlias, $areas, $periodTypes, $from, $to);
        return (int)$queryBuilder->getQuery()->getSingleScalarResult();
    }

    /**
     * @param string $area
     * @param string $periodType
     * @param Date $periodFrom
     * @return ChronicleNode|null The entry of one area and period, read as the system (the writer)
     * @throws BadRequestException
     * @throws InternalErrorException
     * @throws InvalidArgumentException
     * @throws ReflectionException
     */
    public function findByCoverageAsSystem(string $area, string $periodType, Date $periodFrom): ?ChronicleNode
    {
        $dddService = DDDService::instance();
        $dddService->deactivateEntityRightsRestrictions();
        try {
            $repoClass = $this->getEntitySetRepoClassInstance();
            $baseModelAlias = $repoClass::getBaseModelAlias();
            $queryBuilder = $repoClass::createQueryBuilder()
                ->andWhere("$baseModelAlias.coverageKey = :coverageKey")
                ->setParameter('coverageKey', ChronicleNode::buildCoverageKey($area, $periodType, $periodFrom))
                ->setMaxResults(1);
            return $repoClass->find($queryBuilder)?->first();
        } finally {
            $dddService->restoreEntityRightsRestrictionsStateSnapshot();
        }
    }

    /**
     * @param string $area
     * @param string $periodType
     * @param Date $from
     * @param Date $to
     * @return ChronicleNodes The entries of one area and interval inside [from, to], oldest first, read as the system (a
     *     roll-up's children)
     * @throws BadRequestException
     * @throws InternalErrorException
     * @throws InvalidArgumentException
     * @throws ReflectionException
     */
    public function findInsidePeriodAsSystem(string $area, string $periodType, Date $from, Date $to): ChronicleNodes
    {
        $dddService = DDDService::instance();
        $dddService->deactivateEntityRightsRestrictions();
        try {
            $repoClass = $this->getEntitySetRepoClassInstance();
            $baseModelAlias = $repoClass::getBaseModelAlias();
            $queryBuilder = $repoClass::createQueryBuilder()
                ->andWhere("$baseModelAlias.area = :area")->setParameter('area', $area)
                ->andWhere("$baseModelAlias.periodType = :periodType")->setParameter('periodType', $periodType)
                ->andWhere("$baseModelAlias.periodFrom >= :fromDate")->setParameter('fromDate', $from->format('Y-m-d'))
                ->andWhere("$baseModelAlias.periodTo <= :toDate")->setParameter('toDate', $to->format('Y-m-d'))
                ->addOrderBy("$baseModelAlias.periodFrom", 'ASC')
                ->setMaxResults(static::MAX_COVERED_NODES);
            return $repoClass->find($queryBuilder) ?? ChronicleNodes::newInstance();
        } finally {
            $dddService->restoreEntityRightsRestrictionsStateSnapshot();
        }
    }

    /**
     * @param string $area
     * @param string $periodType
     * @param Date $before
     * @return ChronicleNode|null The newest entry of one area and interval that ends before a day, read as the system
     *     (continuity of the writer)
     * @throws BadRequestException
     * @throws InternalErrorException
     * @throws InvalidArgumentException
     * @throws ReflectionException
     */
    public function findPreviousAsSystem(string $area, string $periodType, Date $before): ?ChronicleNode
    {
        $dddService = DDDService::instance();
        $dddService->deactivateEntityRightsRestrictions();
        try {
            $repoClass = $this->getEntitySetRepoClassInstance();
            $baseModelAlias = $repoClass::getBaseModelAlias();
            $queryBuilder = $repoClass::createQueryBuilder()
                ->andWhere("$baseModelAlias.area = :area")->setParameter('area', $area)
                ->andWhere("$baseModelAlias.periodType = :periodType")->setParameter('periodType', $periodType)
                ->andWhere("$baseModelAlias.periodTo < :beforeDate")->setParameter('beforeDate', $before->format('Y-m-d'))
                ->addOrderBy("$baseModelAlias.periodTo", 'DESC')
                ->setMaxResults(1);
            return $repoClass->find($queryBuilder)?->first();
        } finally {
            $dddService->restoreEntityRightsRestrictionsStateSnapshot();
        }
    }

    /**
     * Stores an entry as the system. Only {@see ChronicleWriterService} calls this; no account writes an entry with its
     * own rights.
     *
     * @param ChronicleNode $chronicleNode
     * @return ChronicleNode
     * @throws BadRequestException
     * @throws InternalErrorException
     * @throws InvalidArgumentException
     * @throws ORMException
     * @throws OptimisticLockException
     * @throws ReflectionException
     */
    public function storeNode(ChronicleNode $chronicleNode): ChronicleNode
    {
        $dddService = DDDService::instance();
        $dddService->deactivateEntityRightsRestrictions();
        try {
            /** @var ChronicleNode $storedChronicleNode */
            $storedChronicleNode = $this->update($chronicleNode);
            return $storedChronicleNode;
        } finally {
            $dddService->restoreEntityRightsRestrictionsStateSnapshot();
        }
    }

    /**
     * Deletes entries by id as the system (an evaluation's cleanup of its own entries).
     *
     * @param int[] $chronicleNodeIds
     * @return int How many were deleted
     * @throws BadRequestException
     * @throws InternalErrorException
     * @throws InvalidArgumentException
     * @throws NonUniqueResultException
     * @throws ORMException
     * @throws OptimisticLockException
     * @throws ReflectionException
     */
    public function deleteNodesAsSystem(array $chronicleNodeIds): int
    {
        $deletedCount = 0;
        $dddService = DDDService::instance();
        $dddService->deactivateEntityRightsRestrictions();
        $throwErrorsBefore = $this->disableThrowErrors();
        try {
            foreach ($chronicleNodeIds as $chronicleNodeId) {
                $chronicleNode = $this->find((int)$chronicleNodeId, false);
                if ($chronicleNode instanceof ChronicleNode) {
                    $chronicleNode->delete();
                    $deletedCount++;
                }
            }
        } finally {
            $this->restoreThrowErrors($throwErrorsBefore);
            $dddService->restoreEntityRightsRestrictionsStateSnapshot();
        }
        return $deletedCount;
    }

    /**
     * @param DoctrineQueryBuilder $queryBuilder
     * @param string $baseModelAlias
     * @param string[] $areas
     * @param string[] $periodTypes
     * @param Date|null $from
     * @param Date|null $to
     * @return void
     */
    protected function addCriteria(DoctrineQueryBuilder $queryBuilder, string $baseModelAlias, array $areas, array $periodTypes, ?Date $from, ?Date $to): void
    {
        if ($areas !== []) {
            $queryBuilder->andWhere("$baseModelAlias.area IN (:areas)")->setParameter('areas', array_values($areas));
        }
        if ($periodTypes !== []) {
            $queryBuilder->andWhere("$baseModelAlias.periodType IN (:periodTypes)")->setParameter('periodTypes', array_values($periodTypes));
        }
        if ($from !== null) {
            $queryBuilder->andWhere("$baseModelAlias.periodTo >= :fromDate")->setParameter('fromDate', $from->format('Y-m-d'));
        }
        if ($to !== null) {
            $queryBuilder->andWhere("$baseModelAlias.periodFrom <= :toDate")->setParameter('toDate', $to->format('Y-m-d'));
        }
    }
}
