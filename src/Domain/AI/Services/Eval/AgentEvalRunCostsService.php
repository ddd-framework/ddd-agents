<?php

declare(strict_types=1);

namespace DDD\Domain\AI\Services\Eval;

use DDD\Domain\AI\Entities\Conversations\Usage\AIUsageBookedCostsStoredForm;
use DDD\Domain\AI\Entities\Evals\AgentEvalCaseRow;
use DDD\Domain\AI\Entities\Evals\AgentEvalJudgedRunCostEstimate;
use DDD\Domain\AI\Entities\Evals\AgentEvalRunCosts;
use DDD\Domain\AI\Entities\Evals\SuiteRuns\AgentEvalSuiteRun;
use DDD\Domain\AI\Repo\DB\Conversations\DBAIConversationModel;
use DDD\Domain\AI\Services\Conversations\AIConversationsService;
use DDD\Domain\AI\Entities\UsageLogs\AIUsageBookedCosts;
use DDD\Domain\AI\Services\AIUsageEnvelopesService;
use DDD\Domain\AI\Services\UsageLogs\AIUsageLogsService;
use DDD\Domain\Base\Repo\DB\Doctrine\EntityManagerFactory;
use DDD\Infrastructure\Libs\Config;
use DDD\Infrastructure\Services\DDDService;
use DDD\Infrastructure\Services\Service;
use Throwable;

/**
 * What an evaluation run costs, all of it, and the limit on it.
 *
 * Measuring ({@see startMeasuringCaseCosts()}, {@see finishMeasuringCaseCosts()}): the AI usage log rows carry no run
 * or conversation, so a case's costs are measured where it runs, from the same bookings that write those rows
 * (`AIUsageEnvelopesService::recordBookedCost()`): an outer recording open while the case runs catches every booking
 * no nested recording takes (the judge, the simulated owner, a decision model or a summary outside a reply), and the
 * nested recordings of the agent's replies and turns are read back from where they are stored, the conversation tree's
 * `overheadBookedCosts` (per usage scope). The agent's own steps are the row's `costUsd` (its tree's message rows with
 * the tool fees their calls booked). With the usage log switched off (`AI.usageLog.enabled`) nothing is booked: the case
 * counts its `costUsd` as the agent's and the harness's own count of the judge and the simulated owner, and is marked as
 * measured without the usage log (its total is a lower bound).
 *
 * Budget ({@see resolveMaxCostInUSD()}): `AI.evalSuite.maxCostInUSD` (package default {@see DEFAULT_MAX_COST_IN_USD}),
 * replaced by `--max-cost`; 0, a negative value or an explicit null = no limit.
 *
 * Estimate ({@see estimateJudgedRunCost()}): judged cases × the mean judge cost per judged case of the newest stored
 * runs, or {@see FALLBACK_JUDGE_COST_PER_CASE_IN_USD} without such a run.
 */
class AgentEvalRunCostsService extends Service
{
    /** @var string The setting of the cost limit of one run in USD */
    public const string MAX_COST_SETTING = 'AI.evalSuite.maxCostInUSD';

    /** @var string The key of the cost limit in the `AI.evalSuite` config */
    public const string MAX_COST_SETTING_KEY = 'maxCostInUSD';

    /** @var float The cost limit of one run when neither the application nor the run names one */
    public const float DEFAULT_MAX_COST_IN_USD = 20.0;

    /** @var string The setting that asks for a confirmation of the estimate before an interactive judged run */
    public const string CONFIRM_ESTIMATE_SETTING = 'AI.evalSuite.confirmCostEstimate';

    /**
     * @var float The judge cost per judged case when no stored run has measured one: one verdict call of a strong
     * model on a trace of about 20,000 input tokens without a cache hit
     */
    public const float FALLBACK_JUDGE_COST_PER_CASE_IN_USD = 0.12;

    /** @var int The newest stored runs the estimate reads */
    public const int ESTIMATE_HISTORY_RUN_COUNT = 20;

