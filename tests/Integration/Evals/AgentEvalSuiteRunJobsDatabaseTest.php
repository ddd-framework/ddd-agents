<?php

declare(strict_types=1);

namespace DDD\Tests\Agents\Integration\Evals;

use DDD\Domain\AI\Entities\Evals\AgentEvalCaseRow;
use DDD\Domain\AI\Entities\Evals\AgentEvalCaseRows;
use DDD\Domain\AI\Entities\Evals\AgentEvalNotApplicableReason;
use DDD\Domain\AI\Entities\Evals\AgentEvalRunCosts;
use DDD\Domain\AI\Entities\Evals\AgentEvalStoredRunOptions;
use DDD\Domain\AI\Entities\Evals\Runs\AgentEvalRunSelectedCaseRun;
use DDD\Domain\AI\Entities\Evals\Runs\AgentEvalRunSelection;
use DDD\Domain\AI\Entities\Evals\Runs\AgentEvalSuiteRunProgress;
use DDD\Domain\AI\Entities\Evals\SuiteRuns\AgentEvalSuiteCases\AgentEvalSuiteCase;
use DDD\Domain\AI\Entities\Evals\SuiteRuns\AgentEvalSuiteRun;
use DDD\Domain\AI\Exceptions\Evals\AgentEvalRunAlreadyRunningException;
use DDD\Domain\AI\Exceptions\Evals\AgentEvalRunRefusalTexts;
use DDD\Domain\AI\Exceptions\Evals\AgentEvalRunStartRefusedException;
use DDD\Domain\AI\Repo\DB\Evals\SuiteRuns\AgentEvalSuiteCases\DBAgentEvalSuiteCaseModel;
use DDD\Domain\AI\Repo\DB\Evals\SuiteRuns\DBAgentEvalSuiteRunModel;
use DDD\Domain\AI\Services\Conversations\Quality\AgentQualityService;
use DDD\Domain\AI\Services\Eval\AgentEvalRunEstimateService;
use DDD\Domain\AI\Services\Eval\AgentEvalSuitePlanService;
use DDD\Domain\AI\Services\Eval\AgentEvalSuiteRunAddedColumnsSchemaService;
use DDD\Domain\AI\Services\Eval\AgentEvalSuiteRunJobSchemaService;
use DDD\Domain\AI\Services\Eval\AgentEvalSuiteRunJobsService;
use DDD\Domain\AI\Services\Eval\AgentEvalSuiteRunsService;
use DDD\Domain\Base\Repo\DB\Doctrine\DoctrineEntityRegistry;
use DDD\Domain\Common\Entities\Accounts\Account;
use DDD\Domain\Common\Entities\Roles\Role;
use DDD\Domain\Common\Entities\Roles\Roles;
use DDD\Infrastructure\Base\DateTime\DateTime;
use DDD\Infrastructure\Libs\Config;
use DDD\Infrastructure\Services\AuthService;
use DDD\Infrastructure\Services\DDDService;
use DDD\Presentation\Api\Admin\Quality\Dtos\AdminAgentEvalCaseFollowUpSelectionGetRequestDto;
use DDD\Presentation\Api\Admin\Quality\Dtos\AdminAgentEvalEstimatePostRequestDto;
use DDD\Presentation\Api\Admin\Quality\Dtos\AdminAgentEvalFollowUpSelectionGetRequestDto;
use DDD\Presentation\Api\Admin\Quality\Dtos\AdminAgentEvalRunGetRequestDto;
use DDD\Presentation\Api\Admin\Quality\Dtos\AdminAgentEvalRunPostRequestDto;
use DDD\Tests\Agents\Support\DatabaseTestCase;
use DDD\Tests\Agents\Support\PackageTestDatabaseSchema;
use Symfony\Component\HttpFoundation\Response;

/**
 * The live record of an eval run on both engines: a run row from its start to its close (heartbeat, progress, case
 * rows appended), the run slot held by the UNIQUE column (a second run is refused, a run without the slot is not, a
 * closed run frees it), the claim of an admin run once, the stop of a run not claimed and of a running one, the
 * reaper for a run never claimed and for a lost one, the rows written before the job columns reading as FINISHED, the
 * follow-up of the rest, the code before the DDL of the job columns, and the admin routes.
 */
class AgentEvalSuiteRunJobsDatabaseTest extends DatabaseTestCase
{
    protected ?Account $accountBefore = null;

    protected function setUp(): void
    {
        parent::setUp();
        $this->accountBefore = AuthService::instance()->getAccount();
        $this->getAddedColumnsSchemaService()->forgetProbedSchema();
        $this->authenticateAsSuperadmin();
    }

    protected function onTearDown(): void
    {
        Config::resetSettingOverridesForTest();
        $this->getAddedColumnsSchemaService()->forgetProbedSchema();
        AuthService::instance()->setAccount($this->accountBefore);
    }

