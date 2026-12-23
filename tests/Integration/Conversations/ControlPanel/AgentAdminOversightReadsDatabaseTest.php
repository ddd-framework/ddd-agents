<?php

declare(strict_types=1);

namespace DDD\Tests\Agents\Integration\Conversations\ControlPanel;

use DDD\Domain\AI\Entities\Conversations\AIConversationRunState;
use DDD\Domain\AI\Entities\Conversations\ControlPanel\AgentAIUsagePerBucket;
use DDD\Domain\AI\Entities\Conversations\ControlPanel\AgentBudgetMeter;
use DDD\Domain\AI\Entities\Conversations\ControlPanel\AgentBudgetMeters;
use DDD\Domain\AI\Entities\Conversations\ControlPanel\AgentControlPanelRange;
use DDD\Domain\AI\Entities\Conversations\ControlPanel\AgentControlPanelSpace;
use DDD\Domain\AI\Entities\Conversations\ControlPanel\AgentControlPanelStatistics;
use DDD\Domain\AI\Entities\Conversations\Messages\AIConversationMessage;
use DDD\Domain\AI\Entities\Conversations\Purposes\AIConversationPurpose;
use DDD\Domain\AI\Entities\Conversations\Quality\AgentQualityFailureGroup;
use DDD\Domain\AI\Entities\Conversations\Quality\AgentQualityFailureKind;
use DDD\Domain\AI\Entities\Conversations\RuntimeSettings\AgentRuntimeSettingChange;
use DDD\Domain\AI\Entities\Conversations\RuntimeSettings\AgentRuntimeSettingsValues;
use DDD\Domain\AI\Entities\Conversations\Agent\Decisions\AgentDecisionModelSettings;
use DDD\Domain\AI\Entities\Conversations\TurnEvents\AIConversationTurnEvent;
use DDD\Domain\AI\Entities\Skills\Catalog\AISkillCatalogSkillLoadSource;
use DDD\Domain\AI\Entities\Evals\AgentEvalStoredRunOptions;
use DDD\Domain\AI\Entities\Evals\SuiteRuns\AgentEvalSuiteCases\AgentEvalSuiteCase;
use DDD\Domain\AI\Entities\Evals\SuiteRuns\AgentEvalSuiteRun;
use DDD\Domain\AI\Entities\Skills\Catalog\AISkillCatalogSkillLoadCount;
use DDD\Domain\AI\Repo\DB\Conversations\DBAIConversationModel;
use DDD\Domain\AI\Repo\DB\Conversations\Messages\DBAIConversationMessageModel;
use DDD\Domain\AI\Repo\DB\Conversations\RuntimeSettings\DBAgentRuntimeSettingModel;
use DDD\Domain\AI\Repo\DB\Conversations\TurnEvents\DBAIConversationTurnEventModel;
use DDD\Domain\AI\Services\Conversations\AIConversationsService;
use DDD\Domain\AI\Services\Conversations\ControlPanel\AgentBudgetMetersService;
use DDD\Domain\AI\Services\Conversations\ControlPanel\AgentControlPanelSpacesService;
use DDD\Domain\AI\Services\Conversations\ControlPanel\AgentControlPanelStatisticsService;
use DDD\Domain\AI\Services\Conversations\Quality\AgentQualityService;
use DDD\Domain\AI\Services\Conversations\RuntimeSettings\AgentRuntimeSettingsService;
use DDD\Domain\AI\Services\Eval\AgentEvalSuiteRunsService;
use DDD\Domain\AI\Services\Skills\AISkillCatalogUsageService;
use DDD\Domain\Common\Entities\Accounts\Account;
use DDD\Domain\Common\Entities\Roles\Role;
use DDD\Domain\Common\Entities\Roles\Roles;
use DDD\Domain\Common\Repo\DB\Accounts\DBAccountModel;
use DDD\Infrastructure\Base\DateTime\DateTime;
use DDD\Infrastructure\Exceptions\NotFoundException;
use DDD\Infrastructure\Services\AuthService;
use DDD\Infrastructure\Services\DDDService;
use DDD\Tests\Agents\Domain\AI\Entities\Evals\SuiteRuns\AgentEvalSuiteRunRecordTest;
use DDD\Tests\Agents\Support\DatabaseTestCase;

/**
 * The reads and the one write behind the admin oversight endpoints against the database, on both engines: the
 * runtime settings row and its change log, the extras of the control panel statistics, the budget meters, the spaces,
 * the usage of purposes and skills, the quality figures and failure groups, the recorded evaluation runs and the
 * draft of an evaluation case.
 *
 * Every row of the period sits on a fixed day of the first week of March 2026; the week before holds one failure for
 * the comparison.
 */
class AgentAdminOversightReadsDatabaseTest extends DatabaseTestCase
{
    protected const int FIRST_ACCOUNT_ID = 10;
    protected const int SECOND_ACCOUNT_ID = 11;

    protected const int RECORDS_CONVERSATION_ID = 1;
    protected const int BUDGET_CONVERSATION_ID = 2;
    protected const int EVAL_CONVERSATION_ID = 3;
    protected const int OTHER_ENVIRONMENT_CONVERSATION_ID = 4;
    protected const int STUCK_CONVERSATION_ID = 5;
    protected const int EARLIER_WEEK_CONVERSATION_ID = 6;

    protected const string TIMEOUT_RESULT = "Execution failed for Tool 'listRecords': the call exceeded the 60s execution timeout";

    protected int $nextMessageId = 1000;

    protected int $nextEventId = 1;

    /** @var int[] The next free message index by conversation id */
    protected array $nextIndexInConversationByConversationId = [];

    protected ?Account $accountBefore = null;

