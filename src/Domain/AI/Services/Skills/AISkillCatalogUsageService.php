<?php

declare(strict_types=1);

namespace DDD\Domain\AI\Services\Skills;

use DDD\Domain\AI\Entities\Conversations\AIConversationRunState;
use DDD\Domain\AI\Entities\Conversations\Agent\Tools\LoadSkillsTool;
use DDD\Domain\AI\Entities\Conversations\ControlPanel\AgentControlPanelRange;
use DDD\Domain\AI\Entities\Conversations\ControlPanel\AgentConversationPopulation;
use DDD\Domain\AI\Entities\Conversations\ControlPanel\AgentConversationPopulationScope;
use DDD\Domain\AI\Entities\Conversations\Purposes\AIConversationPurpose;
use DDD\Domain\AI\Entities\Skills\Catalog\AISkillCatalogPurposeRunCount;
use DDD\Domain\AI\Entities\Skills\Catalog\AISkillCatalogPurposeRunCounts;
use DDD\Domain\AI\Entities\Skills\Catalog\AISkillCatalogPurposeUsage;
use DDD\Domain\AI\Entities\Skills\Catalog\AISkillCatalogPurposeUsages;
use DDD\Domain\AI\Entities\Skills\Catalog\AISkillCatalogSkillLoadCounts;
use DDD\Domain\AI\Repo\DB\Conversations\DBAIConversationModel;
use DDD\Domain\AI\Repo\DB\Conversations\Messages\DBAIConversationMessageModel;
use DDD\Domain\AI\Services\Conversations\ControlPanel\AgentConversationPopulationService;
use DDD\Domain\AI\Services\Conversations\Purposes\AIConversationPurposesService;
use DDD\Domain\Base\Repo\DB\Dialect\Json\JsonPath;
use DDD\Domain\Base\Repo\DB\Doctrine\EntityManagerFactory;
use DDD\Infrastructure\Services\DDDService;
use DDD\Infrastructure\Services\Service;
use Throwable;

/**
 * How the skill catalog and the purpose registry were USED in a period, for an admin screen beside the catalog
 * itself ({@see AISkillCatalogDocService}): the runs of each registered purpose and how many were closed as done, and
 * how often each skill was asked for through the skill-loading tool. Both count the population of every admin figure
 * ({@see AgentConversationPopulation}: the environment of the process, evaluation runs left out); who may see the
 * figures is the caller's check.
 */
class AISkillCatalogUsageService extends Service
{
    /** @var int The most calls of the skill-loading tool one read counts (the newest of the period) */
    public const int MAX_COUNTED_SKILL_LOAD_CALLS = 20000;

    /**
     * Every registered purpose with its runs of the period, in the order of the registry.
     *
     * @param AgentControlPanelRange $agentControlPanelRange
     * @return AISkillCatalogPurposeUsages
     * @throws \Doctrine\DBAL\Exception
     */
    public function findPurposeUsages(AgentControlPanelRange $agentControlPanelRange): AISkillCatalogPurposeUsages
    {
        /** @var AIConversationPurposesService $aIConversationPurposesService */
        $aIConversationPurposesService = DDDService::instance()->getService(AIConversationPurposesService::class);
        $runCountsByPurposeName = $this->findRunCountsByPurposeName($agentControlPanelRange);
        $purposeUsages = new AISkillCatalogPurposeUsages();
        foreach (AIConversationPurpose::getAllPurposeNames() as $purposeName) {
            $aIConversationPurpose = null;
            try {
                $aIConversationPurpose = $aIConversationPurposesService->getPurposeByName($purposeName);
            } catch (Throwable $purposeError) {
                // a purpose whose definition does not load is listed as not defined
                DDDService::instance()->getLogger()->warning("AISkillCatalogUsageService: the purpose {$purposeName} does not load: " . $purposeError->getMessage());
            }
            $purposeRunCount = $runCountsByPurposeName->getByPurposeName($purposeName);
            $purposeUsage = AISkillCatalogPurposeUsage::forPurpose(
                $purposeName,
                $aIConversationPurpose,
                $aIConversationPurposesService->isScheduleRunPurposeName($purposeName),
                $purposeRunCount?->runCount ?? 0,
                $purposeRunCount?->finishedRunCount ?? 0
            );
            $purposeUsages->add($purposeUsage);
        }
        return $purposeUsages;
    }