    public function testAConsoleRunRowLivesFromItsStartToItsClose(): void
    {
        $agentEvalSuiteRunJobsService = $this->getJobsService();
        $agentEvalRunSelection = AgentEvalRunSelection::fromFilters(['tools'], ['VENDOR.MODEL_A'], ['call']);
        $agentEvalSuiteRun = $agentEvalSuiteRunJobsService->openConsoleRun('app:agent:eval-suite', 'live', 5.0, $agentEvalRunSelection, null, 2, 11);

        $openRow = $this->findStoredRow(DBAgentEvalSuiteRunModel::getTableName(), (int)$agentEvalSuiteRun->id);
        self::assertSame([AgentEvalSuiteRun::STATUS_RUNNING, AgentEvalSuiteRun::ORIGIN_CONSOLE, AgentEvalSuiteRun::DEFAULT_RUN_SLOT, 2], [$openRow['status'], $openRow['origin'], $openRow['activeRunSlot'], (int)$openRow['casesPlanned']]);
        self::assertSame($agentEvalRunSelection->buildSignature(), $openRow['selectionSignature']);
        self::assertNotNull($openRow['heartbeatAt']);
        self::assertNull($openRow['finishedAt']);

        $agentEvalSuiteRunProgress = AgentEvalSuiteRunProgress::newInstance();
        $agentEvalSuiteRunProgress->casesPlanned = 2;
        $agentEvalSuiteRunProgress->casesFinished = 1;
        $agentEvalSuiteRunProgress->costSoFarInUSD = 0.4;
        $queuedCaseRun = AgentEvalRunSelectedCaseRun::forCaseRun('tools', 'catalog.fail', 'VENDOR.MODEL_A', 'call');
        $agentEvalSuiteRunProgress->queuedCaseRuns->add($queuedCaseRun);
        $agentEvalSuiteRunJobsService->writeHeartbeatAndProgress($agentEvalSuiteRun, $agentEvalSuiteRunProgress);
        $passRow = AgentEvalCaseRow::fromArray(['case' => 'catalog.pass', 'suite' => 'tools', 'model' => 'VENDOR.MODEL_A', 'flavor' => 'call', 'passed' => true, 'costUsd' => 0.4]);
        self::assertTrue($this->getSuiteRunsService()->appendCases($agentEvalSuiteRun, AgentEvalCaseRows::fromRows($passRow)));

        DoctrineEntityRegistry::clear();
        $runningRun = $agentEvalSuiteRunJobsService->findRun((int)$agentEvalSuiteRun->id);
        self::assertSame(1, $runningRun?->progress?->casesFinished);
        self::assertSame('catalog.fail', $runningRun?->progress?->queuedCaseRuns->first()?->caseId);
        self::assertSame(['VENDOR.MODEL_A'], $runningRun?->selection?->modelNames);
        self::assertTrue($runningRun->isActive());
        self::assertSame($runningRun->id, $agentEvalSuiteRunJobsService->findActiveRun()?->id);

        $failRow = AgentEvalCaseRow::fromArray(['case' => 'catalog.fail', 'suite' => 'tools', 'model' => 'VENDOR.MODEL_A', 'flavor' => 'call', 'passed' => false, 'costUsd' => 0.1]);
        $this->getSuiteRunsService()->appendCases($runningRun, AgentEvalCaseRows::fromRows($failRow));
        self::assertTrue($this->getSuiteRunsService()->closeSuiteRun(
            $runningRun,
            AgentEvalCaseRows::fromRows($passRow, $failRow),
            AgentEvalSuiteRun::STATUS_FINISHED,
            AgentEvalSuiteRun::END_REASON_COMPLETED,
            AgentEvalStoredRunOptions::fromStoredDocument(['models' => ['VENDOR.MODEL_A']]),
            'run-folder-live'
        ));

        $closedRow = $this->findStoredRow(DBAgentEvalSuiteRunModel::getTableName(), (int)$agentEvalSuiteRun->id);
        self::assertSame([AgentEvalSuiteRun::STATUS_FINISHED, AgentEvalSuiteRun::END_REASON_COMPLETED, null, 'run-folder-live'], [$closedRow['status'], $closedRow['endReason'], $closedRow['activeRunSlot'], $closedRow['logDirectoryName']]);
        self::assertSame([2, 1, 1], [(int)$closedRow['casesTotal'], (int)$closedRow['casesPassed'], (int)$closedRow['casesFailed']]);
        self::assertNotNull($closedRow['finishedAt']);
        self::assertSame(2, $this->countStoredCases((int)$agentEvalSuiteRun->id), 'the case rows were appended once');
        self::assertNull($agentEvalSuiteRunJobsService->findActiveRun());
    }

    public function testTheUniqueRunSlotAdmitsOneRunAtATime(): void
    {
        $agentEvalSuiteRunJobsService = $this->getJobsService();
        $firstRun = $agentEvalSuiteRunJobsService->openConsoleRun('app:agent:eval-suite', 'first', null, null, null, 1, 11);
        try {
            $agentEvalSuiteRunJobsService->openConsoleRun('app:agent:eval-suite', 'second', null, null, null, 1, 12);
            self::fail('the second run of the slot is refused by the UNIQUE column');
        } catch (AgentEvalRunAlreadyRunningException $alreadyRunning) {
            self::assertSame((int)$firstRun->id, $alreadyRunning->evalRunId);
            self::assertSame(AgentEvalSuiteRun::ORIGIN_CONSOLE, $alreadyRunning->origin);
            self::assertSame(11, $alreadyRunning->startedByAccountId);
        }
        $runWithoutSlot = $agentEvalSuiteRunJobsService->openConsoleRun('app:agent:eval-suite', 'beside', null, null, null, 1, 12, false);
        $secondRunWithoutSlot = $agentEvalSuiteRunJobsService->openConsoleRun('app:agent:eval-suite', 'beside', null, null, null, 1, 12, false);
        self::assertNull($this->findStoredRow(DBAgentEvalSuiteRunModel::getTableName(), (int)$runWithoutSlot->id)['activeRunSlot']);
        self::assertNotSame($runWithoutSlot->id, $secondRunWithoutSlot->id, 'many runs without a slot: NULL is never a duplicate');

        self::assertTrue($agentEvalSuiteRunJobsService->abortRun((int)$firstRun->id, AgentEvalSuiteRun::END_REASON_STOPPED_BY_USER, AgentEvalSuiteRun::ACTIVE_STATUSES, AgentEvalSuiteRun::STATUS_STOPPED));
        $nextRun = $agentEvalSuiteRunJobsService->openConsoleRun('app:agent:eval-suite', 'next', null, null, null, 1, 12);
        self::assertSame(AgentEvalSuiteRun::DEFAULT_RUN_SLOT, $this->findStoredRow(DBAgentEvalSuiteRunModel::getTableName(), (int)$nextRun->id)['activeRunSlot']);
    }

    public function testAnAdminRunIsClaimedOnceAndStopsFromPreparingOrRunning(): void
    {
        $agentEvalSuiteRunJobsService = $this->getJobsService();
        $claimedRun = $this->openAdminRun('claimed');
        self::assertTrue($agentEvalSuiteRunJobsService->claimRun((int)$claimedRun->id));
        self::assertFalse($agentEvalSuiteRunJobsService->claimRun((int)$claimedRun->id), 'a redelivery finds the run claimed');
        self::assertFalse($agentEvalSuiteRunJobsService->isStopRequested((int)$claimedRun->id));

        $stoppingRun = $agentEvalSuiteRunJobsService->requestStop($claimedRun, 11);
        self::assertSame(AgentEvalSuiteRun::STATUS_STOPPING, $stoppingRun->status);
        self::assertSame(11, $stoppingRun->stopRequestedByAccountId);
        self::assertNotNull($stoppingRun->stopRequestedAt);
        self::assertSame(AgentEvalSuiteRun::DEFAULT_RUN_SLOT, $stoppingRun->activeRunSlot, 'a stopping run keeps its slot until its process closes it');
        self::assertTrue($agentEvalSuiteRunJobsService->isStopRequested((int)$claimedRun->id));
        self::assertTrue($agentEvalSuiteRunJobsService->abortRun((int)$claimedRun->id, AgentEvalSuiteRun::END_REASON_STOPPED_BY_USER, AgentEvalSuiteRun::ACTIVE_STATUSES, AgentEvalSuiteRun::STATUS_STOPPED));

        $cancelledRun = $agentEvalSuiteRunJobsService->requestStop($this->openAdminRun('cancelled'), 11);
        self::assertSame([AgentEvalSuiteRun::STATUS_STOPPED, AgentEvalSuiteRun::END_REASON_START_CANCELLED, null], [$cancelledRun->status, $cancelledRun->endReason, $cancelledRun->activeRunSlot]);
        self::assertNotNull($cancelledRun->finishedAt);
        self::assertFalse($agentEvalSuiteRunJobsService->claimRun((int)$cancelledRun->id), 'the worker finds nothing to claim');
        $stoppedAgain = $agentEvalSuiteRunJobsService->requestStop($cancelledRun, 12);
        self::assertSame(AgentEvalSuiteRun::END_REASON_START_CANCELLED, $stoppedAgain->endReason, 'an ended run stays as it is');
    }