    protected function setUp(): void
    {
        parent::setUp();
        $this->nextMessageId = 1000;
        $this->nextEventId = 1;
        $this->nextIndexInConversationByConversationId = [];
        $this->accountBefore = AuthService::instance()->getAccount();
        $this->getRuntimeSettingsService()->forgetValuesForNewConversations();
        $this->insertRow(DBAccountModel::getTableName(), ['id' => self::FIRST_ACCOUNT_ID, 'email' => 'first@example.test']);
        $this->insertRow(DBAccountModel::getTableName(), ['id' => self::SECOND_ACCOUNT_ID, 'email' => 'second@example.test']);
    }

    protected function onTearDown(): void
    {
        AuthService::instance()->setAccount($this->accountBefore);
        $this->getRuntimeSettingsService()->forgetValuesForNewConversations();
    }

    public function testTheRuntimeSettingsAreStoredPerEnvironmentWithALogOfEveryChange(): void
    {
        $runtimeSettingsService = $this->getRuntimeSettingsService();
        self::assertTrue($runtimeSettingsService->isSettingsTableAvailable());
        self::assertTrue($runtimeSettingsService->findSettings()->isEmpty(), 'no row, no setting');
        self::assertNull($runtimeSettingsService->findValuesForNewConversations());

        $values = new AgentRuntimeSettingsValues();
        $values->defaultReasoningEffort = 'low';
        $values->reasoningEffortCeiling = 'medium';
        $values->compactionTriggerTokens = 120000;
        $values->storeRequestSnapshot = true;
        $storedValues = $runtimeSettingsService->updateSettings($values, null);

        self::assertSame(['low', 'medium', 120000, true, null], [
            $storedValues->defaultReasoningEffort,
            $storedValues->reasoningEffortCeiling,
            $storedValues->compactionTriggerTokens,
            $storedValues->storeRequestSnapshot,
            $storedValues->decisionModelEnabled,
        ]);
        $readValues = $runtimeSettingsService->findSettings();
        self::assertTrue($readValues->hasSameValuesAs($storedValues));
        $valuesForNewConversations = $runtimeSettingsService->findValuesForNewConversations();
        self::assertNotNull($valuesForNewConversations, 'a write is seen by the next conversation of this process');
        self::assertSame('medium', $valuesForNewConversations->reasoningEffortCeiling);
        self::assertSame(1, (int)$this->getDatabaseConnection()->fetchOne('SELECT COUNT(*) FROM ' . $this->getSqlDialect()->quote(DBAgentRuntimeSettingModel::getTableName())));

        // a second write changes one value and clears another: one row, two more log lines
        $values->reasoningEffortCeiling = 'high';
        $values->storeRequestSnapshot = null;
        $runtimeSettingsService->updateSettings($values, null);

        self::assertSame(1, (int)$this->getDatabaseConnection()->fetchOne('SELECT COUNT(*) FROM ' . $this->getSqlDialect()->quote(DBAgentRuntimeSettingModel::getTableName())));
        $readValues = $runtimeSettingsService->findSettings();
        self::assertSame(['low', 'high', 120000, null], [$readValues->defaultReasoningEffort, $readValues->reasoningEffortCeiling, $readValues->compactionTriggerTokens, $readValues->storeRequestSnapshot]);
        $changeLines = array_map(
            static fn(AgentRuntimeSettingChange $change): array => [$change->settingName, $change->oldValue, $change->newValue],
            $runtimeSettingsService->findRecentChanges()->getElements()
        );
        self::assertCount(6, $changeLines, 'four values set, then one changed and one cleared');
        self::assertEqualsCanonicalizing(
            [['reasoningEffortCeiling', 'medium', 'high'], ['storeRequestSnapshot', 'true', null]],
            array_slice($changeLines, 0, 2),
            'the newest changes first'
        );
        self::assertTrue($runtimeSettingsService->findSettings('another-environment')->isEmpty(), 'the row of one environment is no setting of another');
    }

    public function testTheControlPanelStatisticsCountScheduledRunsFailedRowsTurnsAndCostByOrigin(): void
    {
        $this->insertTheConversationsOfTheFirstWeekOfMarch();
        $this->authenticateWithRole(Role::SUPERADMIN);

        $statistics = $this->getStatisticsService()->buildStatistics(
            AgentControlPanelRange::forDays('2026-03-01', '2026-03-07'),
            AgentControlPanelStatistics::GRANULARITY_DAY,
            false,
            new AgentAIUsagePerBucket()
        );

        self::assertSame(0, $statistics->scheduledRunCount);
        // the population of the panel: this environment without evaluation runs (the records and the budget conversation)
        self::assertSame(4, $statistics->failedMessageCount, 'three failed or error rows of the records conversation, one of the budget conversation');
        self::assertSame(3, $statistics->turnCount, 'the turns of the quality figures: answered, gave up, expired');
        self::assertSame(2, $statistics->erroredTurnCount);
        self::assertSame(0.6667, $statistics->errorRate);
        self::assertNotNull($statistics->costInUSDPerBucketByOrigin);
        self::assertTrue($statistics->costInUSDPerBucketByOrigin->isFromMessageRows);
        $chatCostByDay = [];
        foreach ($statistics->costInUSDPerBucketByOrigin->chatCostInUSDPerBucket->getElements() as $dateValue) {
            $chatCostByDay[$dateValue->x->format('Y-m-d')] = $dateValue->y;
        }
        self::assertSame(['2026-03-02' => 0.25, '2026-03-03' => 0.5], array_filter($chatCostByDay));
        self::assertTrue($statistics->toolResponseDataAvailable);
        $failedCallsByToolName = [];
        foreach ($statistics->toolResponseStats->getElements() as $toolResponseStat) {
            $failedCallsByToolName[$toolResponseStat->toolName] = $toolResponseStat->failedCallCount;
        }
        self::assertSame(1, $failedCallsByToolName['setStatus'] ?? null);
        self::assertSame(0, $failedCallsByToolName['load_skills'] ?? null);
        $titlesByConversationId = [];
        foreach ($statistics->topConversations->getElements() as $conversationStat) {
            $titlesByConversationId[$conversationStat->conversationId] = $conversationStat->title;
        }
        self::assertSame('Check the records', $titlesByConversationId[self::RECORDS_CONVERSATION_ID] ?? null);
    }

