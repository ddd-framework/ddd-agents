<?php

declare(strict_types=1);

namespace DDD\Domain\AI\Services\Eval;

use DateTimeZone;
use DDD\Domain\AI\Entities\Evals\AgentEvalRunCosts;
use DDD\Domain\AI\Entities\Evals\AgentEvalSuiteSchedule;
use DDD\Domain\AI\Entities\Evals\AgentEvalSuiteTask;
use DDD\Domain\AI\Entities\Evals\AgentEvalSuiteTasks;
use DDD\Domain\AI\Entities\Evals\Runs\AgentEvalRunCapPreset;
use DDD\Domain\AI\Entities\Evals\Runs\AgentEvalRunEstimate;
use DDD\Domain\AI\Entities\Evals\Runs\AgentEvalRunEstimateLine;
use DDD\Domain\AI\Exceptions\Evals\AgentEvalRunRefusalTexts;
use DDD\Domain\AI\Entities\Evals\Runs\AgentEvalRunSelectedCaseRun;
use DDD\Domain\AI\Entities\Evals\Runs\AgentEvalRunSelection;
use DDD\Domain\AI\Entities\Evals\SuiteRuns\AgentEvalSuiteRun;
use DDD\Domain\AI\Exceptions\Evals\AgentEvalRunStartRefusedException;
use DDD\Domain\AI\Repo\DB\Evals\SuiteRuns\AgentEvalSuiteCases\DBAgentEvalSuiteCaseModel;
use DDD\Domain\AI\Repo\DB\Evals\SuiteRuns\DBAgentEvalSuiteRunModel;
use DDD\Domain\Base\Repo\DB\Doctrine\EntityManagerFactory;
use DDD\Infrastructure\Base\DateTime\DateTime;
use DDD\Infrastructure\Cache\Cache;
use DDD\Infrastructure\Libs\Config;
use DDD\Infrastructure\Services\DDDService;
use DDD\Infrastructure\Services\Service;
use Doctrine\DBAL\ArrayParameterType;
use Throwable;

/**
 * What a run of a selection will cost and take, before it starts ({@see AgentEvalRunEstimate}).
 *
 * The plan: the selection's tasks ({@see AgentEvalSuitePlanService::planTasksOfSelection()}), kept
 * {@see PLAN_CACHE_SECONDS} per signature (in the process and in the shared cache). Write tasks a production stage
 * refuses are counted as skipped and cost nothing.
 *
 * The lines, per part:
 * - AGENT, one line per model: per case run its unit — MEASURED (the mean `costUsd` of the newest
 *   {@see CASE_HISTORY_DEPTH} stored cases of the same case, model and flavor among the newest
 *   {@see HISTORY_RUN_COUNT} runs), ASSUMED (no such case: the mean of the model's stored cases in the flavor), DEFAULT
 *   (neither: `AI.evalSuite.unmeasuredCaseCostInUSD`);
 * - JUDGE and SIMULATED_OWNER per judged case run, DECISION_MODEL, ADVISOR (only when it cost anything) and OTHER per
 *   case run: the mean per case of the newest stored runs' costs by part
 *   ({@see AgentEvalRunCostsService::findSummedCostsOfNewestStoredRuns()}); without such a run the judge takes the
 *   package's fallback ({@see AgentEvalRunCostsService::FALLBACK_JUDGE_COST_PER_CASE_IN_USD}) and the rest nothing.
 *
 * History unreadable (a failing read): every agent unit is the default, the judge the fallback, and the cap must cover
 * that ({@see AgentEvalRunEstimate::$isHistoryReadable} false). The range: the smallest and the largest total of the
 * finished, completed former runs of the same signature (needs the job columns). The wall time: the schedule's plan of
 * the started tasks for `AI.evalSuite.adminStartMaxProcesses`. The cap presets: the amount to cover plus each share of
 * `AI.evalSuite.capPresetPercents`, none above the highest cap allowed ({@see getAdminStartMaxCapInUSD()}; one preset
 * at that cap instead). Blockers: the job columns missing, the usage log off, an unknown suite or model, nothing to run,
 * an amount to cover above the highest cap allowed (`estimate_above_maximum_cap`).
 *
 * Override points: {@see findCaseCostHistory()}, {@see findModelFlavorMeanCosts()}, {@see findSummedRunCosts()},
 * {@see applyRangeOfFormerRuns()} (the history reads), {@see planTasksOfSelection()} (the plan).
 */