    public function testTheReaperEndsARunNeverClaimedAndALostRun(): void
    {
        $agentEvalSuiteRunJobsService = $this->getJobsService();
        $unclaimedRun = $this->openAdminRun('unclaimed');
        $this->moveStartAndHeartbeatBack((int)$unclaimedRun->id, $agentEvalSuiteRunJobsService->getStartClaimTimeoutSeconds() + 5);
        self::assertSame(1, $agentEvalSuiteRunJobsService->reapStaleRuns());
        $reapedUnclaimed = $agentEvalSuiteRunJobsService->findRun((int)$unclaimedRun->id);
        self::assertSame([AgentEvalSuiteRun::STATUS_ABORTED, AgentEvalSuiteRun::END_REASON_START_FAILED, null], [$reapedUnclaimed?->status, $reapedUnclaimed?->endReason, $reapedUnclaimed?->activeRunSlot]);

        Config::overrideSettingForTest('AI.evalSuite.unmeasuredCaseCostInUSD', 0.5);
        $lostRun = $agentEvalSuiteRunJobsService->openConsoleRun('app:agent:eval-suite', 'lost', 5.0, null, null, 3, 11);
        $doneRow = AgentEvalCaseRow::fromArray(['case' => 'catalog.pass', 'suite' => 'tools', 'flavor' => 'call', 'passed' => true]);
        $this->getSuiteRunsService()->appendCases($lostRun, AgentEvalCaseRows::fromRows($doneRow));
        $agentEvalSuiteRunProgress = AgentEvalSuiteRunProgress::newInstance();
        $runningCaseRun = AgentEvalRunSelectedCaseRun::forCaseRun('tools', 'catalog.fail', null, 'call');
        $agentEvalSuiteRunProgress->runningCaseRuns->add($runningCaseRun);
        $queuedCaseRun = AgentEvalRunSelectedCaseRun::forCaseRun('tools', 'catalog.retry', null, 'call');
        $agentEvalSuiteRunProgress->queuedCaseRuns->add($queuedCaseRun);
        $agentEvalSuiteRunProgress->runCosts = AgentEvalRunCosts::newInstance();
        $agentEvalSuiteRunProgress->runCosts->agentCostUsd = 0.25;
        $agentEvalSuiteRunJobsService->writeHeartbeatAndProgress($lostRun, $agentEvalSuiteRunProgress);
        self::assertSame(0, $agentEvalSuiteRunJobsService->reapStaleRuns(), 'a fresh heartbeat is no lost run');
        $this->moveStartAndHeartbeatBack((int)$lostRun->id, $agentEvalSuiteRunJobsService->getHeartbeatStaleSeconds() + 5);

        self::assertSame(1, $agentEvalSuiteRunJobsService->reapStaleRuns());

        $reapedLost = $agentEvalSuiteRunJobsService->findRun((int)$lostRun->id);
        self::assertSame([AgentEvalSuiteRun::STATUS_ABORTED, AgentEvalSuiteRun::END_REASON_PROCESS_LOST, null], [$reapedLost?->status, $reapedLost?->endReason, $reapedLost?->activeRunSlot]);
        self::assertSame([3, 1, 1, 1], [$reapedLost->casesTotal, $reapedLost->casesPassed, $reapedLost->casesErrored, $reapedLost->casesNotRun]);
        self::assertEqualsWithDelta(0.75, (float)$reapedLost->totalCostInUSD, 1e-9, 'the cost so far plus the running case charged at the default unit');
        self::assertSame(1, $reapedLost->runCosts?->chargedCases);
        self::assertSame(
            ['catalog.pass' => AgentEvalSuiteCase::VERDICT_PASS, 'catalog.fail' => AgentEvalSuiteCase::VERDICT_ERROR, 'catalog.retry' => AgentEvalSuiteCase::VERDICT_NOT_RUN],
            $this->findStoredVerdictsByCase((int)$lostRun->id)
        );
        self::assertNull($agentEvalSuiteRunJobsService->findActiveRun(), 'the slot is free again');
    }