    public function testTheTopConversationsShowAnotherAccountsTitleAndAccountOnlyToAReaderOfAllAgentRows(): void
    {
        $this->insertTheConversationsOfTheFirstWeekOfMarch();
        $connection = $this->getDatabaseConnection();
        $connection->update($connection->quoteIdentifier((string)DBAIConversationModel::getTableName()), [$connection->quoteIdentifier('summary') => json_encode(['title' => 'My own budget question'])], [$connection->quoteIdentifier('id') => self::BUDGET_CONVERSATION_ID]);

        $this->authenticateWithRole(Role::SUPERADMIN);
        $detailsByConversationId = $this->readTopConversationDetails();
        self::assertSame(['Check the records', self::FIRST_ACCOUNT_ID, 70], $detailsByConversationId[self::RECORDS_CONVERSATION_ID] ?? null, 'a reader of all agent rows sees every title');

        $this->authenticateWithRole(Role::LOGIN);
        $detailsByConversationId = $this->readTopConversationDetails();
        self::assertArrayHasKey(self::RECORDS_CONVERSATION_ID, $detailsByConversationId, 'the figures of another account\'s conversation stay');
        self::assertSame([null, null, null], $detailsByConversationId[self::RECORDS_CONVERSATION_ID], 'title, account and space of another account are left out');
        self::assertSame(['My own budget question', self::SECOND_ACCOUNT_ID, null], $detailsByConversationId[self::BUDGET_CONVERSATION_ID] ?? null, 'the reader\'s own conversation keeps its details');
    }

    /** @return array<int, array{0: ?string, 1: ?int, 2: ?int}> conversation id => [title, account id, space id] of the top list */
    protected function readTopConversationDetails(): array
    {
        $statistics = $this->getStatisticsService()->buildStatistics(
            AgentControlPanelRange::forDays('2026-03-01', '2026-03-07'),
            AgentControlPanelStatistics::GRANULARITY_DAY,
            false,
            new AgentAIUsagePerBucket()
        );
        $detailsByConversationId = [];
        foreach ($statistics->topConversations->getElements() as $conversationStat) {
            $detailsByConversationId[$conversationStat->conversationId] = [$conversationStat->title, $conversationStat->accountId, $conversationStat->agentSpaceId];
        }
        return $detailsByConversationId;
    }

    public function testTheBudgetMetersCarryTheSpendOfThePeriodAndTheCapsOfTheApplication(): void
    {
        $this->insertTheConversationsOfTheFirstWeekOfMarch();
        $metersOfTheApplication = new AgentBudgetMeters();
        $metersOfTheApplication->periodFrom = new DateTime('2026-03-01 00:00:00');
        $metersOfTheApplication->periodTo = new DateTime('2026-03-07 23:59:59');
        $metersOfTheApplication->addMeter(AgentBudgetMeter::forKind(AgentBudgetMeter::KIND_TOTAL, null, 50.0));

        $budgetMeters = $this->getBudgetMetersService()->buildBudgetMeters($metersOfTheApplication);

        $metersByKey = [];
        foreach ($budgetMeters->getElements() as $budgetMeter) {
            $metersByKey[$budgetMeter->kind . ':' . ($budgetMeter->accountId ?? '')] = [$budgetMeter->spentInUSD, $budgetMeter->capInUSD];
        }
        self::assertSame([0.75, 50.0], $metersByKey[AgentBudgetMeter::KIND_TOTAL . ':'] ?? null);
        self::assertSame([0.0, null], $metersByKey[AgentBudgetMeter::KIND_SCHEDULED_RUNS . ':'] ?? null);
        self::assertSame([0.25, null], $metersByKey[AgentBudgetMeter::KIND_ACCOUNT . ':' . self::FIRST_ACCOUNT_ID] ?? null);
        self::assertSame([0.5, null], $metersByKey[AgentBudgetMeter::KIND_ACCOUNT . ':' . self::SECOND_ACCOUNT_ID] ?? null);
        self::assertTrue($budgetMeters->hasCaps);
    }

    public function testTheSpacesAreListedWithTheConversationsOfThisEnvironment(): void
    {
        $this->insertTheConversationsOfTheFirstWeekOfMarch();

        $spaces = $this->getSpacesService()->findSpacesWithConversationCounts(AgentControlPanelRange::forDays('2026-03-01', '2026-03-07'));

        self::assertSame(
            [[70, 1, '2026-03-02 09:00:00'], [null, 1, '2026-03-03 10:00:00']],
            $this->sortLines(array_map(
                static fn(AgentControlPanelSpace $space): array => [$space->agentSpaceId, $space->conversationCount, $space->newestConversationAt?->format('Y-m-d H:i:s')],
                $spaces->getElements()
            )),
            'the conversation of another environment and the evaluation run are not counted'
        );
    }