    /**
     * Opens the recording of the bookings of one case; close it with {@see finishMeasuringCaseCosts()} (also when the
     * case throws: {@see stopMeasuringCaseCosts()}).
     */
    public function startMeasuringCaseCosts(): AIUsageBookedCosts
    {
        return $this->getUsageEnvelopesService()->startRecordingBookedCosts();
    }

    /** Closes the recording of a case without reading it (the case threw). */
    public function stopMeasuringCaseCosts(AIUsageBookedCosts $caseBookedCosts): void
    {
        $this->getUsageEnvelopesService()->stopRecordingBookedCosts($caseBookedCosts);
    }

    /**
     * Closes the recording of a case and returns what the case cost (see the class): its row's `costUsd` as the agent's,
     * the recorded bookings and the stored overhead of its conversation tree by usage scope; without the usage log the
     * row's own figures.
     */
    public function finishMeasuringCaseCosts(AIUsageBookedCosts $caseBookedCosts, AgentEvalCaseRow $agentEvalCaseRow): AgentEvalRunCosts
    {
        $this->stopMeasuringCaseCosts($caseBookedCosts);
        if (!$this->isUsageLogEnabled()) {
            $rowFieldsWithoutRunCosts = $agentEvalCaseRow->toArray();
            unset($rowFieldsWithoutRunCosts[AgentEvalRunCosts::ROW_KEY]);
            return AgentEvalRunCosts::fromRowFields($rowFieldsWithoutRunCosts);
        }
        $agentEvalRunCosts = AgentEvalRunCosts::newInstance();
        $agentEvalRunCosts->agentCostUsd = (float)($agentEvalCaseRow->getValue('costUsd') ?? 0.0);
        $this->addBookedCostsByUsageScope($agentEvalRunCosts, $caseBookedCosts);
        $conversationId = $agentEvalCaseRow->getValue('conversationId');
        if (is_numeric($conversationId) && (int)$conversationId > 0) {
            $this->addOverheadCostsOfConversationTree($agentEvalRunCosts, (int)$conversationId);
        }
        $agentEvalRunCosts->measuredCases = 1;
        $agentEvalRunCosts->judgedCases = $agentEvalRunCosts->judgeCostUsd > 0.0 ? 1 : 0;
        return $agentEvalRunCosts;
    }

    /** Stamps the costs of a case on its row (`runCosts`). */
    public function stampRunCostsOnRow(AgentEvalCaseRow $agentEvalCaseRow, AgentEvalRunCosts $agentEvalRunCosts): void
    {
        $agentEvalCaseRow->setValue(AgentEvalRunCosts::ROW_KEY, $agentEvalRunCosts->toArray());
    }

    /** Adds every booked amount of a recording under its usage scope. */
    protected function addBookedCostsByUsageScope(AgentEvalRunCosts $agentEvalRunCosts, AIUsageBookedCosts $aIUsageBookedCosts): void
    {
        foreach ($aIUsageBookedCosts->scopeBookedCosts->getElements() as $aIUsageScopeBookedCost) {
            $agentEvalRunCosts->addCostOfUsageScope($aIUsageScopeBookedCost->usageScope, $aIUsageScopeBookedCost->costInUSD);
        }
    }