class AgentEvalRunEstimateService extends Service
{
    /** @var int The newest stored runs whose cases price the agent */
    public const int HISTORY_RUN_COUNT = 200;

    /** @var int The newest stored cases of one case, model and flavor whose mean is its measured unit */
    public const int CASE_HISTORY_DEPTH = 20;

    /** @var int Seconds a selection's plan is kept */
    public const int PLAN_CACHE_SECONDS = 60;

    /** @var string The prefix of the shared cache key of a plan */
    public const string PLAN_CACHE_KEY_PREFIX = 'ddd-agents.evalRunPlan.';

    /** @var string The setting of the processes an admin-started run runs at the same time */
    public const string ADMIN_START_MAX_PROCESSES_SETTING = 'AI.evalSuite.adminStartMaxProcesses';

    /** @var int The processes of an admin-started run when the setting names none */
    public const int DEFAULT_ADMIN_START_MAX_PROCESSES = 8;

    /** @var string The settings of the eval suite */
    public const string EVAL_SUITE_SETTINGS_PATH = 'AI.evalSuite';

    /** @var string The setting of the highest cap an admin start accepts, in USD ({@see getAdminStartMaxCapInUSD()}) */
    public const string ADMIN_START_MAX_CAP_SETTING = 'AI.evalSuite.adminStartMaxCapInUSD';

    /** @var float Below this difference two amounts in USD count as equal (half a cent) */
    public const float CAP_EPSILON_IN_USD = 0.005;

    /** @var string The setting of the cap presets in percent above the estimate */
    public const string CAP_PRESET_PERCENTS_SETTING = 'AI.evalSuite.capPresetPercents';

    /** @var int[] The cap presets when the setting names none */
    public const array DEFAULT_CAP_PRESET_PERCENTS = [10, 25, 50];

    /** @var float Seconds between two process starts of an admin-started run (the suite's default stagger) */
    public const float START_STAGGER_SECONDS = 0.5;

    /** @var string The model key of the default model in the history maps */
    public const string DEFAULT_MODEL_KEY = '';

    /**
     * @var array<string, array{0: int, 1: AgentEvalSuiteTasks}> The plans of this process by signature: the moment they
     *      were made and the tasks; never serialised, never returned
     */
    protected array $plansBySignature = [];