    public function testThePurposeRunsAndTheSkillLoadsOfThePeriodAreCounted(): void
    {
        $this->insertTheConversationsOfTheFirstWeekOfMarch();
        $range = AgentControlPanelRange::forDays('2026-03-01', '2026-03-07');
        $usageService = $this->getSkillCatalogUsageService();

        $purposeUsagesByName = [];
        foreach ($usageService->findPurposeUsages($range)->getElements() as $purposeUsage) {
            $purposeUsagesByName[$purposeUsage->purposeName] = [$purposeUsage->runCount, $purposeUsage->finishedRunCount, $purposeUsage->finishRate];
        }
        self::assertSame([2, 1, 0.5], $purposeUsagesByName[$this->getRegisteredPurposeName()] ?? null, 'the run of another environment is not counted');

        $skillLoadCounts = $usageService->findSkillLoadCounts($range);
        self::assertSame(
            [['Records.Read', 1]],
            array_map(static fn(AISkillCatalogSkillLoadCount $loadCount): array => [$loadCount->skillName, $loadCount->loadCount], $skillLoadCounts->getElements())
        );
        self::assertSame(1, $skillLoadCounts->countedCallCount);
    }

    public function testTheSkillLoadsOfThePeriodAreSplitBySourceWithThePreloadOutcomes(): void
    {
        $this->insertTheConversationsOfTheFirstWeekOfMarch();
        $this->insertSkillPreloadEvent(self::RECORDS_CONVERSATION_ID, AIConversationTurnEvent::KIND_DECISION, ['pass' => 1, 'applied' => true, 'admittedSkillNames' => ['Records.Read']], '2026-03-02 09:01:10');
        $this->insertSkillPreloadEvent(self::RECORDS_CONVERSATION_ID, AIConversationTurnEvent::KIND_DECISION, ['pass' => 2, 'applied' => true, 'unlockedByRootSkillName' => 'Records.Read', 'admittedSkillNames' => ['Records.Write']], '2026-03-02 09:01:20');
        $this->insertSkillPreloadEvent(self::RECORDS_CONVERSATION_ID, AIConversationTurnEvent::KIND_DECISION, ['pass' => 1, 'applied' => false, 'admittedSkillNames' => ['Records.Archive']], '2026-03-02 09:09:10');
        $this->insertSkillPreloadEvent(self::RECORDS_CONVERSATION_ID, AIConversationTurnEvent::KIND_PRELOAD_OUTCOME, ['outcome' => 'used', 'preloadedSkillNames' => ['Records.Read', 'Records.Write']], '2026-03-02 09:08:00');
        $this->insertSkillPreloadEvent(self::BUDGET_CONVERSATION_ID, AIConversationTurnEvent::KIND_PRELOAD_OUTCOME, ['outcome' => 'unused', 'preloadedSkillNames' => ['Records.Read']], '2026-03-03 11:00:00');
        // left out: an evaluation run, another environment, the week before
        $this->insertSkillPreloadEvent(self::EVAL_CONVERSATION_ID, AIConversationTurnEvent::KIND_DECISION, ['pass' => 1, 'applied' => true, 'admittedSkillNames' => ['Records.Read']], '2026-03-04 10:01:00', true);
        $this->insertSkillPreloadEvent(self::OTHER_ENVIRONMENT_CONVERSATION_ID, AIConversationTurnEvent::KIND_DECISION, ['pass' => 1, 'applied' => true, 'admittedSkillNames' => ['Records.Read']], '2026-03-05 10:01:00');
        $this->insertSkillPreloadEvent(self::RECORDS_CONVERSATION_ID, AIConversationTurnEvent::KIND_DECISION, ['pass' => 1, 'applied' => true, 'admittedSkillNames' => ['Records.Read']], '2026-02-20 09:00:00');

        $skillLoadSources = $this->getSkillCatalogUsageService()->findSkillLoadSources(AgentControlPanelRange::forDays('2026-03-01', '2026-03-07'));

        self::assertSame(
            [['Records.Read', 1, 0, 1, 1, 1], ['Records.Write', 0, 1, 0, 1, 0]],
            array_map(
                static fn(AISkillCatalogSkillLoadSource $loadSource): array => [
                    $loadSource->skillName,
                    $loadSource->preloadCount,
                    $loadSource->subPassPreloadCount,
                    $loadSource->modelLoadCount,
                    $loadSource->preloadUsedCount,
                    $loadSource->preloadUnusedCount,
                ],
                $skillLoadSources->getElements()
            )
        );
        self::assertSame([1, 1, 0.5], [$skillLoadSources->preloadUsedTurnCount, $skillLoadSources->preloadUnusedTurnCount, $skillLoadSources->preloadUsedShare]);
        self::assertTrue($skillLoadSources->isModelLoadCountAvailable);
        self::assertFalse($skillLoadSources->isTruncated);
    }

    public function testTheFailuresOfThePeriodAreGroupedByKindWithTheirNewestConversation(): void
    {
        $this->insertTheConversationsOfTheFirstWeekOfMarch();

        $failureGroups = $this->getQualityService()->buildFailureGroups(AgentControlPanelRange::forDays('2026-03-01', '2026-03-07'));

        self::assertSame([], $failureGroups->unavailableParts);
        self::assertFalse($failureGroups->isTruncated);
        self::assertSame(
            [
                [AgentQualityFailureKind::TOOL_TIMEOUT, 'listRecords', null, null, 1, self::RECORDS_CONVERSATION_ID, 'Check the records'],
                [AgentQualityFailureKind::INVALID_ARGUMENTS, 'setStatus', null, null, 1, self::RECORDS_CONVERSATION_ID, 'Check the records'],
                [AgentQualityFailureKind::REFUSED_BY_GATE, 'deleteRecord', null, null, 1, self::RECORDS_CONVERSATION_ID, 'Check the records'],
                [AgentQualityFailureKind::MODEL_ERROR, null, 'model-large', '429', 1, self::RECORDS_CONVERSATION_ID, 'Check the records'],
                [AgentQualityFailureKind::RUN_STUCK, null, null, null, 1, self::STUCK_CONVERSATION_ID, null],
                [AgentQualityFailureKind::TURN_GAVE_UP, null, null, null, 1, self::RECORDS_CONVERSATION_ID, 'Check the records'],
                [AgentQualityFailureKind::TURN_EXPIRED, null, null, null, 1, self::BUDGET_CONVERSATION_ID, null],
                [AgentQualityFailureKind::RUN_ERROR, null, null, 'AI_BUDGET_REACHED', 1, self::BUDGET_CONVERSATION_ID, null],
            ],
            array_map(
                static fn(AgentQualityFailureGroup $group): array => [
                    $group->kind,
                    $group->toolName,
                    $group->modelName,
                    $group->errorCode,
                    $group->count,
                    $group->latestConversationId,
                    $group->latestConversationTitle,
                ],
                $failureGroups->getElements()
            ),
            'no row of the evaluation run, of the other environment or of the week before; the attempt that failed before the turn was answered is no failed turn'
        );
        self::assertSame('2026-03-02 09:03:00', $failureGroups->getElements()[0]->latestAt?->format('Y-m-d H:i:s'));
    }