    public function testTheFirstCloseWinsAndAProcessStillAliveWritesNothingOnItsClosedRun(): void
    {
        $agentEvalSuiteRunJobsService = $this->getJobsService();
        $agentEvalSuiteRunsService = $this->getSuiteRunsService();
        $liveRun = $agentEvalSuiteRunJobsService->openConsoleRun('app:agent:eval-suite', 'reaped', 5.0, null, null, 3, 11);
        $passRow = AgentEvalCaseRow::fromArray(['case' => 'catalog.pass', 'suite' => 'tools', 'flavor' => 'call', 'passed' => true]);
        $agentEvalSuiteRunProgress = AgentEvalSuiteRunProgress::newInstance();
        $runningCaseRun = AgentEvalRunSelectedCaseRun::forCaseRun('tools', 'catalog.fail', null, 'call');
        $agentEvalSuiteRunProgress->runningCaseRuns->add($runningCaseRun);
        $queuedCaseRun = AgentEvalRunSelectedCaseRun::forCaseRun('tools', 'catalog.retry', null, 'call');
        $agentEvalSuiteRunProgress->queuedCaseRuns->add($queuedCaseRun);
        self::assertTrue($agentEvalSuiteRunsService->appendCasesAndProgressWhileRunIsActive($liveRun, AgentEvalCaseRows::fromRows($passRow), $agentEvalSuiteRunProgress));
        self::assertSame(1, $this->countStoredCases((int)$liveRun->id));
        $this->moveStartAndHeartbeatBack((int)$liveRun->id, $agentEvalSuiteRunJobsService->getHeartbeatStaleSeconds() + 5);
        self::assertSame(1, $agentEvalSuiteRunJobsService->reapStaleRuns());

        // the process was only slow: it goes on and tries to store its real rows and its close
        $failRow = AgentEvalCaseRow::fromArray(['case' => 'catalog.fail', 'suite' => 'tools', 'flavor' => 'call', 'passed' => false]);
        $retryRow = AgentEvalCaseRow::fromArray(['case' => 'catalog.retry', 'suite' => 'tools', 'flavor' => 'call', 'passed' => true]);
        self::assertFalse(
            $agentEvalSuiteRunsService->appendCasesAndProgressWhileRunIsActive($liveRun, AgentEvalCaseRows::fromRows($failRow), AgentEvalSuiteRunProgress::newInstance()),
            'a closed row takes no more rows'
        );
        self::assertFalse($agentEvalSuiteRunsService->closeSuiteRun(
            $liveRun,
            AgentEvalCaseRows::fromRows($passRow, $failRow, $retryRow),
            AgentEvalSuiteRun::STATUS_FINISHED,
            AgentEvalSuiteRun::END_REASON_COMPLETED,
            AgentEvalStoredRunOptions::fromStoredDocument([]),
            'run-folder-reaped',
            AgentEvalSuiteRunProgress::newInstance(),
            AgentEvalCaseRows::fromRows($retryRow)
        ), 'the close of the process loses against the reaper\'s');

        $closedRow = $this->findStoredRow(DBAgentEvalSuiteRunModel::getTableName(), (int)$liveRun->id);
        self::assertSame([AgentEvalSuiteRun::STATUS_ABORTED, AgentEvalSuiteRun::END_REASON_PROCESS_LOST, null], [$closedRow['status'], $closedRow['endReason'], $closedRow['logDirectoryName']]);
        self::assertSame([3, 1, 1, 1], [(int)$closedRow['casesTotal'], (int)$closedRow['casesPassed'], (int)$closedRow['casesErrored'], (int)$closedRow['casesNotRun']]);
        self::assertSame(3, $this->countStoredCases((int)$liveRun->id), 'one row per case run: no real row beside the reaper\'s');
        self::assertSame(
            ['catalog.pass' => AgentEvalSuiteCase::VERDICT_PASS, 'catalog.fail' => AgentEvalSuiteCase::VERDICT_ERROR, 'catalog.retry' => AgentEvalSuiteCase::VERDICT_NOT_RUN],
            $this->findStoredVerdictsByCase((int)$liveRun->id)
        );
    }

    public function testAForcedReleaseStoresOnlyTheCaseRunsTheLastWrittenProgressLeftOpen(): void
    {
        $agentEvalSuiteRunJobsService = $this->getJobsService();
        $agentEvalSuiteRunsService = $this->getSuiteRunsService();
        $liveRun = $agentEvalSuiteRunJobsService->openConsoleRun('app:agent:eval-suite', 'released', 5.0, null, null, 2, 11);
        $earlyProgress = AgentEvalSuiteRunProgress::newInstance();
        $runningCaseRun = AgentEvalRunSelectedCaseRun::forCaseRun('tools', 'catalog.pass', null, 'call');
        $earlyProgress->runningCaseRuns->add($runningCaseRun);
        $queuedCaseRun = AgentEvalRunSelectedCaseRun::forCaseRun('tools', 'catalog.retry', null, 'call');
        $earlyProgress->queuedCaseRuns->add($queuedCaseRun);
        self::assertTrue($agentEvalSuiteRunsService->appendCasesAndProgressWhileRunIsActive($liveRun, AgentEvalCaseRows::newInstance(), $earlyProgress));
        DoctrineEntityRegistry::clear();
        $runAsTheOperatorReadIt = $agentEvalSuiteRunJobsService->findRun((int)$liveRun->id);
        self::assertNotNull($runAsTheOperatorReadIt);

        $laterProgress = AgentEvalSuiteRunProgress::newInstance();
        $laterQueuedCaseRun = AgentEvalRunSelectedCaseRun::forCaseRun('tools', 'catalog.retry', null, 'call');
        $laterProgress->queuedCaseRuns->add($laterQueuedCaseRun);
        $passRow = AgentEvalCaseRow::fromArray(['case' => 'catalog.pass', 'suite' => 'tools', 'flavor' => 'call', 'passed' => true]);
        self::assertTrue($agentEvalSuiteRunsService->appendCasesAndProgressWhileRunIsActive($liveRun, AgentEvalCaseRows::fromRows($passRow), $laterProgress));

        $agentEvalSuiteRunJobsService->releaseRunSlot($runAsTheOperatorReadIt, true, 1);

        self::assertSame(
            ['catalog.pass' => AgentEvalSuiteCase::VERDICT_PASS, 'catalog.retry' => AgentEvalSuiteCase::VERDICT_NOT_RUN],
            $this->findStoredVerdictsByCase((int)$liveRun->id)
        );
        self::assertSame(2, $this->countStoredCases((int)$liveRun->id), 'the stored pass gets no ERROR row from the older progress');
        $releasedRun = $agentEvalSuiteRunJobsService->findRun((int)$liveRun->id);
        self::assertSame([AgentEvalSuiteRun::STATUS_ABORTED, AgentEvalSuiteRun::END_REASON_SLOT_RELEASED, 0], [$releasedRun?->status, $releasedRun?->endReason, $releasedRun?->runCosts?->chargedCases]);
    }