    /**
     * How often each skill was asked for through the skill-loading tool in the period.
     *
     * @param AgentControlPanelRange $agentControlPanelRange
     * @return AISkillCatalogSkillLoadCounts
     * @throws \Doctrine\DBAL\Exception when the generated tool columns of the message table are missing
     */
    public function findSkillLoadCounts(AgentControlPanelRange $agentControlPanelRange): AISkillCatalogSkillLoadCounts
    {
        $populationScope = $this->findPopulationScopeOfPeriod($agentControlPanelRange);
        $argumentTexts = EntityManagerFactory::getInstance()->getConnection()->fetchFirstColumn(
            'SELECT ' . EntityManagerFactory::getDialect()->jsonText('`toolCall`', JsonPath::fromKeys('arguments'))
            . ' FROM `' . DBAIConversationMessageModel::getTableName() . '`'
            . ' WHERE `virtualToolName` = :toolName AND `virtualCreatedDate` >= :fromDay AND `virtualCreatedDate` <= :toDay'
            . ' AND ' . $populationScope->buildMembershipConditionSql('`aiConversationId`')
            . ' ORDER BY `id` DESC LIMIT ' . (static::MAX_COUNTED_SKILL_LOAD_CALLS + 1),
            [
                'toolName' => LoadSkillsTool::NAME,
                'fromDay' => $agentControlPanelRange->fromDay->format('Y-m-d'),
                'toDay' => $agentControlPanelRange->toDay->format('Y-m-d'),
            ] + $populationScope->getSqlParameters()
        );
        $isTruncated = count($argumentTexts) > static::MAX_COUNTED_SKILL_LOAD_CALLS;
        $skillLoadCounts = AISkillCatalogSkillLoadCounts::fromArgumentTexts(array_slice($argumentTexts, 0, static::MAX_COUNTED_SKILL_LOAD_CALLS));
        $skillLoadCounts->isTruncated = $isTruncated;
        return $skillLoadCounts;
    }

    /**
     * The root conversations started with a purpose in the period, and how many of them are closed as completed.
     *
     * @param AgentControlPanelRange $agentControlPanelRange
     * @return AISkillCatalogPurposeRunCounts one count per purpose that had a run
     * @throws \Doctrine\DBAL\Exception
     */
    protected function findRunCountsByPurposeName(AgentControlPanelRange $agentControlPanelRange): AISkillCatalogPurposeRunCounts
    {
        $tableName = DBAIConversationModel::getTableName();
        $populationScope = $this->findPopulationScopeOfPeriod($agentControlPanelRange);
        $countRows = EntityManagerFactory::getInstance()->getConnection()->fetchAllAssociative(
            'SELECT `purposeName`, COUNT(*) AS `runCount`,'
            . ' SUM(CASE WHEN `runState` = :completedRunState THEN 1 ELSE 0 END) AS `finishedRunCount`'
            . ' FROM `' . $tableName . '`'
            . ' WHERE `purposeName` IS NOT NULL AND `rootConversationId` IS NULL AND `created` >= :from AND `created` <= :to'
            . ' AND ' . $populationScope->buildMembershipConditionSql('`id`')
            . ' GROUP BY `purposeName`',
            [
                'completedRunState' => AIConversationRunState::COMPLETED,
                'from' => $agentControlPanelRange->from->format('Y-m-d H:i:s'),
                'to' => $agentControlPanelRange->to->format('Y-m-d H:i:s'),
            ] + $populationScope->getSqlParameters()
        );
        $runCountsByPurposeName = new AISkillCatalogPurposeRunCounts();
        foreach ($countRows as $countRow) {
            $purposeRunCount = new AISkillCatalogPurposeRunCount();
            $purposeRunCount->purposeName = (string)$countRow['purposeName'];
            $purposeRunCount->runCount = (int)$countRow['runCount'];
            $purposeRunCount->finishedRunCount = (int)$countRow['finishedRunCount'];
            $runCountsByPurposeName->add($purposeRunCount);
        }
        return $runCountsByPurposeName;
    }

    /**
     * The conversations a read of a period counts: the environment of the process without evaluation runs, active in
     * the period.
     *
     * @param AgentControlPanelRange $agentControlPanelRange
     * @return AgentConversationPopulationScope
     * @throws \Doctrine\DBAL\Exception
     */
    protected function findPopulationScopeOfPeriod(AgentControlPanelRange $agentControlPanelRange): AgentConversationPopulationScope
    {
        /** @var AgentConversationPopulationService $agentConversationPopulationService */
        $agentConversationPopulationService = DDDService::instance()->getService(AgentConversationPopulationService::class);
        return $agentConversationPopulationService->resolveScopeOfCurrentEnvironment($agentControlPanelRange->from, $agentControlPanelRange->to);
    }
}
