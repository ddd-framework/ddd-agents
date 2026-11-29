<?php

declare(strict_types=1);

namespace DDD\Domain\AI\Services\Conversations\ControlPanel;

use DDD\Domain\AI\Entities\Conversations\ControlPanel\AgentConversationPopulation;
use DDD\Infrastructure\Services\DDDService;
use DDD\Domain\AI\Entities\AgentSpaces\AgentSpace;
use DDD\Domain\AI\Entities\AgentSpaces\AgentSpaces;
use DDD\Domain\AI\Entities\Conversations\ControlPanel\AgentControlPanelRange;
use DDD\Domain\AI\Entities\Conversations\ControlPanel\AgentControlPanelSpace;
use DDD\Domain\AI\Entities\Conversations\ControlPanel\AgentControlPanelSpaces;
use DDD\Domain\AI\Repo\DB\Conversations\DBAIConversationModel;
use DDD\Domain\Base\Repo\DB\Doctrine\EntityManagerFactory;
use DDD\Infrastructure\Base\DateTime\DateTime;
use DDD\Infrastructure\Exceptions\BadRequestException;
use DDD\Infrastructure\Exceptions\InternalErrorException;
use DDD\Infrastructure\Services\Service;
use Psr\Cache\InvalidArgumentException;
use ReflectionException;

/**
 * The control panel's list of agent spaces: the spaces conversations were started for in a period, the busiest
 * first. It counts the population of every admin figure ({@see AgentConversationPopulation}: the environment of the
 * process, evaluation runs left out). The rows carry the generic facts of a space; how a space is named is the
 * application's answer, which the caller adds.
 */
class AgentControlPanelSpacesService extends Service
{
    /** @var int The most spaces one read lists */
    public const int MAX_LISTED_SPACES = 200;

    /**
     * The spaces with root conversations started in the range, the busiest first; the conversations at account level
     * (no space) are one row with an empty space id, marked {@see AgentControlPanelSpace::$isAccountLevel}.
     *
     * @param AgentControlPanelRange $agentControlPanelRange
     * @param int $limit at most {@see self::MAX_LISTED_SPACES}
     * @param AgentConversationPopulation|null $agentConversationPopulation whose conversations count; null = the
     *                                                                      environment of the process without
     *                                                                      evaluation runs
     * @return AgentControlPanelSpaces
     * @throws \Doctrine\DBAL\Exception
     */
    public function findSpacesWithConversationCounts(
        AgentControlPanelRange $agentControlPanelRange,
        int $limit = 100,
        ?AgentConversationPopulation $agentConversationPopulation = null
    ): AgentControlPanelSpaces {
        $tableName = DBAIConversationModel::getTableName();
        /** @var AgentConversationPopulationService $agentConversationPopulationService */
        $agentConversationPopulationService = DDDService::instance()->getService(AgentConversationPopulationService::class);
        $populationScope = $agentConversationPopulationService->resolveScope(
            $agentConversationPopulation ?? AgentConversationPopulation::ofCurrentEnvironment(),
            $agentControlPanelRange->from,
            $agentControlPanelRange->to
        );
        $countRows = EntityManagerFactory::getInstance()->getConnection()->fetchAllAssociative(
            'SELECT `agentSpaceId`, COUNT(*) AS `conversationCount`, MAX(`created`) AS `newestConversationAt` FROM `' . $tableName . '`'
            . ' WHERE `rootConversationId` IS NULL AND `created` >= :from AND `created` <= :to'
            . ' AND ' . $populationScope->buildMembershipConditionSql('`id`')
            . ' GROUP BY `agentSpaceId` ORDER BY 2 DESC LIMIT ' . max(1, min(static::MAX_LISTED_SPACES, $limit)),
            [
                'from' => $agentControlPanelRange->from->format('Y-m-d H:i:s'),
                'to' => $agentControlPanelRange->to->format('Y-m-d H:i:s'),
            ] + $populationScope->getSqlParameters()
        );
        $agentControlPanelSpaces = new AgentControlPanelSpaces();
        foreach ($countRows as $countRow) {
            $agentControlPanelSpace = new AgentControlPanelSpace();
            $agentControlPanelSpace->agentSpaceId = $countRow['agentSpaceId'] === null ? null : (int)$countRow['agentSpaceId'];
            $agentControlPanelSpace->isAccountLevel = $agentControlPanelSpace->agentSpaceId === null;
            $agentControlPanelSpace->label = $agentControlPanelSpace->agentSpaceId === null ? '' : (string)$agentControlPanelSpace->agentSpaceId;
            $agentControlPanelSpace->conversationCount = (int)$countRow['conversationCount'];
            $newestConversationAt = $countRow['newestConversationAt'] ?? null;
            $agentControlPanelSpace->newestConversationAt = $newestConversationAt === null ? null : new DateTime(substr((string)$newestConversationAt, 0, 19));
            $agentControlPanelSpaces->add($agentControlPanelSpace);
        }
        return $agentControlPanelSpaces;
    }

    /**
     * The spaces of the given rows, read under the caller's rights in one read.
     *
     * @param AgentControlPanelSpaces $agentControlPanelSpaces
     * @return AgentSpaces the spaces, found by id with {@see self::findAgentSpaceOfId()}; a space the caller may not
     *                     read is missing
     * @throws BadRequestException
     * @throws InternalErrorException
     * @throws InvalidArgumentException
     * @throws ReflectionException
     */
    public function findAgentSpacesOfRows(AgentControlPanelSpaces $agentControlPanelSpaces): AgentSpaces
    {
        $agentSpaceIds = $agentControlPanelSpaces->getAgentSpaceIds();
        if ($agentSpaceIds === []) {
            return AgentSpaces::newInstance();
        }
        $repoClass = AgentSpaces::getRepoClassInstance();
        $queryBuilder = $repoClass::createQueryBuilder();
        $baseModelAlias = $repoClass::getBaseModelAlias();
        // an explicit maximum: without one the set's default page size cuts the read
        $queryBuilder->andWhere("{$baseModelAlias}.id IN (:agentSpaceIds)")
            ->setParameter('agentSpaceIds', $agentSpaceIds)
            ->setMaxResults(count($agentSpaceIds));
        $agentSpaces = $repoClass->find($queryBuilder, false);
        return $agentSpaces instanceof AgentSpaces ? $agentSpaces : AgentSpaces::newInstance();
    }

    /**
     * The space of the given id among the read spaces. Matched by id, not by unique key: an application subclasses
     * AgentSpace, and a key built through the package class never finds an element of the application's class.
     *
     * @param AgentSpaces $agentSpaces
     * @param int $agentSpaceId
     * @return AgentSpace|null null when the caller may not read the space
     */
    public function findAgentSpaceOfId(AgentSpaces $agentSpaces, int $agentSpaceId): ?AgentSpace
    {
        foreach ($agentSpaces->getElements() as $agentSpace) {
            if (($agentSpace->id ?? null) === $agentSpaceId) {
                return $agentSpace;
            }
        }
        return null;
    }
}