    public function testTheQualitySummaryCountsThePeriodAndThePeriodBefore(): void
    {
        $this->insertTheConversationsOfTheFirstWeekOfMarch();

        $summary = $this->getQualityService()->buildSummary(AgentControlPanelRange::forDays('2026-03-01', '2026-03-07'));

        self::assertSame([], $summary->unavailableParts);
        self::assertSame(['2026-03-01', '2026-03-07'], [$summary->figures->fromDay->format('Y-m-d'), $summary->figures->toDay->format('Y-m-d')]);
        self::assertSame(2, $summary->figures->conversationsWithFailureCount);
        self::assertSame(1, $summary->figures->toolTimeoutCount);
        self::assertSame([3, 1, 1, 0, 1, 0, 1], [
            $summary->figures->turnCount,
            $summary->figures->answeredTurnCount,
            $summary->figures->abortedTurnCount,
            $summary->figures->failedTurnCount,
            $summary->figures->gaveUpTurnCount,
            $summary->figures->cancelledTurnCount,
            $summary->figures->expiredTurnCount,
        ]);
        self::assertNotNull($summary->previousFigures);
        self::assertSame(['2026-02-22', '2026-02-28'], [$summary->previousFigures->fromDay->format('Y-m-d'), $summary->previousFigures->toDay->format('Y-m-d')]);
        self::assertSame([1, 1, 0], [$summary->previousFigures->conversationsWithFailureCount, $summary->previousFigures->toolTimeoutCount, $summary->previousFigures->turnCount]);
        self::assertSame(1, $summary->stuckRunCount);
        self::assertGreaterThan(0, $summary->stuckAfterSeconds);
        self::assertSame([2, 1, 0.5], [$summary->purposeRunCount, $summary->finishedPurposeRunCount, $summary->purposeFinishRate]);
        self::assertNull($summary->latestEvalRun, 'no run is recorded');
        self::assertFalse($summary->isSatisfactionCaptured);
        self::assertNull($summary->thumbsDownCount);
    }

    public function testTheRecordedEvaluationRunsAreReadWhateverTheSignedInAccountMayRead(): void
    {
        $this->authenticateWithRole('USER');
        $recordedRun = $this->recordEvaluationRun('first-suite');
        $newestRun = $this->recordEvaluationRun('second-suite');
        $qualityService = $this->getQualityService();

        $runSummaries = $qualityService->findEvalRunSummaries()->getElements();
        self::assertSame(['second-suite', 'first-suite'], [$runSummaries[0]->suiteLabel, $runSummaries[1]->suiteLabel], 'the newest first');
        self::assertSame([6, 4, 1, 2, 1, 0.25, false], [
            $runSummaries[0]->casesTotal,
            $runSummaries[0]->casesJudged,
            $runSummaries[0]->casesPassed,
            $runSummaries[0]->casesFailed,
            $runSummaries[0]->casesErrored,
            $runSummaries[0]->passRate,
            $runSummaries[0]->isGreen,
        ]);
        self::assertSame('first-suite', $qualityService->findEvalRunSummaries(1, 1)->first()?->suiteLabel);
        self::assertSame($newestRun->id, $qualityService->buildSummary(AgentControlPanelRange::forDays('2026-03-01', '2026-03-07'))->latestEvalRun?->evalRunId);

        $evalRun = $qualityService->findEvalRun($recordedRun->id);
        self::assertInstanceOf(AgentEvalSuiteRun::class, $evalRun);
        self::assertNull($qualityService->findEvalRun(987654));
        self::assertSame(6, $qualityService->countCasesOfEvalRun($evalRun, null));
        self::assertSame(3, $qualityService->countCasesOfEvalRun($evalRun, [AgentEvalSuiteCase::VERDICT_FAIL, AgentEvalSuiteCase::VERDICT_ERROR]));
        self::assertCount(2, $qualityService->findCasesOfEvalRun($evalRun, null, 2, 0));
        self::assertCount(3, $qualityService->findCasesOfEvalRun($evalRun, [AgentEvalSuiteCase::VERDICT_FAIL, AgentEvalSuiteCase::VERDICT_ERROR]));
    }