    /**
     * The estimate of a run of the selection on this stage now.
     *
     * @param AgentEvalRunSelection $agentEvalRunSelection
     * @return AgentEvalRunEstimate
     */
    public function estimateSelection(AgentEvalRunSelection $agentEvalRunSelection): AgentEvalRunEstimate
    {
        $agentEvalRunEstimate = AgentEvalRunEstimate::newInstance();
        $agentEvalRunEstimate->selectionSignature = $agentEvalRunSelection->buildSignature();
        $agentEvalRunEstimate->maxProcesses = $this->getAdminStartMaxProcesses();
        $agentEvalRunEstimate->stage = Config::getStage();
        $agentEvalRunEstimate->estimatedAt = $this->buildUtcNow();
        $agentEvalRunEstimate->defaultCaseRunCostInUSD = $this->getDefaultCaseRunCostInUSD();
        $this->addSchemaAndUsageLogBlockers($agentEvalRunEstimate);
        try {
            $plannedTasks = $this->planTasksOfSelection($agentEvalRunSelection);
        } catch (AgentEvalRunStartRefusedException $planRefusal) {
            $agentEvalRunEstimate->blockers->addBlocker($planRefusal->refusalCode, $planRefusal->getMessage());
            return $agentEvalRunEstimate;
        }
        $agentEvalSuitePlanService = $this->getPlanService();
        $writeCasesRefusalReason = $agentEvalSuitePlanService->findStageReasonToRefuseWriteCases();
        $skippedTasks = $agentEvalSuitePlanService->buildTasksRefusedOnThisStage($plannedTasks, $writeCasesRefusalReason);
        $startedTasks = $this->buildTasksWithout($plannedTasks, $skippedTasks);
        $agentEvalRunEstimate->plannedCaseRuns = $plannedTasks->count();
        $agentEvalRunEstimate->skippedCaseRuns = $skippedTasks->count();
        $agentEvalRunEstimate->writeCasesRefusalReason = $writeCasesRefusalReason;
        foreach ($plannedTasks->getElements() as $agentEvalSuiteTask) {
            $agentEvalRunEstimate->writingCaseRuns += $agentEvalSuiteTask->writesLiveState() ? 1 : 0;
        }
        if ($startedTasks->count() === 0) {
            $agentEvalRunEstimate->blockers->addBlocker(AgentEvalRunStartRefusedException::CODE_NOTHING_TO_RUN, AgentEvalRunRefusalTexts::NOTHING_TO_RUN_MESSAGE);
        }
        $this->addCostLines($agentEvalRunEstimate, $startedTasks);
        $agentEvalRunEstimate->costInUSD = $agentEvalRunEstimate->lines->sumCostInUSD();
        $this->applyRangeOfFormerRunsUnlessUnreadable($agentEvalRunEstimate);
        $agentEvalRunEstimate->estimatedSeconds = $startedTasks->count() > 0
            ? AgentEvalSuiteSchedule::forProcesses($agentEvalRunEstimate->maxProcesses, static::START_STAGGER_SECONDS)->summarizePlan($startedTasks)->estimatedWallSeconds
            : 0;
        $agentEvalRunEstimate->maxCapInUSD = $this->getAdminStartMaxCapInUSD();
        $this->addCapPresetsAndMaximumCapBlocker($agentEvalRunEstimate);
        return $agentEvalRunEstimate;
    }

    /**
     * The cap presets of the estimate: the amount to cover plus each share of `AI.evalSuite.capPresetPercents`, none
     * above the highest cap allowed ({@see AgentEvalRunEstimate::$maxCapInUSD}); when a share was left out for it and
     * the highest cap still covers the amount, one preset at exactly that cap. When the amount to cover is above the
     * highest cap, no preset and the blocker `estimate_above_maximum_cap` (no cap can start the selection).
     */
    protected function addCapPresetsAndMaximumCapBlocker(AgentEvalRunEstimate $agentEvalRunEstimate): void
    {
        $costToCoverInUSD = $agentEvalRunEstimate->getCostToCoverInUSD();
        $maxCapInUSD = $agentEvalRunEstimate->maxCapInUSD;
        if ($maxCapInUSD !== null && $costToCoverInUSD > $maxCapInUSD + static::CAP_EPSILON_IN_USD) {
            $agentEvalRunEstimate->blockers->addBlocker(
                AgentEvalRunStartRefusedException::CODE_ESTIMATE_ABOVE_MAXIMUM_CAP,
                AgentEvalRunRefusalTexts::ESTIMATE_ABOVE_MAXIMUM_CAP_MESSAGE
            );
            return;
        }
        $presetLeftOutForMaximum = false;
        foreach ($this->getCapPresetPercents() as $capPresetPercent) {
            $agentEvalRunCapPreset = AgentEvalRunCapPreset::abovePercent($costToCoverInUSD, $capPresetPercent);
            if ($maxCapInUSD !== null && $agentEvalRunCapPreset->capInUSD > $maxCapInUSD + static::CAP_EPSILON_IN_USD) {
                $presetLeftOutForMaximum = true;
                continue;
            }
            $agentEvalRunEstimate->capPresets->add($agentEvalRunCapPreset);
        }
        if ($presetLeftOutForMaximum && $maxCapInUSD > 0.0) {
            $maximumCapPreset = AgentEvalRunCapPreset::atCap($costToCoverInUSD, $maxCapInUSD);
            if ($agentEvalRunEstimate->capPresets->getByUniqueKey($maximumCapPreset->uniqueKey()) === null) {
                $agentEvalRunEstimate->capPresets->add($maximumCapPreset);
            }
        }
    }