    public function testARowWrittenAtTheEndReadsAsFinishedAndTheRestOfAStoppedRunIsItsFollowUp(): void
    {
        $recordedRun = $this->getSuiteRunsService()->recordSuiteRun(
            'app:agent:eval-tools',
            'at the end',
            1_761_658_758,
            AgentEvalStoredRunOptions::fromStoredDocument(['model' => 'VENDOR.MODEL_A']),
            'run-folder-old',
            AgentEvalCaseRows::fromRows(AgentEvalCaseRow::fromArray(['case' => 'catalog.pass', 'passed' => true]))
        );
        self::assertInstanceOf(AgentEvalSuiteRun::class, $recordedRun);
        DoctrineEntityRegistry::clear();
        $readRun = $this->getJobsService()->findRun((int)$recordedRun->id);
        self::assertNull($readRun?->status);
        self::assertSame(AgentEvalSuiteRun::STATUS_FINISHED, $readRun?->getEffectiveStatus());
        self::assertFalse($readRun->isActive());

        $openRun = $this->getJobsService()->openConsoleRun('app:agent:eval-suite', 'open', null, null, null, 3, 11);
        $notRunReason = AgentEvalNotApplicableReason::buildRunStoppedReason('stop requested on the run');
        $this->getSuiteRunsService()->appendCases($openRun, AgentEvalCaseRows::fromRows(
            AgentEvalCaseRow::fromArray(['case' => 'catalog.pass', 'suite' => 'tools', 'model' => null, 'flavor' => 'call', 'passed' => true]),
            AgentEvalCaseRow::buildNotApplicable(['case' => 'catalog.fail', 'suite' => 'tools', 'model' => 'VENDOR.MODEL_A', 'flavor' => 'call'], $notRunReason),
            AgentEvalCaseRow::buildNotApplicable(['case' => 'catalog.retry', 'suite' => 'tools', 'model' => null, 'flavor' => 'call'], $notRunReason)
        ));
        $restSelection = $this->getJobsService()->buildFollowUpSelection($openRun, AgentEvalSuiteRunJobsService::FOLLOW_UP_KIND_REST);
        self::assertSame(2, $restSelection->countCaseRuns());
        self::assertSame(['catalog.fail', 'catalog.retry'], $restSelection->caseIds);
        self::assertSame(['VENDOR.MODEL_A', 'default'], $restSelection->modelNames);

        /** @var AgentQualityService $agentQualityService */
        $agentQualityService = DDDService::instance()->getService(AgentQualityService::class);
        $finishedOnly = $agentQualityService->findEvalRunSummaries(20, 0, true);
        $finishedRunIds = [];
        foreach ($finishedOnly->getElements() as $agentQualityEvalRunSummary) {
            $finishedRunIds[] = $agentQualityEvalRunSummary->evalRunId;
            self::assertSame(AgentEvalSuiteRun::STATUS_FINISHED, $agentQualityEvalRunSummary->status);
        }
        self::assertContains((int)$recordedRun->id, $finishedRunIds);
        self::assertNotContains((int)$openRun->id, $finishedRunIds, 'the newest run of the quality view is a finished one');
    }

    public function testARepeatOfAConsoleRunWithoutSelectionTakesItsCaseRunsAlsoWhenItsCasesCarryNoSuite(): void
    {
        Config::overrideSettingForTest('AI.evalSuite.suites', [
            'tools' => ['folder' => 'var/fixtures/tools', 'kind' => 'toolsCase'],
            'selection' => ['folder' => 'var/fixtures/selection', 'kind' => 'selectionCase'],
        ]);
        $suiteRun = $this->getSuiteRunsService()->recordSuiteRun(
            'app:agent:eval-suite',
            'old suite run',
            1_761_658_758,
            AgentEvalStoredRunOptions::fromStoredDocument(['models' => ['VENDOR.MODEL_A'], 'flavors' => ['judge'], 'suites' => ['tools']]),
            'run-folder-suite',
            AgentEvalCaseRows::fromRows(
                AgentEvalCaseRow::fromArray(['case' => 'catalog.pass', 'suite' => 'tools', 'model' => 'VENDOR.MODEL_A', 'flavor' => 'judge', 'passed' => true]),
                AgentEvalCaseRow::fromArray(['case' => 'catalog.fail', 'model' => 'VENDOR.MODEL_A', 'passed' => false])
            )
        );
        $toolsRun = $this->getSuiteRunsService()->recordSuiteRun(
            'app:agent:eval-tools',
            'old tools run',
            1_761_658_758,
            AgentEvalStoredRunOptions::forSingleModelRun('VENDOR.MODEL_B', 'call', []),
            'run-folder-tools',
            AgentEvalCaseRows::fromRows(
                AgentEvalCaseRow::fromArray(['case' => 'catalog.pass', 'passed' => true]),
                AgentEvalCaseRow::fromArray(['case' => 'catalog.retry', 'passed' => false])
            )
        );
        $unknownCommandRun = $this->getSuiteRunsService()->recordSuiteRun(
            'app:agent:eval-guard',
            'old guard run',
            1_761_658_758,
            AgentEvalStoredRunOptions::forSingleModelRun(null, 'call', []),
            'run-folder-guard',
            AgentEvalCaseRows::fromRows(AgentEvalCaseRow::fromArray(['case' => 'guard.one', 'passed' => true]))
        );
        DoctrineEntityRegistry::clear();

        $suiteRepeat = $this->getJobsService()->buildFollowUpSelection($this->getJobsService()->findRun((int)$suiteRun?->id), AgentEvalSuiteRunJobsService::FOLLOW_UP_KIND_REPEAT);
        self::assertSame(
            ['tools|catalog.fail|VENDOR.MODEL_A|judge', 'tools|catalog.pass|VENDOR.MODEL_A|judge'],
            $suiteRepeat->caseRuns?->getSortedCaseRunKeys(),
            'a stored case without its suite takes the run\'s only suite and flavor'
        );

        $toolsRepeat = $this->getJobsService()->buildFollowUpSelection($this->getJobsService()->findRun((int)$toolsRun?->id), AgentEvalSuiteRunJobsService::FOLLOW_UP_KIND_REPEAT);
        self::assertSame(2, $toolsRepeat->countCaseRuns(), 'the rows of eval-tools carry no suite: the one configured suite of tools cases');
        self::assertSame(['tools'], $toolsRepeat->suites);
        self::assertSame(['VENDOR.MODEL_B'], $toolsRepeat->modelNames);
        self::assertSame(['call'], $toolsRepeat->flavors);
        self::assertSame(['catalog.pass', 'catalog.retry'], $toolsRepeat->caseIds);

        $guardRepeat = $this->getJobsService()->buildFollowUpSelection($this->getJobsService()->findRun((int)$unknownCommandRun?->id), AgentEvalSuiteRunJobsService::FOLLOW_UP_KIND_REPEAT);
        self::assertSame(0, $guardRepeat->countCaseRuns(), 'a command whose cases belong to no suite plans nothing');
    }