    public function testAStoredTurnBecomesTheDraftOfAnEvaluationCase(): void
    {
        $this->insertTheConversationsOfTheFirstWeekOfMarch();
        $qualityService = $this->getQualityService();

        $draftByIndex = $qualityService->buildEvalCaseDraft(self::RECORDS_CONVERSATION_ID, null, 3);
        self::assertSame(0, $draftByIndex->initiatorMessageIndex);
        self::assertSame('Which records are open?', $draftByIndex->prompt);
        self::assertSame(70, $draftByIndex->agentSpaceId);
        self::assertSame($this->getRegisteredPurposeName(), $draftByIndex->purposeName);
        self::assertSame(['Records.Read'], $draftByIndex->skillNames);
        self::assertSame(['listRecords'], $draftByIndex->toolNames, 'the failed and the refused calls are left out');
        self::assertSame(
            ['skills' => ['Records.Read'], 'requiredTools' => ['listRecords']],
            json_decode($draftByIndex->fixtureJson, true)['cases'][0]['expect']
        );

        $messageIdOfTheSecondTurn = (int)$this->getDatabaseConnection()->fetchOne(
            'SELECT ' . $this->getSqlDialect()->quote('id') . ' FROM ' . $this->getSqlDialect()->quote(DBAIConversationMessageModel::getTableName())
            . ' WHERE ' . $this->getSqlDialect()->quote('aiConversationId') . ' = ? AND ' . $this->getSqlDialect()->quote('indexInConversation') . ' = ?',
            [self::RECORDS_CONVERSATION_ID, 8]
        );
        $draftById = $qualityService->buildEvalCaseDraft(self::RECORDS_CONVERSATION_ID, $messageIdOfTheSecondTurn);
        self::assertSame([8, 'Thanks', []], [$draftById->initiatorMessageIndex, $draftById->prompt, $draftById->toolNames]);
    }

    /** @return array<string, array{0: int, 1: int|null, 2: int|null, 3: string}> */
    public static function draftsThatCannotBeMade(): array
    {
        return [
            'a conversation that does not exist' => [987654, null, 0, 'conversation_not_found'],
            'a conversation of another environment' => [self::OTHER_ENVIRONMENT_CONVERSATION_ID, null, 0, 'conversation_not_found'],
            'a message of another conversation' => [self::RECORDS_CONVERSATION_ID, 999999, null, 'message_not_found'],
            'a position the conversation does not have' => [self::RECORDS_CONVERSATION_ID, null, 500, 'message_not_found'],
            'a turn no owner text starts' => [self::BUDGET_CONVERSATION_ID, null, 0, 'turn_has_no_owner_message'],
        ];
    }

    #[\PHPUnit\Framework\Attributes\DataProvider('draftsThatCannotBeMade')]
    public function testADraftOfAnUnknownTurnIsNotFound(int $conversationId, ?int $messageId, ?int $messageIndex, string $expectedMessage): void
    {
        $this->insertTheConversationsOfTheFirstWeekOfMarch();

        $this->expectException(NotFoundException::class);
        $this->expectExceptionMessage($expectedMessage);
        $this->getQualityService()->buildEvalCaseDraft($conversationId, $messageId, $messageIndex);
    }