    /**
     * The highest cap an admin start accepts, in USD; null = no maximum. `AI.evalSuite.adminStartMaxCapInUSD` when the
     * application's config names it (null, 0 or a negative value: no maximum); else the run cost limit
     * `AI.evalSuite.maxCostInUSD` when the application's config names it (the limit a console run has without
     * `--max-cost`); else none (the package's own default limit of a console run does not bound an admin start). A value
     * that is no number counts as no maximum. Override point.
     */
    public function getAdminStartMaxCapInUSD(): ?float
    {
        $applicationEvalSuiteSettings = Config::getApplicationValue(static::EVAL_SUITE_SETTINGS_PATH);
        $applicationEvalSuiteSettings = is_array($applicationEvalSuiteSettings) ? $applicationEvalSuiteSettings : [];
        foreach ([static::ADMIN_START_MAX_CAP_SETTING, AgentEvalRunCostsService::MAX_COST_SETTING] as $settingPath) {
            $settingKey = substr($settingPath, strlen(static::EVAL_SUITE_SETTINGS_PATH) + 1);
            if (!array_key_exists($settingKey, $applicationEvalSuiteSettings)) {
                continue;
            }
            $maxCapInUSD = $applicationEvalSuiteSettings[$settingKey];
            return is_numeric($maxCapInUSD) && (float)$maxCapInUSD > 0.0 ? round((float)$maxCapInUSD, 2) : null;
        }
        return null;
    }

    /**
     * The tasks of the selection, kept {@see PLAN_CACHE_SECONDS} per signature in this process and in the shared cache
     * (a failing cache is skipped). Override point.
     *
     * @throws AgentEvalRunStartRefusedException `unknown_suite`, `unknown_model`
     */
    public function planTasksOfSelection(AgentEvalRunSelection $agentEvalRunSelection): AgentEvalSuiteTasks
    {
        $selectionSignature = $agentEvalRunSelection->buildSignature();
        $keptPlan = $this->plansBySignature[$selectionSignature] ?? null;
        if ($keptPlan !== null && time() - $keptPlan[0] < static::PLAN_CACHE_SECONDS) {
            return $keptPlan[1]->buildCopy();
        }
        $cacheKey = static::PLAN_CACHE_KEY_PREFIX . $selectionSignature;
        $plannedTasks = null;
        try {
            $cachedPlan = Cache::instance()->get($cacheKey);
            $plannedTasks = $cachedPlan instanceof AgentEvalSuiteTasks ? $cachedPlan : null;
        } catch (Throwable) {
            // no shared cache: plan
        }
        if ($plannedTasks === null) {
            $plannedTasks = $this->getPlanService()->planTasksOfSelection($agentEvalRunSelection);
            try {
                Cache::instance()->set($cacheKey, $plannedTasks, static::PLAN_CACHE_SECONDS);
            } catch (Throwable) {
                // the next request plans again
            }
        }
        $this->plansBySignature[$selectionSignature] = [time(), $plannedTasks];
        return $plannedTasks->buildCopy();
    }

    /** Forgets the plans of this process (a test, a changed fixture folder). */
    public function forgetPlans(): void
    {
        $this->plansBySignature = [];
    }

    /** The blockers that need no plan: the job columns missing, the usage log off. */
    protected function addSchemaAndUsageLogBlockers(AgentEvalRunEstimate $agentEvalRunEstimate): void
    {
        if (!$this->areJobColumnsAvailable()) {
            $agentEvalRunEstimate->blockers->addBlocker(AgentEvalRunStartRefusedException::CODE_SCHEMA_MISSING, AgentEvalRunRefusalTexts::SCHEMA_MISSING_MESSAGE);
        }
        if (!$this->isUsageLogEnabled()) {
            $agentEvalRunEstimate->blockers->addBlocker(AgentEvalRunStartRefusedException::CODE_USAGE_LOG_OFF, AgentEvalRunRefusalTexts::USAGE_LOG_OFF_MESSAGE);
        }
    }

