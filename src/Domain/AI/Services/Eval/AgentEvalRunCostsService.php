<?php

declare(strict_types=1);

namespace DDD\Domain\AI\Services\Eval;

use DDD\Domain\AI\Entities\Conversations\Usage\AIUsageBookedCostsStoredForm;
use DDD\Domain\AI\Entities\Evals\AgentEvalCaseRow;
use DDD\Domain\AI\Entities\Evals\AgentEvalJudgedRunCostEstimate;
use DDD\Domain\AI\Entities\Evals\AgentEvalRunCosts;
use DDD\Domain\AI\Entities\Evals\SuiteRuns\AgentEvalSuiteRun;
use DDD\Domain\AI\Exceptions\Evals\AgentEvalInvalidCostSettingException;
use DDD\Domain\AI\Repo\DB\Conversations\DBAIConversationModel;
use DDD\Domain\AI\Repo\DB\Conversations\Messages\DBAIConversationMessage;
use DDD\Domain\AI\Repo\DB\Conversations\Messages\DBAIConversationMessageModel;
use DDD\Domain\AI\Services\AIModelCallUsageRecorderService;
use DDD\Domain\AI\Services\Conversations\AIConversationsService;
use DDD\Domain\AI\Entities\UsageLogs\AIUsageBookedCosts;
use DDD\Domain\AI\Services\AIUsageEnvelopesService;
use DDD\Domain\Base\Repo\DB\Dialect\Json\JsonPath;
use DDD\Domain\Base\Repo\DB\Doctrine\EntityManagerFactory;
use DDD\Infrastructure\Libs\Config;
use DDD\Infrastructure\Services\DDDService;
use DDD\Infrastructure\Services\Service;
use Doctrine\DBAL\ArrayParameterType;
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
 * replaced by `--max-cost`; 0, a negative value or an explicit null in the config = no limit; anything that is no
 * number is refused ({@see AgentEvalInvalidCostSettingException}). A case that ended without a measured cost (its child
 * killed, stopped or crashed) is charged ({@see chargeCaseWithoutMeasuredCost()}), so the limit trips on runaway cases.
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

    /** @var string The setting of what a case without a measured cost is charged at least, in USD */
    public const string UNMEASURED_CASE_COST_SETTING = 'AI.evalSuite.unmeasuredCaseCostInUSD';

    /** @var float The least charge of a case without a measured cost when the application names none */
    public const float DEFAULT_UNMEASURED_CASE_COST_IN_USD = 1.0;

    /** @var string A cost the settings and `--max-cost` accept: digits with an optional `.` fraction and sign */
    public const string COST_VALUE_PATTERN = '/^[+-]?(\d+(\.\d*)?|\.\d+)$/';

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
     *
     * A case that drove several conversations ({@see AgentEvalCaseRow::getConversationIdsOfCase()}: `conversationIds`
     * beside `conversationId`) is measured over all of them: the agent's steps of every further conversation tree are
     * added to the row's `costUsd` ({@see findAgentCostOfConversationTrees()}) and the row carries the sum from then on
     * ({@see AgentEvalCaseRow::applyAgentCostOfEveryConversation()}: the stored case, the cost cap and later estimates
     * read it), and the overhead, the supervisor and the tool call bookings of every tree are added.
     */
    public function finishMeasuringCaseCosts(AIUsageBookedCosts $caseBookedCosts, AgentEvalCaseRow $agentEvalCaseRow): AgentEvalRunCosts
    {
        $this->stopMeasuringCaseCosts($caseBookedCosts);
        $conversationIdsOfCase = $agentEvalCaseRow->getConversationIdsOfCase();
        $this->addAgentCostOfFurtherConversationsToRow($agentEvalCaseRow, $conversationIdsOfCase);
        if (!$this->isUsageLogEnabled()) {
            $rowFieldsWithoutRunCosts = $agentEvalCaseRow->toArray();
            unset($rowFieldsWithoutRunCosts[AgentEvalRunCosts::ROW_KEY]);
            $agentEvalRunCosts = AgentEvalRunCosts::fromRowFields($rowFieldsWithoutRunCosts);
            foreach ($conversationIdsOfCase as $conversationId) {
                // the supervisor's model steps are message rows: known without the usage log too
                $this->addSupervisorCostsOfConversation($agentEvalRunCosts, $conversationId);
            }
            return $agentEvalRunCosts;
        }
        $agentEvalRunCosts = AgentEvalRunCosts::newInstance();
        $agentEvalRunCosts->agentCostUsd = (float)($agentEvalCaseRow->getValue('costUsd') ?? 0.0);
        $this->addBookedCostsByUsageScope($agentEvalRunCosts, $caseBookedCosts);
        foreach ($conversationIdsOfCase as $conversationId) {
            $this->addOverheadCostsOfConversationTree($agentEvalRunCosts, $conversationId);
            $this->addSupervisorCostsOfConversation($agentEvalRunCosts, $conversationId);
            $agentEvalRunCosts->moveToolCallCostsOfOwnPartsOutOfAgentCost($this->findToolCallBookedCostsOfConversationTree($conversationId));
        }
        $agentEvalRunCosts->measuredCases = 1;
        $agentEvalRunCosts->judgedCases = $agentEvalRunCosts->judgeCostUsd > 0.0 ? 1 : 0;
        return $agentEvalRunCosts;
    }

    /**
     * Adds the agent's steps of every conversation of the case but the row's own `conversationId` (whose cost the row's
     * `costUsd` already holds) to the row's `costUsd`. Nothing for a case of one conversation; a failing read adds
     * nothing.
     *
     * @param int[] $conversationIdsOfCase
     */
    protected function addAgentCostOfFurtherConversationsToRow(AgentEvalCaseRow $agentEvalCaseRow, array $conversationIdsOfCase): void
    {
        $measuredConversationId = $agentEvalCaseRow->getValue('conversationId');
        $measuredConversationId = is_numeric($measuredConversationId) ? (int)$measuredConversationId : null;
        $furtherConversationIds = array_values(array_diff($conversationIdsOfCase, $measuredConversationId !== null ? [$measuredConversationId] : []));
        if ($furtherConversationIds === []) {
            return;
        }
        $furtherAgentCostInUSD = $this->findAgentCostOfConversationTrees($furtherConversationIds);
        if ($furtherAgentCostInUSD === null) {
            return;
        }
        $agentEvalCaseRow->applyAgentCostOfEveryConversation((float)($agentEvalCaseRow->getValue('costUsd') ?? 0.0) + $furtherAgentCostInUSD);
    }

    /**
     * What the agent's steps of conversation trees cost (the roots and their delegation children, each model step with
     * what its tool call booked while it ran; the supervisor's conversations are "other" and left out), in USD; null
     * when the read fails. Override point.
     *
     * @param int[] $rootConversationIds
     */
    protected function findAgentCostOfConversationTrees(array $rootConversationIds): ?float
    {
        if ($rootConversationIds === []) {
            return 0.0;
        }
        try {
            $agentCostInUSD = EntityManagerFactory::getInstance()->getConnection()->fetchOne(
                'SELECT COALESCE(SUM(' . DBAIConversationMessage::buildCostInUSDIncludingToolCallExecutionSql('m') . '), 0)'
                . ' FROM `' . DBAIConversationMessageModel::getTableName() . '` `m`'
                . ' INNER JOIN `' . DBAIConversationModel::getTableName() . '` `c` ON `c`.`id` = `m`.`aiConversationId`'
                . ' WHERE (`c`.`id` IN (:rootConversationIds) OR `c`.`rootConversationId` IN (:rootConversationIds))'
                . ' AND `c`.`supervisedConversationId` IS NULL',
                ['rootConversationIds' => array_values($rootConversationIds)],
                ['rootConversationIds' => ArrayParameterType::INTEGER]
            );
        } catch (Throwable) {
            return null;
        }
        return round((float)$agentCostInUSD, 6);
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

    /**
     * Adds the model steps of the supervisor's conversation (`supervisedConversationId` = the case's conversation: its
     * checkpoints run there under the chat scope, which no recording takes, and the row's `costUsd` covers the root and
     * its delegation children only) as "other"; a failing read adds nothing.
     */
    protected function addSupervisorCostsOfConversation(AgentEvalRunCosts $agentEvalRunCosts, int $rootConversationId): void
    {
        try {
            $supervisorCostInUSD = EntityManagerFactory::getInstance()->getConnection()->fetchOne(
                'SELECT COALESCE(SUM(' . DBAIConversationMessage::buildCostInUSDIncludingToolCallExecutionSql('m') . '), 0)'
                . ' FROM `' . DBAIConversationMessageModel::getTableName() . '` `m`'
                . ' INNER JOIN `' . DBAIConversationModel::getTableName() . '` `c` ON `c`.`id` = `m`.`aiConversationId`'
                . ' WHERE `c`.`supervisedConversationId` = :rootConversationId',
                ['rootConversationId' => $rootConversationId]
            );
        } catch (Throwable) {
            return;
        }
        $agentEvalRunCosts->otherCostUsd += (float)$supervisorCostInUSD;
    }

    /**
     * What the tool calls of a conversation tree (the root and its delegation children) booked, by usage scope
     * (`ToolCall::$executionCosts` of every row that carries it; both stored forms). A failing read: nothing.
     */
    protected function findToolCallBookedCostsOfConversationTree(int $rootConversationId): AIUsageBookedCosts
    {
        $toolCallBookedCosts = new AIUsageBookedCosts();
        try {
            $sqlDialect = EntityManagerFactory::getDialect();
            $executionCostsPath = JsonPath::fromKeys(DBAIConversationMessage::TOOL_CALL_EXECUTION_COSTS_JSON_KEY);
            $storedExecutionCostsForms = EntityManagerFactory::getInstance()->getConnection()->fetchFirstColumn(
                'SELECT ' . $sqlDialect->jsonText('`m`.`toolCall`', $executionCostsPath)
                . ' FROM `' . DBAIConversationMessageModel::getTableName() . '` `m`'
                . ' INNER JOIN `' . DBAIConversationModel::getTableName() . '` `c` ON `c`.`id` = `m`.`aiConversationId`'
                . ' WHERE (`c`.`id` = :rootConversationId OR `c`.`rootConversationId` = :rootConversationId)'
                . ' AND ' . $sqlDialect->jsonType('`m`.`toolCall`', $executionCostsPath) . ' = \'object\'',
                ['rootConversationId' => $rootConversationId]
            );
        } catch (Throwable) {
            return $toolCallBookedCosts;
        }
        foreach ($storedExecutionCostsForms as $storedExecutionCostsForm) {
            $decodedStoredForm = is_string($storedExecutionCostsForm) ? json_decode($storedExecutionCostsForm) : null;
            $executionCosts = is_object($decodedStoredForm) ? AIUsageBookedCostsStoredForm::buildBookedCostsFromStoredForm($decodedStoredForm) : null;
            if ($executionCosts !== null) {
                $toolCallBookedCosts->addBookedCostsOf($executionCosts);
            }
        }
        return $toolCallBookedCosts;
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

    /**
     * Whether model calls book their costs (`AI.usageLog.enabled`): only then are the bookings of a case measured. Read
     * by the recorder that books them ({@see AIModelCallUsageRecorderService::isUsageLogEnabled()}), so both agree.
     */
    public function isUsageLogEnabled(): bool
    {
        /** @var AIModelCallUsageRecorderService $aIModelCallUsageRecorderService */
        $aIModelCallUsageRecorderService = DDDService::instance()->getService(AIModelCallUsageRecorderService::class);
        return $aIModelCallUsageRecorderService->isUsageLogEnabled();
    }

    /**
     * The costs of a case that ended without a measured cost (its child killed at its ceiling, stopped or crashed: no
     * result, so no `runCosts` and no `costUsd`): charged the larger of `AI.evalSuite.unmeasuredCaseCostInUSD` (default
     * {@see DEFAULT_UNMEASURED_CASE_COST_IN_USD}; null or 0 = none) and the mean measured cost per case of the run so
     * far. An estimate, not a measurement: a runaway case is never $0, so the cost limit still trips; the total line
     * names the charged cases.
     *
     * @throws AgentEvalInvalidCostSettingException when the setting is no number
     */
    public function chargeCaseWithoutMeasuredCost(AgentEvalRunCosts $measuredRunCostsSoFar): AgentEvalRunCosts
    {
        $leastChargeInUSD = $this->readCostSetting(static::UNMEASURED_CASE_COST_SETTING, static::DEFAULT_UNMEASURED_CASE_COST_IN_USD) ?? 0.0;
        $agentEvalRunCosts = AgentEvalRunCosts::newInstance();
        $agentEvalRunCosts->chargedCostUsd = max(max(0.0, $leastChargeInUSD), $measuredRunCostsSoFar->findMeanCostPerMeasuredCaseUsd() ?? 0.0);
        $agentEvalRunCosts->chargedCases = 1;
        return $agentEvalRunCosts;
    }

    // ------------------------------------------------------------------ the budget

    /**
     * The cost limit of the run in USD; null = no limit. A passed `--max-cost` wins: a number, 0 or a negative value =
     * no limit. Else the application's `maxCostInUSD` when its config names the key: a number (0 or less = no limit) or
     * null (no limit). Else the package default. Anything that is no number — a word (`none`, `off`), a flag, a decimal
     * comma (`2,5`), a unit (`10$`), an empty `--max-cost=` — is refused, never read as "no limit".
     *
     * @param string|null $maxCostOptionValue the value of `--max-cost`; null when not passed
     * @return float|null
     * @throws AgentEvalInvalidCostSettingException when the option or the setting is no number
     */
    public function resolveMaxCostInUSD(?string $maxCostOptionValue): ?float
    {
        if ($maxCostOptionValue !== null) {
            $maxCostInUSD = $this->parseCostValue($maxCostOptionValue);
            if ($maxCostInUSD === null) {
                throw new AgentEvalInvalidCostSettingException(sprintf(
                    "--max-cost must be a number of USD (e.g. 20 or 2.5; 0 = no limit), got '%s'",
                    $maxCostOptionValue
                ));
            }
            return $maxCostInUSD > 0.0 ? $maxCostInUSD : null;
        }
        $maxCostInUSD = $this->readCostSetting(static::MAX_COST_SETTING, static::DEFAULT_MAX_COST_IN_USD);
        return $maxCostInUSD !== null && $maxCostInUSD > 0.0 ? $maxCostInUSD : null;
    }

    /**
     * Refuses a cost setting of a run that is no number before the run starts: `--max-cost`, `maxCostInUSD`,
     * `unmeasuredCaseCostInUSD`.
     *
     * @param string|null $maxCostOptionValue the value of `--max-cost`; null when not passed
     * @throws AgentEvalInvalidCostSettingException naming the first value that is no number
     */
    public function refuseInvalidCostSettings(?string $maxCostOptionValue): void
    {
        $this->resolveMaxCostInUSD($maxCostOptionValue);
        $this->readCostSetting(static::UNMEASURED_CASE_COST_SETTING, static::DEFAULT_UNMEASURED_CASE_COST_IN_USD);
    }

    /**
     * A cost setting of `AI.evalSuite` in USD, read with `Config::getSetting()`: the application's value when its
     * config names the key (null = none), else the package's, else `$defaultInUSD`.
     *
     * @throws AgentEvalInvalidCostSettingException when the value is neither a number nor null
     */
    protected function readCostSetting(string $settingPath, float $defaultInUSD): ?float
    {
        $settingKey = substr($settingPath, (int)strrpos($settingPath, '.') + 1);
        $applicationEvalSuiteSettings = Config::getApplicationValue(substr($settingPath, 0, (int)strrpos($settingPath, '.')));
        $namedByApplication = is_array($applicationEvalSuiteSettings) && array_key_exists($settingKey, $applicationEvalSuiteSettings);
        $settingValue = $namedByApplication ? $applicationEvalSuiteSettings[$settingKey] : Config::getSetting($settingPath);
        if ($settingValue === null) {
            return $namedByApplication ? null : $defaultInUSD;
        }
        $costInUSD = is_int($settingValue) || (is_float($settingValue) && is_finite($settingValue)) ? (float)$settingValue
            : (is_string($settingValue) ? $this->parseCostValue($settingValue) : null);
        if ($costInUSD === null) {
            throw new AgentEvalInvalidCostSettingException(sprintf(
                "%s must be a number of USD or null, got %s",
                $settingPath,
                var_export($settingValue, true)
            ));
        }
        return $costInUSD;
    }

    /**
     * A cost written as a decimal number with an optional sign (`5`, `2.5`, `.5`, `5.`, `+5`; {@see COST_VALUE_PATTERN}:
     * no exponent, comma, unit or word); null otherwise.
     */
    protected function parseCostValue(string $costValue): ?float
    {
        $trimmedCostValue = trim($costValue);
        return preg_match(static::COST_VALUE_PATTERN, $trimmedCostValue) === 1 ? (float)$trimmedCostValue : null;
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
            'budget of %s USD reached after %d of %d cases (%s); remaining cases not run',
            rtrim(rtrim(sprintf('%.4f', $maxCostInUSD), '0'), '.'),
            $finishedCaseCount,
            $plannedCaseCount,
            $this->describeReachedCost($agentEvalRunCosts)
        );
    }

    /** What reached the limit: `measured $X`, and `+ charged $Y` apart when cases were charged instead of measured. */
    public function describeReachedCost(AgentEvalRunCosts $agentEvalRunCosts): string
    {
        $measuredCostText = sprintf('measured $%.4f', $agentEvalRunCosts->getMeasuredCostUsd());
        return $agentEvalRunCosts->hasChargedCost() ? sprintf('%s + charged $%.4f', $measuredCostText, $agentEvalRunCosts->chargedCostUsd) : $measuredCostText;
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
        return $this->findSummedCostsOfNewestStoredRuns();
    }

    /**
     * The costs by part of the newest stored runs ({@see ESTIMATE_HISTORY_RUN_COUNT}) that carry them, summed (read with
     * the rights lifted); null when they cannot be read. The run estimate takes its units of the judge, the simulated
     * owner, the decision model, the advisor and the rest from it.
     */
    public function findSummedCostsOfNewestStoredRuns(): ?AgentEvalRunCosts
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