    /**
     * The conversations of the tests: one with a turn of tool calls that fail in every way and a model error, one that
     * stops on its budget, an evaluation run and a conversation of another environment (both left out of every
     * environment-bound read), one that hangs now, and one of the week before.
     */
    protected function insertTheConversationsOfTheFirstWeekOfMarch(): void
    {
        $purposeName = $this->getRegisteredPurposeName();
        $this->insertAgentSpaceRow(['id' => 70, 'accountId' => self::FIRST_ACCOUNT_ID, 'timezone' => 'Europe/Berlin']);

        $this->insertConversation(self::RECORDS_CONVERSATION_ID, '2026-03-02 09:00:00', self::FIRST_ACCOUNT_ID, [
            'agentSpaceId' => 70,
            'summary' => json_encode(['title' => 'Check the records']),
            'purposeName' => $purposeName,
            'runState' => AIConversationRunState::COMPLETED,
        ]);
        $this->insertOwnerText(self::RECORDS_CONVERSATION_ID, '2026-03-02 09:01:00', 'Which records are open?');
        $this->insertToolCall(self::RECORDS_CONVERSATION_ID, '2026-03-02 09:02:00', 'load_skills', AIConversationMessage::STATUS_COMPLETED, ['arguments' => ['skill_names' => ['Records.Read']], 'result' => 'loaded']);
        $this->insertToolCall(self::RECORDS_CONVERSATION_ID, '2026-03-02 09:03:00', 'listRecords', AIConversationMessage::STATUS_FAILED, ['result' => self::TIMEOUT_RESULT]);
        $this->insertToolCall(self::RECORDS_CONVERSATION_ID, '2026-03-02 09:04:00', 'listRecords', AIConversationMessage::STATUS_COMPLETED, ['result' => '{"records":[]}'], ['costInUSD' => 0.25]);
        $this->insertToolCall(self::RECORDS_CONVERSATION_ID, '2026-03-02 09:05:00', 'setStatus', AIConversationMessage::STATUS_FAILED, ['result' => "Execution failed for Tool 'setStatus': status must be one of OPEN, DONE"]);
        $this->insertToolCall(self::RECORDS_CONVERSATION_ID, '2026-03-02 09:06:00', 'deleteRecord', AIConversationMessage::STATUS_COMPLETED, ['result' => 'NOT executed', 'wasRefusedByGate' => true]);
        $this->insertMessage(self::RECORDS_CONVERSATION_ID, '2026-03-02 09:07:00', [
            'role' => AIConversationMessage::ROLE_ASSISTANT,
            'authorType' => AIConversationMessage::AUTHOR_AGENT,
            'messageType' => AIConversationMessage::MESSAGE_ERROR,
            'message' => 'Model call failed — provider error: 429 Too Many Requests',
            'aiModelName' => 'model-large',
        ]);
        $this->insertMessage(self::RECORDS_CONVERSATION_ID, '2026-03-02 09:08:00', ['role' => AIConversationMessage::ROLE_ASSISTANT, 'authorType' => AIConversationMessage::AUTHOR_AGENT, 'message' => 'Nothing is open.']);
        $this->insertOwnerText(self::RECORDS_CONVERSATION_ID, '2026-03-02 09:09:00', 'Thanks');
        // the first attempt of the first turn failed, a later one answered: the turn is answered
        $this->insertTurnEnd(self::RECORDS_CONVERSATION_ID, 0, AIConversationTurnEvent::OUTCOME_FAILED, '2026-03-02 09:07:00');
        $this->insertTurnEnd(self::RECORDS_CONVERSATION_ID, 0, AIConversationTurnEvent::OUTCOME_ANSWERED, '2026-03-02 09:08:00');
        $this->insertTurnEnd(self::RECORDS_CONVERSATION_ID, 8, AIConversationTurnEvent::OUTCOME_GAVE_UP, '2026-03-02 09:10:00');

        $this->insertConversation(self::BUDGET_CONVERSATION_ID, '2026-03-03 10:00:00', self::SECOND_ACCOUNT_ID, ['purposeName' => $purposeName]);
        $this->insertMessage(self::BUDGET_CONVERSATION_ID, '2026-03-03 10:01:00', [
            'role' => AIConversationMessage::ROLE_ASSISTANT,
            'authorType' => AIConversationMessage::AUTHOR_AGENT,
            'messageType' => AIConversationMessage::MESSAGE_ERROR,
            'message' => 'AI budget reached — the monthly budget is used up',
            'signalSource' => 'AI_BUDGET_REACHED',
            'costInUSD' => 0.5,
        ]);
        $this->insertTurnEnd(self::BUDGET_CONVERSATION_ID, 0, AIConversationTurnEvent::OUTCOME_EXPIRED, '2026-03-03 11:00:00');

        $this->insertConversation(self::EVAL_CONVERSATION_ID, '2026-03-04 10:00:00', self::FIRST_ACCOUNT_ID, ['runSettings' => json_encode(['evalRun' => true]), 'evalRun' => 1]);
        $this->insertToolCall(self::EVAL_CONVERSATION_ID, '2026-03-04 10:01:00', 'listRecords', AIConversationMessage::STATUS_FAILED, ['result' => self::TIMEOUT_RESULT]);
        $this->insertTurnEnd(self::EVAL_CONVERSATION_ID, 0, AIConversationTurnEvent::OUTCOME_FAILED, '2026-03-04 10:02:00', true);

        $this->insertConversation(
            self::OTHER_ENVIRONMENT_CONVERSATION_ID,
            '2026-03-05 10:00:00',
            self::FIRST_ACCOUNT_ID,
            ['purposeName' => $purposeName, 'agentSpaceId' => 70],
            'an-environment-of-somebody-else'
        );
        $this->insertToolCall(self::OTHER_ENVIRONMENT_CONVERSATION_ID, '2026-03-05 10:01:00', 'listRecords', AIConversationMessage::STATUS_FAILED, ['result' => self::TIMEOUT_RESULT]);
        $this->insertTurnEnd(self::OTHER_ENVIRONMENT_CONVERSATION_ID, 0, AIConversationTurnEvent::OUTCOME_GAVE_UP, '2026-03-05 10:02:00');

        $this->insertConversation(self::STUCK_CONVERSATION_ID, (new DateTime())->modify('-2 hours')->format('Y-m-d H:i:s'), self::FIRST_ACCOUNT_ID, [
            'runState' => AIConversationRunState::RUNNING,
            'runHeartbeatAt' => (new DateTime())->modify('-1 hour')->format('Y-m-d H:i:s'),
        ]);

        $this->insertConversation(self::EARLIER_WEEK_CONVERSATION_ID, '2026-02-25 10:00:00', self::FIRST_ACCOUNT_ID);
        $this->insertToolCall(self::EARLIER_WEEK_CONVERSATION_ID, '2026-02-25 10:01:00', 'listRecords', AIConversationMessage::STATUS_FAILED, ['result' => self::TIMEOUT_RESULT]);
    }

    /**
     * @param array<string, mixed> $furtherColumnValues
     * @param string|null $environment the environment the conversation is stamped with; null = the current one
     */
    protected function insertConversation(int $conversationId, string $created, ?int $accountId, array $furtherColumnValues = [], ?string $environment = null): void
    {
        $this->insertRow(DBAIConversationModel::getTableName(), $furtherColumnValues + [
            'id' => $conversationId,
            'created' => $created,
            'accountId' => $accountId,
            'agentWorkingState' => json_encode(['environment' => $environment ?? AIConversationsService::currentEnvironment()]),
        ]);
    }

    protected function insertOwnerText(int $conversationId, string $created, string $text): int
    {
        return $this->insertMessage($conversationId, $created, [
            'role' => AIConversationMessage::ROLE_USER,
            'authorType' => AIConversationMessage::AUTHOR_USER,
            'message' => $text,
        ]);
    }

    /**
     * @param array<string, mixed> $furtherToolCallFields the `arguments`, the `result` and the refusal flags of the stored call
     * @param array<string, mixed> $furtherColumnValues
     */
    protected function insertToolCall(int $conversationId, string $created, string $toolName, string $status, array $furtherToolCallFields, array $furtherColumnValues = []): int
    {
        return $this->insertMessage($conversationId, $created, $furtherColumnValues + [
            'role' => AIConversationMessage::ROLE_ASSISTANT,
            'authorType' => AIConversationMessage::AUTHOR_AGENT,
            'messageType' => AIConversationMessage::MESSAGE_TOOL_CALL,
            'status' => $status,
            'toolCall' => json_encode(['toolCallId' => 'call-' . $this->nextMessageId, 'name' => $toolName, 'status' => $status] + $furtherToolCallFields),
        ]);
    }