    /** The cost lines of the started tasks (see the class). */
    protected function addCostLines(AgentEvalRunEstimate $agentEvalRunEstimate, AgentEvalSuiteTasks $startedTasks): void
    {
        $defaultUnitInUSD = $agentEvalRunEstimate->defaultCaseRunCostInUSD;
        $caseIds = [];
        foreach ($startedTasks->getElements() as $agentEvalSuiteTask) {
            $caseIds[$agentEvalSuiteTask->caseId] = true;
        }
        try {
            $caseCostHistory = $caseIds !== [] ? $this->findCaseCostHistory(array_map('strval', array_keys($caseIds))) : [];
            $modelFlavorMeanCosts = $caseIds !== [] ? $this->findModelFlavorMeanCosts() : [];
            $summedRunCosts = $this->findSummedRunCosts();
        } catch (Throwable) {
            $agentEvalRunEstimate->isHistoryReadable = false;
            $caseCostHistory = [];
            $modelFlavorMeanCosts = [];
            $summedRunCosts = null;
        }
        $judgedCaseRuns = 0;
        foreach ($startedTasks->getElements() as $agentEvalSuiteTask) {
            $modelKey = $this->buildModelKey($agentEvalSuiteTask->modelName);
            $agentLine = $agentEvalRunEstimate->lines->findOrAddLine(AgentEvalRunEstimateLine::PART_AGENT, $modelKey !== static::DEFAULT_MODEL_KEY ? $modelKey : null);
            $caseRunKey = $this->buildHistoryKey($agentEvalSuiteTask->caseId, $modelKey, $agentEvalSuiteTask->flavor);
            $modelFlavorKey = $this->buildHistoryKey('', $modelKey, $agentEvalSuiteTask->flavor);
            if (isset($caseCostHistory[$caseRunKey])) {
                $agentLine->addCaseRun($caseCostHistory[$caseRunKey], AgentEvalRunEstimateLine::UNIT_SOURCE_MEASURED);
            } elseif (isset($modelFlavorMeanCosts[$modelFlavorKey])) {
                $agentLine->addCaseRun($modelFlavorMeanCosts[$modelFlavorKey], AgentEvalRunEstimateLine::UNIT_SOURCE_ASSUMED);
            } else {
                $agentLine->addCaseRun($defaultUnitInUSD, AgentEvalRunEstimateLine::UNIT_SOURCE_DEFAULT);
            }
            $judgedCaseRuns += $agentEvalSuiteTask->flavor === AgentEvalSuiteTask::FLAVOR_JUDGE ? 1 : 0;
        }
        $this->addHarnessLines($agentEvalRunEstimate, $summedRunCosts, $startedTasks->count(), $judgedCaseRuns);
        $agentEvalRunEstimate->lines->removeEmptyLines();
    }

    /** The lines of the judge, the simulated owner, the decision model, the advisor and the rest (see the class). */
    protected function addHarnessLines(AgentEvalRunEstimate $agentEvalRunEstimate, ?AgentEvalRunCosts $summedRunCosts, int $caseRuns, int $judgedCaseRuns): void
    {
        $lines = $agentEvalRunEstimate->lines;
        if ($judgedCaseRuns > 0) {
            if ($summedRunCosts !== null && $summedRunCosts->judgedCases > 0) {
                $lines->findOrAddLine(AgentEvalRunEstimateLine::PART_JUDGE)
                    ->addCaseRuns($judgedCaseRuns, $summedRunCosts->judgeCostUsd / $summedRunCosts->judgedCases, AgentEvalRunEstimateLine::UNIT_SOURCE_MEASURED);
                $lines->findOrAddLine(AgentEvalRunEstimateLine::PART_SIMULATED_OWNER)
                    ->addCaseRuns($judgedCaseRuns, $summedRunCosts->simulatedOwnerCostUsd / $summedRunCosts->judgedCases, AgentEvalRunEstimateLine::UNIT_SOURCE_MEASURED);
            } else {
                $lines->findOrAddLine(AgentEvalRunEstimateLine::PART_JUDGE)
                    ->addCaseRuns($judgedCaseRuns, AgentEvalRunCostsService::FALLBACK_JUDGE_COST_PER_CASE_IN_USD, AgentEvalRunEstimateLine::UNIT_SOURCE_DEFAULT);
            }
        }
        if ($caseRuns === 0 || $summedRunCosts === null || $summedRunCosts->measuredCases <= 0) {
            return;
        }
        $measuredCases = $summedRunCosts->measuredCases;
        foreach ([
            AgentEvalRunEstimateLine::PART_DECISION_MODEL => $summedRunCosts->decisionModelCostUsd,
            AgentEvalRunEstimateLine::PART_ADVISOR => $summedRunCosts->advisorCostUsd,
            AgentEvalRunEstimateLine::PART_OTHER => $summedRunCosts->otherCostUsd,
        ] as $part => $partCostInUSD) {
            if ($partCostInUSD <= 0.0) {
                continue;
            }
            $lines->findOrAddLine($part)->addCaseRuns($caseRuns, $partCostInUSD / $measuredCases, AgentEvalRunEstimateLine::UNIT_SOURCE_MEASURED);
        }
    }