    public function testARepeatOfAToolsRunTakesPerCaseTheOneSuiteOfItsKindThatHoldsItsFixtureOrCase(): void
    {
        $this->configureThreeToolsSuites();
        $toolsRun = $this->getSuiteRunsService()->recordSuiteRun(
            'app:agent:eval-tools',
            'tools run of a host with three tools suites',
            1_761_658_758,
            AgentEvalStoredRunOptions::forSingleModelRun('VENDOR.MODEL_B', 'call', []),
            'run-folder-three-suites',
            AgentEvalCaseRows::fromRows(
                AgentEvalCaseRow::fromArray(['case' => 'venues.create', 'fixture' => 'Venues.Authoring', 'passed' => false]),
                AgentEvalCaseRow::fromArray(['case' => 'drive.list', 'fixture' => 'Drive.Renamed', 'passed' => false]),
                AgentEvalCaseRow::fromArray(['case' => 'calendar.list', 'fixture' => 'Calendar.Events', 'passed' => true]),
                AgentEvalCaseRow::fromArray(['case' => 'shared.case', 'fixture' => 'Venues.Authoring', 'passed' => false]),
                AgentEvalCaseRow::fromArray(['case' => 'venues.create', 'passed' => false]),
                AgentEvalCaseRow::fromArray(['case' => 'unknown.case', 'fixture' => 'Unknown.Fixture', 'passed' => false])
            )
        );
        DoctrineEntityRegistry::clear();

        $toolsRepeat = $this->getJobsService()->buildFollowUpSelection($this->getJobsService()->findRun((int)$toolsRun?->id), AgentEvalSuiteRunJobsService::FOLLOW_UP_KIND_REPEAT);
        self::assertSame(
            ['efficiency|calendar.list|VENDOR.MODEL_B|call', 'packageTools|drive.list|VENDOR.MODEL_B|call', 'tools|venues.create|VENDOR.MODEL_B|call'],
            $toolsRepeat->caseRuns?->getSortedCaseRunKeys(),
            'by fixture and case (tools), by case alone (packageTools), by fixture and case (efficiency); a case two suites hold is left out, so is one no suite holds'
        );
        self::assertNull($this->getJobsService()->findFollowUpEmptyReasonCode($this->getJobsService()->findRun((int)$toolsRun?->id), 'REPEAT', $toolsRepeat));

        $controller = new AdminAgentEvalsFixtureController();
        $storedCaseIds = $this->findStoredCaseIds((int)$toolsRun?->id);
        $caseRequest = new AdminAgentEvalCaseFollowUpSelectionGetRequestDto();
        $caseRequest->evalCaseId = $storedCaseIds[1];
        $caseFollowUp = $controller->getAgentEvalCaseFollowUpSelection($caseRequest);
        self::assertSame(1, $caseFollowUp->caseRunCount);
        self::assertSame('packageTools|drive.list|VENDOR.MODEL_B|call', $caseFollowUp->selection->caseRuns?->first()?->getCaseRunKey(), 'one case of the run: its suite decided the same way');
        self::assertNull($caseFollowUp->emptyReasonCode);

        $caseRequest->evalCaseId = $storedCaseIds[3];
        $ambiguousCaseFollowUp = $controller->getAgentEvalCaseFollowUpSelection($caseRequest);
        self::assertSame(0, $ambiguousCaseFollowUp->caseRunCount, 'a case two suites hold names no suite');
        self::assertSame(AgentEvalSuiteRunJobsService::FOLLOW_UP_EMPTY_REASON_CASES_WITHOUT_SUITE, $ambiguousCaseFollowUp->emptyReasonCode);
    }

    public function testAFollowUpThatNamesNoCaseRunSaysWhy(): void
    {
        $this->configureThreeToolsSuites();
        $ambiguousRun = $this->getSuiteRunsService()->recordSuiteRun(
            'app:agent:eval-tools',
            'only ambiguous cases',
            1_761_658_758,
            AgentEvalStoredRunOptions::forSingleModelRun('VENDOR.MODEL_B', 'call', []),
            'run-folder-ambiguous',
            AgentEvalCaseRows::fromRows(
                AgentEvalCaseRow::fromArray(['case' => 'shared.case', 'fixture' => 'Venues.Authoring', 'passed' => false]),
                AgentEvalCaseRow::fromArray(['case' => 'unknown.case', 'passed' => false])
            )
        );
        $emptyRun = $this->getSuiteRunsService()->recordSuiteRun(
            'app:agent:eval-tools',
            'no cases',
            1_761_658_758,
            AgentEvalStoredRunOptions::forSingleModelRun('VENDOR.MODEL_B', 'call', []),
            'run-folder-empty',
            AgentEvalCaseRows::fromRows()
        );
        DoctrineEntityRegistry::clear();
        $controller = new AdminAgentEvalsFixtureController();
        $followUpRequest = new AdminAgentEvalFollowUpSelectionGetRequestDto();

        $followUpRequest->evalRunId = (int)$ambiguousRun?->id;
        $followUpRequest->kind = 'REPEAT';
        $ambiguousRepeat = $controller->getAgentEvalRunFollowUpSelection($followUpRequest);
        self::assertSame(0, $ambiguousRepeat->caseRunCount);
        self::assertSame(AgentEvalSuiteRunJobsService::FOLLOW_UP_EMPTY_REASON_CASES_WITHOUT_SUITE, $ambiguousRepeat->emptyReasonCode);
        self::assertSame(AgentEvalRunRefusalTexts::FOLLOW_UP_CASES_WITHOUT_SUITE_MESSAGE, $ambiguousRepeat->emptyReason);

        $followUpRequest->kind = 'REST';
        $ambiguousRest = $controller->getAgentEvalRunFollowUpSelection($followUpRequest);
        self::assertSame(AgentEvalSuiteRunJobsService::FOLLOW_UP_EMPTY_REASON_NOTHING_LEFT, $ambiguousRest->emptyReasonCode, 'no case run was left unrun');

        $followUpRequest->evalRunId = (int)$emptyRun?->id;
        $followUpRequest->kind = 'REPEAT';
        $emptyRepeat = $controller->getAgentEvalRunFollowUpSelection($followUpRequest);
        self::assertSame(AgentEvalSuiteRunJobsService::FOLLOW_UP_EMPTY_REASON_NO_CASES, $emptyRepeat->emptyReasonCode);
        self::assertSame(AgentEvalRunRefusalTexts::FOLLOW_UP_NO_CASES_MESSAGE, $emptyRepeat->emptyReason);
    }

    /** Three configured suites of tools cases, as a host with tools, package tools and efficiency suites has them. */
    protected function configureThreeToolsSuites(): void
    {
        $fixturesFolder = __DIR__ . '/Fixtures/ThreeToolsSuites';
        Config::overrideSettingForTest('AI.evalSuite.suites', [
            'tools' => ['folder' => $fixturesFolder . '/tools', 'kind' => 'toolsCase'],
            'packageTools' => ['folder' => $fixturesFolder . '/packageTools', 'kind' => 'toolsCase'],
            'efficiency' => ['folder' => $fixturesFolder . '/efficiency', 'kind' => 'toolsCase', 'default' => false],
            'selection' => ['folder' => $fixturesFolder . '/selection', 'kind' => 'selectionCase'],
        ]);
    }