    /**
     * @param array<string, mixed> $furtherColumnValues
     * @return int The id of the inserted row
     */
    protected function insertMessage(int $conversationId, string $created, array $furtherColumnValues): int
    {
        $messageId = $this->nextMessageId++;
        $indexInConversation = $this->nextIndexInConversationByConversationId[$conversationId] ?? 0;
        $this->nextIndexInConversationByConversationId[$conversationId] = $indexInConversation + 1;
        $this->insertRow(DBAIConversationMessageModel::getTableName(), $furtherColumnValues + [
            'id' => $messageId,
            'aiConversationId' => $conversationId,
            'indexInConversation' => $indexInConversation,
            'message' => '',
            'created' => $created,
        ]);
        return $messageId;
    }

    protected function insertTurnEnd(int $conversationId, int $initiatorMessageIndex, string $outcome, string $created, bool $isEvalRun = false): void
    {
        $eventId = $this->nextEventId++;
        $this->insertRow(DBAIConversationTurnEventModel::getTableName(), [
            'id' => $eventId,
            'aiConversationId' => $conversationId,
            'kind' => AIConversationTurnEvent::KIND_TURN_END,
            'subject' => 'turn',
            'eventKey' => 'turn-end-' . $eventId,
            'initiatorMessageIndex' => $initiatorMessageIndex,
            'evalRun' => $isEvalRun ? 1 : 0,
            'payload' => json_encode(['outcome' => $outcome]),
            'created' => $created,
        ]);
    }

    /**
     * @param array<string, mixed> $payload
     */
    protected function insertSkillPreloadEvent(int $conversationId, string $kind, array $payload, string $created, bool $isEvalRun = false): void
    {
        $eventId = $this->nextEventId++;
        $this->insertRow(DBAIConversationTurnEventModel::getTableName(), [
            'id' => $eventId,
            'aiConversationId' => $conversationId,
            'kind' => $kind,
            'site' => AgentDecisionModelSettings::SITE_SKILL_PRELOAD,
            'subject' => 'turn',
            'eventKey' => 'skill-preload-' . $eventId,
            'initiatorMessageIndex' => 0,
            'evalRun' => $isEvalRun ? 1 : 0,
            'payload' => json_encode($payload),
            'created' => $created,
        ]);
    }

    protected function recordEvaluationRun(string $suiteLabel): AgentEvalSuiteRun
    {
        /** @var AgentEvalSuiteRunsService $agentEvalSuiteRunsService */
        $agentEvalSuiteRunsService = DDDService::instance()->getService(AgentEvalSuiteRunsService::class);
        $agentEvalSuiteRun = $agentEvalSuiteRunsService->recordSuiteRun(
            'app:agent:eval-suite',
            $suiteLabel,
            1_761_658_758,
            AgentEvalStoredRunOptions::fromStoredDocument(['model' => 'VENDOR.MODEL_A']),
            'run-folder-' . $suiteLabel,
            AgentEvalSuiteRunRecordTest::loadFixtureCaseRows()
        );
        self::assertInstanceOf(AgentEvalSuiteRun::class, $agentEvalSuiteRun, 'the record was written (a failed write returns null)');
        return $agentEvalSuiteRun;
    }

    protected function authenticateWithRole(string $roleName): void
    {
        $role = new Role();
        $role->setName($roleName);
        $roles = new Roles();
        $roles->add($role);
        $account = new Account();
        $account->id = self::SECOND_ACCOUNT_ID;
        $account->roles = $roles;
        AuthService::instance()->setAccount($account);
    }

    /** @return string A purpose the registry of the test kernel knows */
    protected function getRegisteredPurposeName(): string
    {
        $purposeNames = AIConversationPurpose::getAllPurposeNames();
        self::assertNotSame([], $purposeNames, 'the test needs a registered purpose');
        return (string)reset($purposeNames);
    }

    /**
     * @param array<int, array<int, mixed>> $lines
     * @return array<int, array<int, mixed>> the lines ordered by their first value, null last
     */
    protected function sortLines(array $lines): array
    {
        usort($lines, static fn(array $first, array $second): int => [$first[0] === null, $first[0]] <=> [$second[0] === null, $second[0]]);
        return $lines;
    }

    protected function getRuntimeSettingsService(): AgentRuntimeSettingsService
    {
        /** @var AgentRuntimeSettingsService $agentRuntimeSettingsService */
        $agentRuntimeSettingsService = DDDService::instance()->getService(AgentRuntimeSettingsService::class);
        return $agentRuntimeSettingsService;
    }

    protected function getStatisticsService(): AgentControlPanelStatisticsService
    {
        /** @var AgentControlPanelStatisticsService $agentControlPanelStatisticsService */
        $agentControlPanelStatisticsService = DDDService::instance()->getService(AgentControlPanelStatisticsService::class);
        return $agentControlPanelStatisticsService;
    }

    protected function getBudgetMetersService(): AgentBudgetMetersService
    {
        /** @var AgentBudgetMetersService $agentBudgetMetersService */
        $agentBudgetMetersService = DDDService::instance()->getService(AgentBudgetMetersService::class);
        return $agentBudgetMetersService;
    }

    protected function getSpacesService(): AgentControlPanelSpacesService
    {
        /** @var AgentControlPanelSpacesService $agentControlPanelSpacesService */
        $agentControlPanelSpacesService = DDDService::instance()->getService(AgentControlPanelSpacesService::class);
        return $agentControlPanelSpacesService;
    }

    protected function getSkillCatalogUsageService(): AISkillCatalogUsageService
    {
        /** @var AISkillCatalogUsageService $aISkillCatalogUsageService */
        $aISkillCatalogUsageService = DDDService::instance()->getService(AISkillCatalogUsageService::class);
        return $aISkillCatalogUsageService;
    }

    protected function getQualityService(): AgentQualityService
    {
        /** @var AgentQualityService $agentQualityService */
        $agentQualityService = DDDService::instance()->getService(AgentQualityService::class);
        return $agentQualityService;
    }
}