    /** Sets the range unless the history could not be read; a failing read leaves it empty. */
    protected function applyRangeOfFormerRunsUnlessUnreadable(AgentEvalRunEstimate $agentEvalRunEstimate): void
    {
        if (!$agentEvalRunEstimate->isHistoryReadable || !$this->areJobColumnsAvailable()) {
            return;
        }
        try {
            $this->applyRangeOfFormerRuns($agentEvalRunEstimate);
        } catch (Throwable) {
            $agentEvalRunEstimate->rangeMinInUSD = null;
            $agentEvalRunEstimate->rangeMaxInUSD = null;
            $agentEvalRunEstimate->rangeRunCount = 0;
        }
    }

    /**
     * Override point: the measured unit per case run of the history — the mean `costUsd` of the newest
     * {@see CASE_HISTORY_DEPTH} stored cases of each case, model and flavor among the newest {@see HISTORY_RUN_COUNT}
     * runs. A failing read throws (the estimate then prices everything at the default).
     *
     * @param string[] $caseIds
     * @return array<string, float> history key ({@see buildHistoryKey()}) => mean cost in USD
     */
    protected function findCaseCostHistory(array $caseIds): array
    {
        $historyRunIds = $this->findNewestRunIds();
        if ($historyRunIds === []) {
            return [];
        }
        $connection = EntityManagerFactory::getInstance()->getConnection();
        $caseRows = $connection->fetchAllAssociative(
            'SELECT `c`.`caseId`, `c`.`modelName`, `c`.`flavor`, `c`.`costUsd` FROM `' . DBAgentEvalSuiteCaseModel::getTableName() . '` `c`'
            . ' WHERE `c`.`agentEvalSuiteRunId` IN (:runIds) AND `c`.`caseId` IN (:caseIds) AND `c`.`costUsd` IS NOT NULL'
            . ' ORDER BY `c`.`id` DESC',
            ['runIds' => $historyRunIds, 'caseIds' => $caseIds],
            ['runIds' => ArrayParameterType::INTEGER, 'caseIds' => ArrayParameterType::STRING]
        );
        $costsByHistoryKey = [];
        foreach ($caseRows as $caseRow) {
            $historyKey = $this->buildHistoryKey((string)$caseRow['caseId'], $this->buildModelKey($caseRow['modelName'] ?? null), (string)($caseRow['flavor'] ?? ''));
            if (count($costsByHistoryKey[$historyKey] ?? []) < static::CASE_HISTORY_DEPTH) {
                $costsByHistoryKey[$historyKey][] = (float)$caseRow['costUsd'];
            }
        }
        $meanCostByHistoryKey = [];
        foreach ($costsByHistoryKey as $historyKey => $costs) {
            $meanCostByHistoryKey[$historyKey] = array_sum($costs) / count($costs);
        }
        return $meanCostByHistoryKey;
    }