    public function testBeforeTheJobColumnsARunIsRecordedAsBeforeAndTheAdminStartIsRefused(): void
    {
        $this->dropTheJobColumns();
        $this->getAddedColumnsSchemaService()->forgetProbedSchema();
        self::assertFalse($this->getJobsService()->areJobColumnsAvailable());

        $judgeUnavailableRow = AgentEvalCaseRow::buildNotApplicable(['case' => 'catalog.judged'], AgentEvalNotApplicableReason::buildJudgeUnavailableReason('no text twice'));
        $recordedRun = $this->getSuiteRunsService()->recordSuiteRun(
            'app:agent:eval-suite',
            'before the DDL',
            1_761_658_758,
            AgentEvalStoredRunOptions::fromStoredDocument([]),
            null,
            AgentEvalCaseRows::fromRows(AgentEvalCaseRow::fromArray(['case' => 'catalog.pass', 'passed' => true]), $judgeUnavailableRow)
        );
        self::assertInstanceOf(AgentEvalSuiteRun::class, $recordedRun, 'the write leaves the job columns out');
        $storedRunRow = $this->findStoredRow(DBAgentEvalSuiteRunModel::getTableName(), (int)$recordedRun->id);
        self::assertArrayNotHasKey('status', $storedRunRow);
        self::assertSame(1, (int)$storedRunRow['casesNotApplicable'], 'a case without verdict counts as not applicable, as before');
        DoctrineEntityRegistry::clear();
        self::assertSame(AgentEvalSuiteRun::STATUS_FINISHED, $this->getJobsService()->findRun((int)$recordedRun->id)?->getEffectiveStatus());
        self::assertNull($this->getJobsService()->findActiveRun());

        $jobsServiceDouble = new AgentEvalSuiteRunJobsServiceWithoutDispatchDouble();
        try {
            $jobsServiceDouble->startRun(AgentEvalRunSelection::fromFilters(['tools'], [], []), 5.0, 1.0, 11);
            self::fail('no start before the DDL');
        } catch (AgentEvalRunStartRefusedException $startRefused) {
            self::assertSame(AgentEvalRunStartRefusedException::CODE_SCHEMA_MISSING, $startRefused->refusalCode);
        }
    }

    public function testTheAdminRoutesStartWatchStopAndFollowUpARun(): void
    {
        $this->replaceService(AgentEvalSuitePlanService::class, new AgentEvalSuitePlanServiceWithToolsSuiteDouble());
        $jobsServiceDouble = new AgentEvalSuiteRunJobsServiceWithoutDispatchDouble();
        $this->replaceService(AgentEvalSuiteRunJobsService::class, $jobsServiceDouble);
        $this->replaceService(AgentEvalRunEstimateService::class, new AgentEvalRunEstimateServiceWithUsageLogDouble());
        $controller = new AdminAgentEvalsFixtureController();

        $suites = $controller->listAgentEvalSuites();
        self::assertSame('tools', $suites->suites->first()?->suiteName);
        self::assertSame(6, $suites->suites->first()?->caseCount);
        self::assertTrue($suites->environment->jobColumnsAvailable);
        self::assertNull($suites->activeRun);

        $estimateRequest = new AdminAgentEvalEstimatePostRequestDto();
        $estimateRequest->selection = AgentEvalRunSelection::fromFilters(['tools'], [], ['call'], ['catalog.pass', 'catalog.fail']);
        $estimate = $controller->estimateAgentEvalRun($estimateRequest)->estimate;
        self::assertSame(2, $estimate->plannedCaseRuns);
        self::assertTrue($estimate->isStartable());

        $startRequest = new AdminAgentEvalRunPostRequestDto();
        $startRequest->selection = $estimateRequest->selection;
        $startRequest->maxCostInUSD = $estimate->capPresets->first()?->capInUSD;
        $startRequest->confirmedEstimatedCostInUSD = $estimate->costInUSD;
        $startResponse = $controller->startAgentEvalRun($startRequest);
        self::assertSame(Response::HTTP_CREATED, $startResponse->getStatusCode());
        $startedRun = $startResponse->evalRun;
        self::assertSame(AgentEvalSuiteRun::STATUS_PREPARING, $startedRun->status);
        self::assertSame([(int)$startedRun->id], $jobsServiceDouble->dispatchedRunIds);
        self::assertSame(11, $startedRun->startedByAccountId);
        $startedRowJson = json_decode((string)$startResponse->getContent(), true);
        self::assertSame('PREPARING', $startedRowJson['evalRun']['status']);
        self::assertSame(2, $startedRowJson['evalRun']['costEstimate']['plannedCaseRuns']);

        try {
            $controller->startAgentEvalRun($startRequest);
            self::fail('a second start while the first is active');
        } catch (AgentEvalRunAlreadyRunningException $alreadyRunning) {
            self::assertSame((int)$startedRun->id, $alreadyRunning->evalRunId);
            self::assertSame(Response::HTTP_CONFLICT, $alreadyRunning->getCode());
        }
        self::assertSame((int)$startedRun->id, (int)$controller->getActiveAgentEvalRun()->evalRun?->id);

        $runRequest = new AdminAgentEvalRunGetRequestDto();
        $runRequest->evalRunId = (int)$startedRun->id;
        self::assertSame(AgentEvalSuiteRun::STATUS_PREPARING, $controller->getAgentEvalRunProgress($runRequest)->evalRun->status);
        $stoppedRun = $controller->stopAgentEvalRun($runRequest)->evalRun;
        self::assertSame([AgentEvalSuiteRun::STATUS_STOPPED, AgentEvalSuiteRun::END_REASON_START_CANCELLED], [$stoppedRun->status, $stoppedRun->endReason]);
        self::assertNull($controller->getActiveAgentEvalRun()->evalRun);

        $followUpRequest = new AdminAgentEvalFollowUpSelectionGetRequestDto();
        $followUpRequest->evalRunId = (int)$startedRun->id;
        $followUpRequest->kind = 'REPEAT';
        $repeat = $controller->getAgentEvalRunFollowUpSelection($followUpRequest);
        self::assertSame($startRequest->selection->buildSignature(), $repeat->selection->buildSignature());
        self::assertSame((int)$startedRun->id, $repeat->followUpOfEvalRunId);

        $this->getSuiteRunsService()->appendCases($stoppedRun, AgentEvalCaseRows::fromRows(
            AgentEvalCaseRow::fromArray(['case' => 'catalog.fail', 'suite' => 'tools', 'model' => 'VENDOR.MODEL_A', 'flavor' => 'judge', 'passed' => false])
        ));
        $caseRequest = new AdminAgentEvalCaseFollowUpSelectionGetRequestDto();
        $caseRequest->evalCaseId = $this->findStoredCaseIds((int)$startedRun->id)[0];
        $caseFollowUp = $controller->getAgentEvalCaseFollowUpSelection($caseRequest);
        self::assertSame(1, $caseFollowUp->caseRunCount);
        self::assertSame('tools|catalog.fail|VENDOR.MODEL_A|judge', $caseFollowUp->selection->caseRuns?->first()?->getCaseRunKey());
    }