    /**
     * Adds the stored overhead of a conversation tree (the root, its delegation children and its supervisor
     * conversation) by usage scope. A table without the `overheadBookedCosts` column (its DDL not yet run) adds the
     * tree's `overheadCostsInUSD` as "other"; a failing read adds nothing.
     */
    protected function addOverheadCostsOfConversationTree(AgentEvalRunCosts $agentEvalRunCosts, int $rootConversationId): void
    {
        try {
            $storedOverheadForms = EntityManagerFactory::getInstance()->getConnection()->fetchFirstColumn(
                'SELECT `c`.`overheadBookedCosts` FROM `' . DBAIConversationModel::getTableName() . '` `c`'
                . ' WHERE `c`.`id` = :rootConversationId OR `c`.`rootConversationId` = :rootConversationId'
                . ' OR `c`.`supervisedConversationId` = :rootConversationId',
                ['rootConversationId' => $rootConversationId]
            );
        } catch (Throwable) {
            $this->addOverheadTotalOfConversationTree($agentEvalRunCosts, $rootConversationId);
            return;
        }
        foreach ($storedOverheadForms as $storedOverheadForm) {
            if (!is_string($storedOverheadForm) || $storedOverheadForm === '') {
                continue;
            }
            $decodedOverheadForm = json_decode($storedOverheadForm);
            $aIUsageBookedCosts = is_object($decodedOverheadForm) ? AIUsageBookedCostsStoredForm::buildBookedCostsFromStoredForm($decodedOverheadForm) : null;
            if ($aIUsageBookedCosts !== null) {
                $this->addBookedCostsByUsageScope($agentEvalRunCosts, $aIUsageBookedCosts);
            }
        }
    }

    /** Adds the tree's overhead total (`overheadCostsInUSD`) as "other"; a failing read adds nothing. */
    protected function addOverheadTotalOfConversationTree(AgentEvalRunCosts $agentEvalRunCosts, int $rootConversationId): void
    {
        try {
            /** @var AIConversationsService $aIConversationsService */
            $aIConversationsService = DDDService::instance()->getService(AIConversationsService::class);
            $agentEvalRunCosts->otherCostUsd += (float)($aIConversationsService->findTreeOverheadCostsInUSDByRootConversationId([$rootConversationId])[$rootConversationId] ?? 0.0);
        } catch (Throwable) {
            // no overhead known: the total stays without it
        }
    }

    /** Whether model calls book their costs (`AI.usageLog.enabled`): only then are the bookings of a case measured. */
    public function isUsageLogEnabled(): bool
    {
        return (bool)Config::getSetting(AIUsageLogsService::CONFIG_ENABLED);
    }

    // ------------------------------------------------------------------ the budget

    /**
     * The cost limit of the run in USD; null = no limit. A passed `--max-cost` wins (0 or less = no limit); else the
     * application's `maxCostInUSD` when it names the key (null, 0 or less = no limit); else the package default.
     *
     * @param string|null $maxCostOptionValue the value of `--max-cost`; null when not passed
     * @return float|null
     */
    public function resolveMaxCostInUSD(?string $maxCostOptionValue): ?float
    {
        if ($maxCostOptionValue !== null && trim($maxCostOptionValue) !== '') {
            return is_numeric($maxCostOptionValue) && (float)$maxCostOptionValue > 0.0 ? (float)$maxCostOptionValue : null;
        }
        $applicationEvalSuiteSettings = Config::getApplicationValue('AI.evalSuite');
        $maxCostSetting = is_array($applicationEvalSuiteSettings) && array_key_exists(static::MAX_COST_SETTING_KEY, $applicationEvalSuiteSettings)
            ? $applicationEvalSuiteSettings[static::MAX_COST_SETTING_KEY]
            : (Config::getSetting(static::MAX_COST_SETTING) ?? static::DEFAULT_MAX_COST_IN_USD);
        return is_numeric($maxCostSetting) && (float)$maxCostSetting > 0.0 ? (float)$maxCostSetting : null;
    }

    /** Whether the measured costs reached the limit (never without a limit). */
    public function isBudgetReached(AgentEvalRunCosts $agentEvalRunCosts, ?float $maxCostInUSD): bool
    {
        return $maxCostInUSD !== null && $agentEvalRunCosts->getTotalCostUsd() >= $maxCostInUSD;
    }