    /**
     * Override point: the assumed unit — the mean `costUsd` of the stored cases of each model and flavor among the
     * newest {@see HISTORY_RUN_COUNT} runs. A failing read throws.
     *
     * @return array<string, float> history key with an empty case id => mean cost in USD
     */
    protected function findModelFlavorMeanCosts(): array
    {
        $historyRunIds = $this->findNewestRunIds();
        if ($historyRunIds === []) {
            return [];
        }
        $meanRows = EntityManagerFactory::getInstance()->getConnection()->fetchAllAssociative(
            'SELECT `c`.`modelName`, `c`.`flavor`, AVG(`c`.`costUsd`) AS `meanCostUsd` FROM `' . DBAgentEvalSuiteCaseModel::getTableName() . '` `c`'
            . ' WHERE `c`.`agentEvalSuiteRunId` IN (:runIds) AND `c`.`costUsd` IS NOT NULL'
            . ' GROUP BY `c`.`modelName`, `c`.`flavor`',
            ['runIds' => $historyRunIds],
            ['runIds' => ArrayParameterType::INTEGER]
        );
        $meanCostByHistoryKey = [];
        foreach ($meanRows as $meanRow) {
            $historyKey = $this->buildHistoryKey('', $this->buildModelKey($meanRow['modelName'] ?? null), (string)($meanRow['flavor'] ?? ''));
            // a NULL and a 'default' model name are one key: the mean of the first row read stays
            $meanCostByHistoryKey[$historyKey] ??= (float)$meanRow['meanCostUsd'];
        }
        return $meanCostByHistoryKey;
    }

    /**
     * The ids of the newest {@see HISTORY_RUN_COUNT} stored runs, newest first.
     *
     * @return int[]
     */
    protected function findNewestRunIds(): array
    {
        $runIds = EntityManagerFactory::getInstance()->getConnection()->fetchFirstColumn(
            'SELECT `r`.`id` FROM `' . DBAgentEvalSuiteRunModel::getTableName() . '` `r` ORDER BY `r`.`id` DESC LIMIT ' . static::HISTORY_RUN_COUNT
        );
        return array_map('intval', $runIds);
    }

    /** Override point: the costs by part of the newest stored runs, summed; null without such runs. */
    protected function findSummedRunCosts(): ?AgentEvalRunCosts
    {
        return $this->getRunCostsService()->findSummedCostsOfNewestStoredRuns();
    }

    /**
     * Override point: the range of the finished, completed former runs of the estimate's signature (their smallest and
     * largest `totalCostInUSD`); none without such a run. A failing read throws.
     */
    protected function applyRangeOfFormerRuns(AgentEvalRunEstimate $agentEvalRunEstimate): void
    {
        $rangeRow = EntityManagerFactory::getInstance()->getConnection()->fetchAssociative(
            'SELECT MIN(`r`.`totalCostInUSD`) AS `minCost`, MAX(`r`.`totalCostInUSD`) AS `maxCost`, COUNT(*) AS `runCount`'
            . ' FROM `' . DBAgentEvalSuiteRunModel::getTableName() . '` `r`'
            . ' WHERE `r`.`selectionSignature` = :selectionSignature AND `r`.`totalCostInUSD` IS NOT NULL'
            . ' AND `r`.`status` = :finishedStatus AND (`r`.`endReason` IS NULL OR `r`.`endReason` = :completedEndReason)',
            [
                'selectionSignature' => $agentEvalRunEstimate->selectionSignature,
                'finishedStatus' => AgentEvalSuiteRun::STATUS_FINISHED,
                'completedEndReason' => AgentEvalSuiteRun::END_REASON_COMPLETED,
            ]
        );
        $runCount = (int)($rangeRow['runCount'] ?? 0);
        if ($runCount === 0 || !is_array($rangeRow)) {
            return;
        }
        $agentEvalRunEstimate->rangeRunCount = $runCount;
        $agentEvalRunEstimate->rangeMinInUSD = round((float)$rangeRow['minCost'], 6);
        $agentEvalRunEstimate->rangeMaxInUSD = round((float)$rangeRow['maxCost'], 6);
    }

    /** The model key of the history maps: '' for the default model (null, empty, `default`). */
    protected function buildModelKey(?string $modelName): string
    {
        return AgentEvalRunSelectedCaseRun::normalizeModelName($modelName) ?? static::DEFAULT_MODEL_KEY;
    }

    /** `<case>|<model key>|<flavor>`: the key of the history maps. */
    protected function buildHistoryKey(string $caseId, string $modelKey, string $flavor): string
    {
        return $caseId . '|' . $modelKey . '|' . $flavor;
    }