    protected function openAdminRun(string $suiteLabel): AgentEvalSuiteRun
    {
        $startedAt = DateTime::fromTimestamp(time());
        $startedAt->setTimezone(new \DateTimeZone('UTC'));
        $agentEvalSuiteRun = AgentEvalSuiteRun::forStartingRun('app:agent:eval-suite', $suiteLabel, null, $startedAt, AgentEvalSuiteRun::ORIGIN_ADMIN, AgentEvalSuiteRun::STATUS_PREPARING, AgentEvalSuiteRun::DEFAULT_RUN_SLOT, null, 11);
        $agentEvalSuiteRun->applySelectionCapAndEstimate(AgentEvalRunSelection::fromFilters(['tools'], [], ['call']), 5.0, null, 1);
        return $this->getSuiteRunsService()->openSuiteRun($agentEvalSuiteRun);
    }

    protected function moveStartAndHeartbeatBack(int $agentEvalSuiteRunId, int $seconds): void
    {
        $sqlDialect = $this->getSqlDialect();
        $pastMoment = gmdate('Y-m-d H:i:s', time() - $seconds);
        $this->getDatabaseConnection()->executeStatement(
            'UPDATE ' . $sqlDialect->quote(DBAgentEvalSuiteRunModel::getTableName()) . ' SET ' . $sqlDialect->quote('startedAt') . ' = ?, '
            . $sqlDialect->quote('heartbeatAt') . ' = ? WHERE ' . $sqlDialect->quote('id') . ' = ?',
            [$pastMoment, $pastMoment, $agentEvalSuiteRunId]
        );
        DoctrineEntityRegistry::clear();
    }

    protected function countStoredCases(int $agentEvalSuiteRunId): int
    {
        return count($this->findStoredCaseIds($agentEvalSuiteRunId));
    }

    /** @return int[] */
    protected function findStoredCaseIds(int $agentEvalSuiteRunId): array
    {
        $sqlDialect = $this->getSqlDialect();
        return array_map('intval', $this->getDatabaseConnection()->fetchFirstColumn(
            'SELECT ' . $sqlDialect->quote('id') . ' FROM ' . $sqlDialect->quote(DBAgentEvalSuiteCaseModel::getTableName())
            . ' WHERE ' . $sqlDialect->quote('agentEvalSuiteRunId') . ' = ? ORDER BY ' . $sqlDialect->quote('id'),
            [$agentEvalSuiteRunId]
        ));
    }

    /** @return array<string, string> case id => verdict */
    protected function findStoredVerdictsByCase(int $agentEvalSuiteRunId): array
    {
        $sqlDialect = $this->getSqlDialect();
        $verdictsByCase = [];
        foreach ($this->getDatabaseConnection()->fetchAllAssociative(
            'SELECT ' . $sqlDialect->quote('caseId') . ', ' . $sqlDialect->quote('verdict') . ' FROM ' . $sqlDialect->quote(DBAgentEvalSuiteCaseModel::getTableName())
            . ' WHERE ' . $sqlDialect->quote('agentEvalSuiteRunId') . ' = ? ORDER BY ' . $sqlDialect->quote('id'),
            [$agentEvalSuiteRunId]
        ) as $caseRow) {
            $verdictsByCase[(string)$caseRow['caseId']] = (string)$caseRow['verdict'];
        }
        return $verdictsByCase;
    }

    protected function dropTheJobColumns(): void
    {
        $connection = $this->getDatabaseConnection();
        $tableName = (string)DBAgentEvalSuiteRunModel::getTableName();
        if (!$this->isPostgres()) {
            $connection->executeStatement('ALTER TABLE ' . $connection->quoteIdentifier($tableName) . ' DROP INDEX ' . $connection->quoteIdentifier('uniq_activeRunSlot'));
        }
        foreach (AgentEvalSuiteRunJobSchemaService::JOB_COLUMNS as $jobColumn) {
            $connection->executeStatement('ALTER TABLE ' . $connection->quoteIdentifier($tableName) . ' DROP COLUMN ' . $connection->quoteIdentifier($jobColumn));
        }
        PackageTestDatabaseSchema::recreateOnNextUse();
    }

    protected function authenticateAsSuperadmin(): void
    {
        $role = new Role();
        $role->setName(Role::SUPERADMIN);
        $roles = new Roles();
        $roles->add($role);
        $account = new Account();
        $account->id = 11;
        $account->roles = $roles;
        AuthService::instance()->setAccount($account);
    }

    protected function getJobsService(): AgentEvalSuiteRunJobsService
    {
        /** @var AgentEvalSuiteRunJobsService $agentEvalSuiteRunJobsService */
        $agentEvalSuiteRunJobsService = DDDService::instance()->getService(AgentEvalSuiteRunJobsService::class);
        return $agentEvalSuiteRunJobsService;
    }

    protected function getSuiteRunsService(): AgentEvalSuiteRunsService
    {
        /** @var AgentEvalSuiteRunsService $agentEvalSuiteRunsService */
        $agentEvalSuiteRunsService = DDDService::instance()->getService(AgentEvalSuiteRunsService::class);
        return $agentEvalSuiteRunsService;
    }

    protected function getAddedColumnsSchemaService(): AgentEvalSuiteRunAddedColumnsSchemaService
    {
        /** @var AgentEvalSuiteRunAddedColumnsSchemaService $agentEvalSuiteRunAddedColumnsSchemaService */
        $agentEvalSuiteRunAddedColumnsSchemaService = DDDService::instance()->getService(AgentEvalSuiteRunAddedColumnsSchemaService::class);
        return $agentEvalSuiteRunAddedColumnsSchemaService;
    }
}