    /** The line of a run stopped by its budget. */
    public function buildBudgetReachedLine(float $maxCostInUSD, AgentEvalRunCosts $agentEvalRunCosts, int $finishedCaseCount, int $plannedCaseCount): string
    {
        return sprintf(
            'budget of %s USD reached after %d of %d cases (measured $%.4f); remaining cases not run',
            rtrim(rtrim(sprintf('%.4f', $maxCostInUSD), '0'), '.'),
            $finishedCaseCount,
            $plannedCaseCount,
            $agentEvalRunCosts->getTotalCostUsd()
        );
    }

    /** Whether an interactive judged run asks to confirm its estimate (`AI.evalSuite.confirmCostEstimate`, default true). */
    public function isEstimateConfirmationRequested(): bool
    {
        return Config::getSetting(static::CONFIRM_ESTIMATE_SETTING) !== false;
    }

    // ------------------------------------------------------------------ the estimate

    /**
     * The estimate of the judge's cost of a judged run: `$judgedCaseCount` × the mean judge cost per judged case of
     * the newest stored runs ({@see ESTIMATE_HISTORY_RUN_COUNT}, read with the rights lifted), or × the fallback when no
     * stored run measured one (no record, a table without the cost columns, a failing read).
     */
    public function estimateJudgedRunCost(int $judgedCaseCount, ?float $maxCostInUSD): AgentEvalJudgedRunCostEstimate
    {
        $agentEvalJudgedRunCostEstimate = AgentEvalJudgedRunCostEstimate::newInstance();
        $agentEvalJudgedRunCostEstimate->judgedCaseCount = max(0, $judgedCaseCount);
        $agentEvalJudgedRunCostEstimate->maxCostInUSD = $maxCostInUSD;
        $historicalRunCosts = $this->findJudgeCostsOfNewestStoredRuns();
        if ($historicalRunCosts !== null && $historicalRunCosts->judgedCases > 0) {
            $agentEvalJudgedRunCostEstimate->judgeCostPerCaseUsd = $historicalRunCosts->judgeCostUsd / $historicalRunCosts->judgedCases;
            $agentEvalJudgedRunCostEstimate->historyJudgedCases = $historicalRunCosts->judgedCases;
            return $agentEvalJudgedRunCostEstimate;
        }
        $agentEvalJudgedRunCostEstimate->judgeCostPerCaseUsd = static::FALLBACK_JUDGE_COST_PER_CASE_IN_USD;
        return $agentEvalJudgedRunCostEstimate;
    }

    /** The summed costs of the newest stored runs that carry them; null when none can be read. */
    protected function findJudgeCostsOfNewestStoredRuns(): ?AgentEvalRunCosts
    {
        try {
            /** @var AgentEvalSuiteRunsService $agentEvalSuiteRunsService */
            $agentEvalSuiteRunsService = DDDService::instance()->getService(AgentEvalSuiteRunsService::class);
            DDDService::instance()->deactivateEntityRightsRestrictions();
            try {
                $agentEvalSuiteRuns = $agentEvalSuiteRunsService->findNewestSuiteRuns(static::ESTIMATE_HISTORY_RUN_COUNT);
            } finally {
                DDDService::instance()->restoreEntityRightsRestrictionsStateSnapshot();
            }
        } catch (Throwable) {
            return null;
        }
        $summedRunCosts = AgentEvalRunCosts::newInstance();
        foreach ($agentEvalSuiteRuns->getElements() as $agentEvalSuiteRun) {
            /** @var AgentEvalSuiteRun $agentEvalSuiteRun */
            if (isset($agentEvalSuiteRun->runCosts) && $agentEvalSuiteRun->runCosts instanceof AgentEvalRunCosts) {
                $summedRunCosts->addRunCosts($agentEvalSuiteRun->runCosts);
            }
        }
        return $summedRunCosts;
    }

    protected function getUsageEnvelopesService(): AIUsageEnvelopesService
    {
        /** @var AIUsageEnvelopesService $aIUsageEnvelopesService */
        $aIUsageEnvelopesService = DDDService::instance()->getService(AIUsageEnvelopesService::class);
        return $aIUsageEnvelopesService;
    }
}