    /** The tasks of `$agentEvalSuiteTasks` that are not in `$removedTasks` (by task id). */
    protected function buildTasksWithout(AgentEvalSuiteTasks $agentEvalSuiteTasks, AgentEvalSuiteTasks $removedTasks): AgentEvalSuiteTasks
    {
        $remainingTasks = AgentEvalSuiteTasks::newInstance();
        foreach ($agentEvalSuiteTasks->getElements() as $agentEvalSuiteTask) {
            if (!$removedTasks->hasTaskId($agentEvalSuiteTask->taskId)) {
                $remainingTasks->add($agentEvalSuiteTask);
            }
        }
        return $remainingTasks;
    }

    /** The processes of an admin-started run (`AI.evalSuite.adminStartMaxProcesses`, at least 1). */
    public function getAdminStartMaxProcesses(): int
    {
        $maxProcesses = Config::getSetting(static::ADMIN_START_MAX_PROCESSES_SETTING);
        return is_numeric($maxProcesses) && (int)$maxProcesses > 0 ? (int)$maxProcesses : static::DEFAULT_ADMIN_START_MAX_PROCESSES;
    }

    /**
     * The cap presets in percent above the estimate (`AI.evalSuite.capPresetPercents`), positive whole numbers in
     * ascending order.
     *
     * @return int[]
     */
    public function getCapPresetPercents(): array
    {
        $capPresetPercents = Config::getSetting(static::CAP_PRESET_PERCENTS_SETTING);
        $validPercents = [];
        foreach (is_array($capPresetPercents) ? $capPresetPercents : static::DEFAULT_CAP_PRESET_PERCENTS as $capPresetPercent) {
            if (is_numeric($capPresetPercent) && (int)$capPresetPercent > 0) {
                $validPercents[(int)$capPresetPercent] = (int)$capPresetPercent;
            }
        }
        ksort($validPercents);
        return array_values($validPercents);
    }

    /** The unit of a case run without history (`AI.evalSuite.unmeasuredCaseCostInUSD`; a failing setting: the package's). */
    public function getDefaultCaseRunCostInUSD(): float
    {
        try {
            return max(0.0, $this->getRunCostsService()->chargeCaseWithoutMeasuredCost(AgentEvalRunCosts::newInstance())->chargedCostUsd);
        } catch (Throwable) {
            return AgentEvalRunCostsService::DEFAULT_UNMEASURED_CASE_COST_IN_USD;
        }
    }

    /** Whether model calls book their costs (`AI.usageLog.enabled`); without it a run's cost can be neither measured nor capped. */
    protected function isUsageLogEnabled(): bool
    {
        return $this->getRunCostsService()->isUsageLogEnabled();
    }

    /** Whether the job columns of the stored runs exist; a failing probe answers false. */
    protected function areJobColumnsAvailable(): bool
    {
        try {
            /** @var AgentEvalSuiteRunJobSchemaService $agentEvalSuiteRunJobSchemaService */
            $agentEvalSuiteRunJobSchemaService = DDDService::instance()->getService(AgentEvalSuiteRunJobSchemaService::class);
            return $agentEvalSuiteRunJobSchemaService->areJobColumnsAvailable();
        } catch (Throwable) {
            return false;
        }
    }

    protected function buildUtcNow(): DateTime
    {
        $utcNow = DateTime::fromTimestamp(time());
        $utcNow->setTimezone(new DateTimeZone('UTC'));
        return $utcNow;
    }

    protected function getPlanService(): AgentEvalSuitePlanService
    {
        /** @var AgentEvalSuitePlanService $agentEvalSuitePlanService */
        $agentEvalSuitePlanService = DDDService::instance()->getService(AgentEvalSuitePlanService::class);
        return $agentEvalSuitePlanService;
    }

    protected function getRunCostsService(): AgentEvalRunCostsService
    {
        /** @var AgentEvalRunCostsService $agentEvalRunCostsService */
        $agentEvalRunCostsService = DDDService::instance()->getService(AgentEvalRunCostsService::class);
        return $agentEvalRunCostsService;
    }
}
