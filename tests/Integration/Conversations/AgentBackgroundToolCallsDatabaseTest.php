<?php

declare(strict_types=1);

namespace DDD\Tests\Agents\Integration\Conversations;

use DDD\Domain\AI\Entities\Conversations\AIConversationRunState;
use DDD\Domain\AI\Entities\Conversations\BackgroundJobs\AgentBackgroundJob;
use DDD\Domain\AI\Entities\Conversations\BackgroundJobs\ToolCalls\AgentBackgroundToolCall;
use DDD\Domain\AI\Entities\Conversations\Messages\AIConversationMessage;
use DDD\Domain\AI\Entities\Conversations\Messages\ToolCall;
use DDD\Domain\AI\Entities\MCPPackages\MCPToolGatePass;
use DDD\Domain\AI\Entities\MCPPackages\ToolResult;
use DDD\Domain\AI\Repo\DB\Conversations\BackgroundJobs\ToolCalls\DBAgentBackgroundToolCallModel;
use DDD\Domain\AI\Repo\DB\Conversations\BackgroundJobs\ToolCalls\DBAgentBackgroundToolCalls;
use DDD\Domain\AI\Repo\DB\Conversations\Messages\DBAIConversationMessageModel;
use DDD\Domain\AI\Services\Conversations\AIConversationRunClaimsService;
use DDD\Domain\AI\Services\Conversations\BackgroundJobs\ToolCalls\AgentToolCallBackgroundJobProviderService;
use DDD\Domain\AI\Services\Conversations\BackgroundJobs\ToolCalls\AgentToolCallBackgroundJobsService;
use DDD\Domain\Base\Repo\DB\DBEntity;
use DDD\Domain\Common\Entities\Accounts\Account;
use DDD\Domain\Common\Entities\Roles\Role;
use DDD\Domain\Common\Entities\Roles\Roles;
use DDD\Infrastructure\Base\DateTime\DateTime;
use DDD\Infrastructure\Services\AuthService;
use DDD\Infrastructure\Services\DDDService;
use DDD\Tests\Agents\Fixtures\BackgroundJobs\AgentBackgroundJobsServiceWithRecordedDispatches;
use DDD\Tests\Agents\Fixtures\BackgroundJobs\AgentToolCallBackgroundJobsServiceOnRecordedJobs;
use ReflectionMethod;
use Throwable;

/**
 * The background tool calls (`tool.call`) on MariaDB and PostgreSQL: every conditional statement of the row — the
 * detach against the stored outcome, the execution claim, the outcome stored once, the result row stamped once, the
 * stop inside the window, the redelivery after a dead worker — the single-statement end of a job the turn answered, the
 * duplicate lookup, the reaper's outcome left lying, the round trip of the stored pass and outcome, and the rights.
 */
class AgentBackgroundToolCallsDatabaseTest extends DelegationTreeDatabaseTestCase
{
    public const int ACCOUNT_ID = 7;
    public const int OTHER_ACCOUNT_ID = 8;
    public const int TOOL_CALL_MESSAGE_ID = 9001;

    protected AgentBackgroundJobsServiceWithRecordedDispatches $agentBackgroundJobsService;

    protected AgentToolCallBackgroundJobsServiceOnRecordedJobs $agentToolCallBackgroundJobsService;

    protected ?Account $accountBefore = null;

    protected function setUp(): void
    {
        parent::setUp();
        $this->accountBefore = AuthService::instance()->getAccount();
        $this->agentBackgroundJobsService = new AgentBackgroundJobsServiceWithRecordedDispatches(new AgentToolCallBackgroundJobProviderService());
        $this->agentToolCallBackgroundJobsService = new AgentToolCallBackgroundJobsServiceOnRecordedJobs($this->agentBackgroundJobsService);
        $this->insertConversationOfThisEnvironment([
            'id' => self::PARENT_CONVERSATION_ID,
            'runState' => AIConversationRunState::RUNNING,
            'runToken' => 'token-of-this-turn',
        ]);
    }

    protected function onTearDown(): void
    {
        AIConversationRunClaimsService::forgetRunTokensClaimedInThisProcess();
        if ($this->accountBefore !== null) {
            AuthService::instance()->setAccount($this->accountBefore);
        }
    }

    public function testTheStoredOutcomeWinsAgainstTheDetachAndTheTurnTakesIt(): void
    {
        $agentBackgroundToolCall = $this->insertToolCallRow($this->insertRunningJob());

        self::assertTrue($this->agentToolCallBackgroundJobsService->storeOutcome($agentBackgroundToolCall, $this->buildOutcome('the text of the document'), $this->now()));
        self::assertFalse($this->agentToolCallBackgroundJobsService->updateDetached($agentBackgroundToolCall, $this->now()), 'the outcome is there: no detach');

        $storedToolCall = $this->findStoredToolCallRow($agentBackgroundToolCall);
        self::assertSame(AgentBackgroundToolCall::DELIVERY_ATTACHED, $storedToolCall->deliveryMode);
        self::assertInstanceOf(ToolCall::class, $storedToolCall->outcomeToolCall);
        self::assertSame('the text of the document', $storedToolCall->outcomeToolCall->result, 'the outcome reads back whole');
        self::assertSame(AIConversationMessage::STATUS_COMPLETED, $storedToolCall->outcomeToolCall->status);
    }

    public function testTheDetachBeforeTheOutcomeHoldsAndTheOutcomeIsStoredOnce(): void
    {
        $agentBackgroundToolCall = $this->insertToolCallRow($this->insertRunningJob());

        self::assertTrue($this->agentToolCallBackgroundJobsService->updateDetached($agentBackgroundToolCall, $this->now()));
        self::assertFalse($this->agentToolCallBackgroundJobsService->updateDetached($agentBackgroundToolCall, $this->now()), 'detached once');
        self::assertTrue($this->agentToolCallBackgroundJobsService->storeOutcome($agentBackgroundToolCall, $this->buildOutcome('first'), $this->now()));
        self::assertFalse($this->agentToolCallBackgroundJobsService->storeOutcome($agentBackgroundToolCall, $this->buildOutcome('second'), $this->now()), 'stored once');

        $storedToolCall = $this->findStoredToolCallRow($agentBackgroundToolCall);
        self::assertSame(AgentBackgroundToolCall::DELIVERY_DETACHED, $storedToolCall->deliveryMode);
        self::assertSame('first', $storedToolCall->outcomeToolCall->result);
    }

    public function testTheExecutionIsClaimedOnceAndNeverAfterAStop(): void
    {
        $claimedToolCall = $this->insertToolCallRow($this->insertRunningJob());
        self::assertTrue($this->agentToolCallBackgroundJobsService->claimExecution($claimedToolCall, $this->now()));
        self::assertFalse($this->agentToolCallBackgroundJobsService->claimExecution($claimedToolCall, $this->now()));

        $stoppedJob = $this->insertRunningJob();
        $stoppedToolCall = $this->insertToolCallRow($stoppedJob);
        self::assertTrue($this->agentToolCallBackgroundJobsService->cancelToolCallOfJob((int)$stoppedJob->id, $this->now()));
        self::assertFalse($this->agentToolCallBackgroundJobsService->cancelToolCallOfJob((int)$stoppedJob->id, $this->now()), 'stopped once');
        self::assertFalse($this->agentToolCallBackgroundJobsService->claimExecution($stoppedToolCall, $this->now()), 'a stopped call never runs');
    }

    public function testAStopInsideTheWindowLeavesTheCallUnrunAndTheTurnAnswersStopped(): void
    {
        $agentBackgroundJob = $this->insertRunningJob();
        $agentBackgroundToolCall = $this->insertToolCallRow($agentBackgroundJob);
        (new AgentToolCallBackgroundJobProviderService())->cancel($agentBackgroundJob);

        $this->agentToolCallBackgroundJobsService->runJobInWorker((int)$agentBackgroundJob->id);

        self::assertSame(0, $this->agentToolCallBackgroundJobsService->executionCount, 'the worker ran nothing');
        $storedToolCall = $this->findStoredToolCallRow($agentBackgroundToolCall);
        self::assertNull($storedToolCall->outcomeToolCall ?? null);
        self::assertNull($storedToolCall->executionStartedAt ?? null);

        $turnToolCall = $this->buildTurnToolCall();
        $toolResult = $this->callWaitInTheDetachWindow($turnToolCall, $agentBackgroundJob, $agentBackgroundToolCall);
        self::assertTrue($toolResult->isError);
        self::assertSame(sprintf(AgentToolCallBackgroundJobsService::STOPPED_IN_WINDOW_ANSWER, (int)$agentBackgroundJob->id), $toolResult->content);
        self::assertSame(AIConversationMessage::STATUS_FAILED, $turnToolCall->status);
    }

    public function testTheOutcomeInsideTheWindowIsTakenAndTheJobEndsReportedInOneStatement(): void
    {
        $agentBackgroundJob = $this->insertRunningJob();
        $agentBackgroundToolCall = $this->insertToolCallRow($agentBackgroundJob);
        $this->agentToolCallBackgroundJobsService->outcomeOfExecution = $this->buildOutcome('page 1 of 3: the contract');

        $this->agentToolCallBackgroundJobsService->runJobInWorker((int)$agentBackgroundJob->id);
        self::assertSame(AgentBackgroundJob::STATE_RUNNING, $this->agentBackgroundJobsService->findJobWithoutCache((int)$agentBackgroundJob->id)->state, 'an attached call is left to the turn');

        $turnToolCall = $this->buildTurnToolCall();
        $toolResult = $this->callWaitInTheDetachWindow($turnToolCall, $agentBackgroundJob, $agentBackgroundToolCall);

        self::assertFalse($toolResult->isError);
        self::assertSame('page 1 of 3: the contract', $toolResult->content);
        self::assertSame('page 1 of 3: the contract', $turnToolCall->result, 'the whole outcome is in the call\'s own row');
        self::assertFalse($turnToolCall->isDetachedToBackgroundJob());
        $storedJob = $this->agentBackgroundJobsService->findJobWithoutCache((int)$agentBackgroundJob->id);
        self::assertSame(AgentBackgroundJob::STATE_SUCCEEDED, $storedJob->state);
        self::assertSame(AgentBackgroundJob::REPORT_KIND_TOOL_RESULT, $storedJob->reportKind);
        self::assertNotNull($storedJob->reportedAt);
        self::assertSame(0, $this->countSignalRows(), 'no notification for a call answered in the window');
        self::assertFalse($this->agentToolCallBackgroundJobsService->endJobAsReportedByTheTurn($storedJob, AgentBackgroundJob::STATE_FAILED), 'ended once');
    }

    public function testADetachedCallEndsItsJobWithTheNotificationAndItsResultRowIsStampedOnce(): void
    {
        $agentBackgroundJob = $this->insertRunningJob();
        $agentBackgroundToolCall = $this->insertToolCallRow($agentBackgroundJob);
        $this->agentToolCallBackgroundJobsService->updateDetached($agentBackgroundToolCall, $this->now());
        $this->agentToolCallBackgroundJobsService->outcomeOfExecution = $this->buildOutcome('all 12 invoices read');

        $this->agentToolCallBackgroundJobsService->runJobInWorker((int)$agentBackgroundJob->id);

        $storedJob = $this->agentBackgroundJobsService->findJobWithoutCache((int)$agentBackgroundJob->id);
        self::assertSame(AgentBackgroundJob::STATE_SUCCEEDED, $storedJob->state);
        self::assertSame(AgentBackgroundJob::REPORT_KIND_NOTIFICATION, $storedJob->reportKind);
        self::assertSame('`readDocuments` finished. Its full result follows as a tool result.', (string)$storedJob->outcome?->text);
        self::assertSame(1, $this->countSignalRows());

        $owedToolCalls = $this->agentToolCallBackgroundJobsService->findToolCallsWithResultOwedAfterNotification(self::PARENT_CONVERSATION_ID);
        self::assertSame([(int)$agentBackgroundToolCall->id], $this->collectIds($owedToolCalls->getElements()));
        $owedToolCall = $owedToolCalls->first();
        self::assertTrue($this->agentToolCallBackgroundJobsService->updateResultAppended($owedToolCall, $this->now()));
        self::assertFalse($this->agentToolCallBackgroundJobsService->updateResultAppended($owedToolCall, $this->now()), 'the result row is written once');
        self::assertTrue($this->agentToolCallBackgroundJobsService->findToolCallsWithResultOwedAfterNotification(self::PARENT_CONVERSATION_ID)->isEmpty());
    }

    public function testARedeliveryWhileTheClaimedCallHasNoOutcomeWritesNoSubstitute(): void
    {
        $agentBackgroundJob = $this->insertRunningJob();
        $agentBackgroundToolCall = $this->insertToolCallRow($agentBackgroundJob);
        $this->agentToolCallBackgroundJobsService->updateDetached($agentBackgroundToolCall, $this->now());
        // the first worker claimed the call; it still runs (or died hard): the redelivery decides nothing (it proves no dead worker)
        $this->agentToolCallBackgroundJobsService->claimExecution($agentBackgroundToolCall, $this->now());

        $this->agentToolCallBackgroundJobsService->runJobInWorker((int)$agentBackgroundJob->id);

        self::assertSame(0, $this->agentToolCallBackgroundJobsService->executionCount, 'the call never runs twice');
        self::assertNull($this->findStoredToolCallRow($agentBackgroundToolCall)->outcomeToolCall ?? null, 'no substitute outcome');
        self::assertSame(AgentBackgroundJob::STATE_RUNNING, $this->agentBackgroundJobsService->findJobWithoutCache((int)$agentBackgroundJob->id)->state, 'the worker or the deadline ends it');
    }

    public function testAPhpFatalInTheBodyStoresTheCrashAsTheOutcomeAndEndsTheJobAtOnce(): void
    {
        $agentBackgroundJob = $this->insertRunningJob();
        $agentBackgroundToolCall = $this->insertToolCallRow($agentBackgroundJob);
        $this->agentToolCallBackgroundJobsService->updateDetached($agentBackgroundToolCall, $this->now());
        $this->agentToolCallBackgroundJobsService->fatalOfTheBody = ['type' => E_ERROR, 'message' => 'Allowed memory size of 134217728 bytes exhausted (tried to allocate 20480 bytes)', 'file' => 'x.php', 'line' => 1];

        try {
            $this->agentToolCallBackgroundJobsService->runJobInWorker((int)$agentBackgroundJob->id);
        } catch (\RuntimeException) {
        }

        $storedJob = $this->agentBackgroundJobsService->findJobWithoutCache((int)$agentBackgroundJob->id);
        self::assertSame(AgentBackgroundJob::STATE_FAILED, $storedJob->state, 'FAILED at once by the shutdown function, not TIMED_OUT at the deadline');
        self::assertSame(
            'FAILED: Tool error: The worker that ran the call crashed (Allowed memory size of 134217728 bytes exhausted (tried to allocate 20480 bytes)). What it changed before may persist; check before you retry.',
            $storedJob->outcome?->text
        );
        self::assertSame(['unknown:readDocuments'], $this->agentToolCallBackgroundJobsService->closedPasses, 'its one audit row');
        self::assertSame(1, $this->countSignalRows(), 'exactly one notification');
    }

    public function testAStoredOutcomeOfADetachedCallWhoseWorkerDiedEndsItsJob(): void
    {
        // the worker stored the outcome and died before it ended the job: the redelivery ends it
        $redeliveredJob = $this->insertRunningJob();
        $redeliveredToolCall = $this->insertToolCallRow($redeliveredJob);
        $this->agentToolCallBackgroundJobsService->updateDetached($redeliveredToolCall, $this->now());
        $this->agentToolCallBackgroundJobsService->claimExecution($redeliveredToolCall, $this->now());
        $this->agentToolCallBackgroundJobsService->storeOutcome($redeliveredToolCall, $this->buildOutcome('all read'), $this->now());

        $this->agentToolCallBackgroundJobsService->runJobInWorker((int)$redeliveredJob->id);

        self::assertSame(AgentBackgroundJob::STATE_SUCCEEDED, $this->agentBackgroundJobsService->findJobWithoutCache((int)$redeliveredJob->id)->state);
        self::assertSame(0, $this->agentToolCallBackgroundJobsService->executionCount);

        // without a redelivery the reaper ends it
        $leftJob = $this->insertRunningJob();
        $leftToolCall = $this->insertToolCallRow($leftJob);
        $this->agentToolCallBackgroundJobsService->updateDetached($leftToolCall, $this->now());
        $this->agentToolCallBackgroundJobsService->claimExecution($leftToolCall, $this->now());
        $this->agentToolCallBackgroundJobsService->storeOutcome($leftToolCall, $this->buildOutcome('all read'), DateTime::fromTimestamp(time() - 120));

        self::assertSame(1, $this->agentToolCallBackgroundJobsService->detachOutcomesLeftLying());
        self::assertSame(AgentBackgroundJob::STATE_SUCCEEDED, $this->agentBackgroundJobsService->findJobWithoutCache((int)$leftJob->id)->state);
        self::assertSame(AgentBackgroundJob::REPORT_KIND_NOTIFICATION, $this->agentBackgroundJobsService->findJobWithoutCache((int)$leftJob->id)->reportKind);
    }

    public function testTheClaimAndTheOutcomeNeedARunningJobAndTheClaimMovesTheDeadline(): void
    {
        // an ended job whose cancel did not reach the row: nothing to claim
        $endedJob = $this->insertRunningJob();
        $endedToolCall = $this->insertToolCallRow($endedJob);
        self::assertTrue($this->agentBackgroundJobsService->claimEndOfJob($endedJob, AgentBackgroundJob::STATE_CANCELLED));
        self::assertFalse($this->agentToolCallBackgroundJobsService->claimExecution($endedToolCall, $this->now()));
        // and an outcome after the end is dropped: no result row is owed
        self::assertFalse($this->agentToolCallBackgroundJobsService->storeOutcome($endedToolCall, $this->buildOutcome('late'), $this->now()));

        // the deadline counts from the claim: the message waited 300 s for a worker
        $waitingJob = $this->insertRunningJob();
        $this->getDatabaseConnection()->executeStatement(
            'UPDATE `' . \DDD\Domain\AI\Repo\DB\Conversations\BackgroundJobs\DBAgentBackgroundJobModel::getTableName() . '` SET `startedAt` = :startedAt, `deadlineAt` = :deadlineAt WHERE `id` = :id',
            ['startedAt' => date('Y-m-d H:i:s', time() - 300), 'deadlineAt' => date('Y-m-d H:i:s', time() + 60), 'id' => (int)$waitingJob->id]
        );
        $waitingJob = $this->agentBackgroundJobsService->findJobWithoutCache((int)$waitingJob->id);
        $this->insertToolCallRow($waitingJob);
        $this->agentToolCallBackgroundJobsService->outcomeOfExecution = null;
        $deadlineBefore = $waitingJob->deadlineAt->getTimestamp();
        $moveDeadline = new ReflectionMethod(AgentToolCallBackgroundJobsService::class, 'moveDeadlineOfJobToTheClaim');
        $moveDeadline->invoke($this->agentToolCallBackgroundJobsService, $waitingJob, $this->now());
        $movedDeadline = $this->agentBackgroundJobsService->findJobWithoutCache((int)$waitingJob->id)->deadlineAt->getTimestamp();
        self::assertGreaterThanOrEqual($deadlineBefore + 295, $movedDeadline, 'claim + the span it was started with (360 s)');
    }

    public function testAStopBeforeTheClaimHandsThePassBackOnceAndADeadlineAfterTheClaimAuditsAnUnknownOutcome(): void
    {
        $unclaimedJob = $this->insertRunningJob();
        $this->insertToolCallRow($unclaimedJob);
        self::assertTrue($this->agentBackgroundJobsService->claimEndOfJob($unclaimedJob, AgentBackgroundJob::STATE_CANCELLED));

        self::assertTrue($this->agentToolCallBackgroundJobsService->cancelToolCallOfJob((int)$unclaimedJob->id, $this->now()));
        self::assertFalse($this->agentToolCallBackgroundJobsService->cancelToolCallOfJob((int)$unclaimedJob->id, $this->now()), 'a second cancel makes no transition');
        // the message arrives after the stop: the worker returns at its first check
        $this->agentToolCallBackgroundJobsService->runJobInWorker((int)$unclaimedJob->id);
        self::assertSame(['released:readDocuments'], $this->agentToolCallBackgroundJobsService->closedPasses, 'handed back exactly once');

        $claimedJob = $this->insertRunningJob();
        $claimedToolCall = $this->insertToolCallRow($claimedJob);
        $this->agentToolCallBackgroundJobsService->claimExecution($claimedToolCall, $this->now());
        self::assertTrue($this->agentBackgroundJobsService->claimEndOfJob($claimedJob, AgentBackgroundJob::STATE_TIMED_OUT));
        $this->agentToolCallBackgroundJobsService->cancelToolCallOfJob((int)$claimedJob->id, $this->now());
        self::assertSame(['released:readDocuments', 'unknown:readDocuments'], $this->agentToolCallBackgroundJobsService->closedPasses);
    }

    public function testTheTurnTakesOverOnlyACallNoWorkerClaimed(): void
    {
        $takeOver = new ReflectionMethod(AgentToolCallBackgroundJobsService::class, 'takeOverUnclaimedCall');
        $unclaimedToolCall = $this->insertToolCallRow($this->insertRunningJob());
        self::assertTrue($takeOver->invoke($this->agentToolCallBackgroundJobsService, $unclaimedToolCall, $this->now()));
        self::assertFalse($this->agentToolCallBackgroundJobsService->claimExecution($unclaimedToolCall, $this->now()), 'no worker claims it afterwards');

        $claimedToolCall = $this->insertToolCallRow($this->insertRunningJob());
        $this->agentToolCallBackgroundJobsService->claimExecution($claimedToolCall, $this->now());
        self::assertFalse($takeOver->invoke($this->agentToolCallBackgroundJobsService, $claimedToolCall, $this->now()), 'a claimed call stays the worker\'s');
        self::assertSame([], $this->agentToolCallBackgroundJobsService->closedPasses, 'the take-over hands nothing back: the turn runs the body with the pass');
    }

    public function testAnAdoptedOutcomeWhoseCallRowTheDeadTurnNeverWroteIsWrittenByTheReaper(): void
    {
        // the turn adopted the outcome in the window (job TOOL_RESULT) and died before it persisted its call row
        $this->insertRow(DBAIConversationMessageModel::getTableName(), [
            'id' => self::TOOL_CALL_MESSAGE_ID,
            'aiConversationId' => self::PARENT_CONVERSATION_ID,
            'indexInConversation' => 3,
            'messageType' => AIConversationMessage::MESSAGE_TOOL_CALL,
            'role' => AIConversationMessage::ROLE_ASSISTANT,
            'authorType' => AIConversationMessage::AUTHOR_ASSISTANT,
            'message' => '',
            'toolCall' => json_encode(['toolCallId' => 'call-1', 'name' => 'readDocuments', 'arguments' => [], 'status' => AIConversationMessage::STATUS_PENDING]),
        ]);
        $agentBackgroundJob = $this->insertRunningJob();
        $agentBackgroundToolCall = $this->insertToolCallRow($agentBackgroundJob);
        $this->agentToolCallBackgroundJobsService->storeOutcome($agentBackgroundToolCall, $this->buildOutcome('all 12 invoices read'), DateTime::fromTimestamp(time() - 120));
        $this->agentToolCallBackgroundJobsService->endJobAsReportedByTheTurn($agentBackgroundJob, AgentBackgroundJob::STATE_SUCCEEDED);

        self::assertSame(1, $this->agentToolCallBackgroundJobsService->detachOutcomesLeftLying());
        self::assertSame(0, $this->agentToolCallBackgroundJobsService->detachOutcomesLeftLying(), 'an answered row is left alone');

        $storedToolCall = json_decode((string)$this->getDatabaseConnection()->fetchOne(
            'SELECT `toolCall` FROM `' . DBAIConversationMessageModel::getTableName() . '` WHERE `id` = :id',
            ['id' => self::TOOL_CALL_MESSAGE_ID]
        ), true);
        self::assertSame(AIConversationMessage::STATUS_COMPLETED, $storedToolCall['status'] ?? null);
        self::assertSame('all 12 invoices read', $storedToolCall['result'] ?? null);
    }

    public function testTheDeadlineOfACallWhoseTurnDiedInTheWindowAnswersItsPendingCallRow(): void
    {
        // the turn died inside the window, the call never stored an outcome, its job ends at the deadline (unchecked a)
        $this->insertPendingCallMessageRow();
        $agentBackgroundJob = $this->insertRunningJob();
        $agentBackgroundToolCall = $this->insertToolCallRow($agentBackgroundJob);
        $this->agentToolCallBackgroundJobsService->claimExecution($agentBackgroundToolCall, $this->now());
        $this->getDatabaseConnection()->executeStatement(
            'UPDATE `' . \DDD\Domain\AI\Repo\DB\Conversations\BackgroundJobs\DBAgentBackgroundJobModel::getTableName() . '` SET `deadlineAt` = :deadlineAt WHERE `id` = :id',
            ['deadlineAt' => date('Y-m-d H:i:s', time() - 5), 'id' => (int)$agentBackgroundJob->id]
        );

        self::assertSame(1, $this->agentBackgroundJobsService->endJobsPastDeadline());

        self::assertSame(AgentBackgroundJob::STATE_TIMED_OUT, $this->agentBackgroundJobsService->findJobWithoutCache((int)$agentBackgroundJob->id)->state);
        $storedToolCall = json_decode((string)$this->getDatabaseConnection()->fetchOne(
            'SELECT `toolCall` FROM `' . DBAIConversationMessageModel::getTableName() . '` WHERE `id` = :id',
            ['id' => self::TOOL_CALL_MESSAGE_ID]
        ), true);
        self::assertSame(AIConversationMessage::STATUS_COMPLETED, $storedToolCall['status'] ?? null, 'no longer PENDING');
    }

    protected function insertPendingCallMessageRow(): void
    {
        $this->insertRow(DBAIConversationMessageModel::getTableName(), [
            'id' => self::TOOL_CALL_MESSAGE_ID,
            'aiConversationId' => self::PARENT_CONVERSATION_ID,
            'indexInConversation' => 3,
            'messageType' => AIConversationMessage::MESSAGE_TOOL_CALL,
            'role' => AIConversationMessage::ROLE_ASSISTANT,
            'authorType' => AIConversationMessage::AUTHOR_ASSISTANT,
            'message' => '',
            'toolCall' => json_encode(['toolCallId' => 'call-1', 'name' => 'readDocuments', 'arguments' => [], 'status' => AIConversationMessage::STATUS_PENDING]),
        ]);
    }

    public function testTheDeadlinePassEndsADetachedCallWithAStoredOutcomeByThatOutcome(): void
    {
        // the outcome is stored, the end was not written, the deadline passed: SUCCEEDED, not TIMED_OUT
        $agentBackgroundJob = $this->insertRunningJob();
        $agentBackgroundToolCall = $this->insertToolCallRow($agentBackgroundJob);
        $this->agentToolCallBackgroundJobsService->updateDetached($agentBackgroundToolCall, $this->now());
        $this->agentToolCallBackgroundJobsService->storeOutcome($agentBackgroundToolCall, $this->buildOutcome('all read'), $this->now());
        $this->getDatabaseConnection()->executeStatement(
            'UPDATE `' . \DDD\Domain\AI\Repo\DB\Conversations\BackgroundJobs\DBAgentBackgroundJobModel::getTableName() . '` SET `deadlineAt` = :deadlineAt WHERE `id` = :id',
            ['deadlineAt' => date('Y-m-d H:i:s', time() - 5), 'id' => (int)$agentBackgroundJob->id]
        );

        self::assertSame(1, $this->agentBackgroundJobsService->endJobsPastDeadline());

        self::assertSame(AgentBackgroundJob::STATE_SUCCEEDED, $this->agentBackgroundJobsService->findJobWithoutCache((int)$agentBackgroundJob->id)->state);
    }

    public function testTheSameCallWhileItsJobRunsFindsTheRunningJob(): void
    {
        $agentBackgroundJob = $this->insertRunningJob();
        $this->insertToolCallRow($agentBackgroundJob, ['argumentsHash' => md5('{"paths":["/a.pdf"]}')]);

        self::assertSame((int)$agentBackgroundJob->id, $this->agentToolCallBackgroundJobsService->findUnreportedJobIdOfTheSameCall(self::PARENT_CONVERSATION_ID, 'readDocuments', md5('{"paths":["/a.pdf"]}')));
        self::assertNull($this->agentToolCallBackgroundJobsService->findUnreportedJobIdOfTheSameCall(self::PARENT_CONVERSATION_ID, 'readDocuments', md5('{"paths":["/b.pdf"]}')));
        self::assertNull($this->agentToolCallBackgroundJobsService->findUnreportedJobIdOfTheSameCall(self::PARENT_CONVERSATION_ID, 'readDocument', md5('{"paths":["/a.pdf"]}')));

        $this->agentToolCallBackgroundJobsService->endJobAsReportedByTheTurn($agentBackgroundJob, AgentBackgroundJob::STATE_SUCCEEDED);
        self::assertNull($this->agentToolCallBackgroundJobsService->findUnreportedJobIdOfTheSameCall(self::PARENT_CONVERSATION_ID, 'readDocuments', md5('{"paths":["/a.pdf"]}')), 'a reported job runs no more');
    }

    public function testTheReaperReportsAnOutcomeADeadTurnLeftLying(): void
    {
        $leftJob = $this->insertRunningJob();
        $leftToolCall = $this->insertToolCallRow($leftJob);
        $this->agentToolCallBackgroundJobsService->storeOutcome($leftToolCall, $this->buildOutcome('done'), DateTime::fromTimestamp(time() - 120));
        $freshJob = $this->insertRunningJob();
        $freshToolCall = $this->insertToolCallRow($freshJob);
        $this->agentToolCallBackgroundJobsService->storeOutcome($freshToolCall, $this->buildOutcome('done'), $this->now());

        self::assertSame(1, $this->agentToolCallBackgroundJobsService->detachOutcomesLeftLying());
        self::assertSame(0, $this->agentToolCallBackgroundJobsService->detachOutcomesLeftLying(), 'reported once');

        self::assertSame(AgentBackgroundToolCall::DELIVERY_DETACHED, $this->findStoredToolCallRow($leftToolCall)->deliveryMode);
        self::assertSame(AgentBackgroundJob::REPORT_KIND_NOTIFICATION, $this->agentBackgroundJobsService->findJobWithoutCache((int)$leftJob->id)->reportKind);
        self::assertSame(AgentBackgroundToolCall::DELIVERY_ATTACHED, $this->findStoredToolCallRow($freshToolCall)->deliveryMode, 'a fresh outcome is still the turn\'s');
        self::assertSame(AgentBackgroundJob::STATE_RUNNING, $this->agentBackgroundJobsService->findJobWithoutCache((int)$freshJob->id)->state);
    }

    public function testTheStoredPassReadsBack(): void
    {
        $agentBackgroundToolCall = $this->insertToolCallRow($this->insertRunningJob());

        $storedPass = $this->findStoredToolCallRow($agentBackgroundToolCall)->gatePass;

        self::assertInstanceOf(MCPToolGatePass::class, $storedPass);
        self::assertSame('Some\\Package', $storedPass->toolPackageClass);
        self::assertSame(['paths' => ['/a.pdf']], $storedPass->gatedArguments);
        self::assertFalse($storedPass->holdsUntrustedReadConsentReservation(), 'the in-process consent never travels');
    }

    public function testTheTableIsReadByItsAccountAndNothingIsCreatedWithTheRightsOn(): void
    {
        $ownToolCall = $this->insertToolCallRow($this->insertRunningJob());
        $this->insertToolCallRow($this->insertRunningJob(['accountId' => self::OTHER_ACCOUNT_ID]), ['accountId' => self::OTHER_ACCOUNT_ID]);
        $this->authenticateAsAccount(self::ACCOUNT_ID);
        $rightsBefore = DBEntity::getApplyRightsRestrictions();
        DBEntity::setApplyRightsRestrictions(true);
        try {
            $readableToolCalls = (new DBAgentBackgroundToolCalls())->find(DBAgentBackgroundToolCalls::createQueryBuilder(), false);
            self::assertSame([(int)$ownToolCall->id], $this->collectIds($readableToolCalls?->getElements() ?? []));

            $newToolCall = $this->buildToolCallRow($this->insertRunningJobWithRightsLifted(), []);
            try {
                $newToolCall->insert();
            } catch (Throwable) {
            }
            self::assertSame(2, $this->countToolCallRows(), 'nothing is created with the rights on');
        } finally {
            DBEntity::setApplyRightsRestrictions($rightsBefore);
        }
    }

    // ---- helpers ----

    protected function callWaitInTheDetachWindow(ToolCall $turnToolCall, AgentBackgroundJob $agentBackgroundJob, AgentBackgroundToolCall $agentBackgroundToolCall): ToolResult
    {
        $waitInTheDetachWindow = new ReflectionMethod(AgentToolCallBackgroundJobsService::class, 'waitInTheDetachWindow');
        return $waitInTheDetachWindow->invoke($this->agentToolCallBackgroundJobsService, $turnToolCall, $agentBackgroundJob, $agentBackgroundToolCall, 300, microtime(true));
    }

    protected function buildTurnToolCall(): ToolCall
    {
        $toolCall = new ToolCall();
        $toolCall->toolCallId = 'call-1';
        $toolCall->name = 'readDocuments';
        return $toolCall;
    }

    protected function buildOutcome(string $resultText): ToolCall
    {
        $toolCall = $this->buildTurnToolCall();
        $toolCall->markCompleted();
        $toolCall->result = $resultText;
        return $toolCall;
    }

    protected function now(): DateTime
    {
        return DateTime::fromTimestamp(time());
    }

    /** @param array<string, mixed> $overrides */
    protected function insertRunningJob(array $overrides = []): AgentBackgroundJob
    {
        return $this->insertRunningJobWithRightsLifted($overrides);
    }

    /** @param array<string, mixed> $overrides */
    protected function insertRunningJobWithRightsLifted(array $overrides = []): AgentBackgroundJob
    {
        $now = time();
        $agentBackgroundJob = AgentBackgroundJob::newInstance();
        $values = $overrides + ['accountId' => self::ACCOUNT_ID];
        $agentBackgroundJob->rootConversationId = self::PARENT_CONVERSATION_ID;
        $agentBackgroundJob->startedByConversationId = self::PARENT_CONVERSATION_ID;
        $agentBackgroundJob->toolCallMessageId = self::TOOL_CALL_MESSAGE_ID;
        $agentBackgroundJob->accountId = $values['accountId'];
        $agentBackgroundJob->kind = AgentToolCallBackgroundJobProviderService::KIND;
        $agentBackgroundJob->reference = 'ref-' . uniqid();
        $agentBackgroundJob->label = 'readDocuments';
        $agentBackgroundJob->toolName = 'readDocuments';
        $agentBackgroundJob->state = AgentBackgroundJob::STATE_RUNNING;
        $agentBackgroundJob->delivery = AgentBackgroundJob::DELIVERY_RESUME;
        $agentBackgroundJob->startedAt = DateTime::fromTimestamp($now - 40);
        $agentBackgroundJob->deadlineAt = DateTime::fromTimestamp($now + 360);
        $agentBackgroundJob->nextCheckAt = null;
        $agentBackgroundJob->checkCount = 0;
        $agentBackgroundJob->endedAt = null;
        $agentBackgroundJob->reportedAt = null;
        $agentBackgroundJob->reportKind = null;
        $agentBackgroundJob->outcome = null;
        DDDService::instance()->deactivateEntityRightsRestrictions();
        try {
            $agentBackgroundJob->insert();
        } finally {
            DDDService::instance()->restoreEntityRightsRestrictionsStateSnapshot();
        }
        return $this->agentBackgroundJobsService->findJobWithoutCache((int)$agentBackgroundJob->id);
    }

    /** @param array<string, mixed> $overrides */
    protected function insertToolCallRow(AgentBackgroundJob $agentBackgroundJob, array $overrides = []): AgentBackgroundToolCall
    {
        $agentBackgroundToolCall = $this->buildToolCallRow($agentBackgroundJob, $overrides);
        DDDService::instance()->deactivateEntityRightsRestrictions();
        try {
            $agentBackgroundToolCall->insert();
        } finally {
            DDDService::instance()->restoreEntityRightsRestrictionsStateSnapshot();
        }
        return $this->findStoredToolCallRow($agentBackgroundToolCall);
    }

    /** @param array<string, mixed> $overrides */
    protected function buildToolCallRow(AgentBackgroundJob $agentBackgroundJob, array $overrides): AgentBackgroundToolCall
    {
        $agentBackgroundToolCall = AgentBackgroundToolCall::newInstance();
        $agentBackgroundToolCall->agentBackgroundJobId = (int)$agentBackgroundJob->id;
        $agentBackgroundToolCall->rootConversationId = self::PARENT_CONVERSATION_ID;
        $agentBackgroundToolCall->accountId = $overrides['accountId'] ?? self::ACCOUNT_ID;
        $agentBackgroundToolCall->toolCallMessageId = self::TOOL_CALL_MESSAGE_ID;
        $agentBackgroundToolCall->toolName = 'readDocuments';
        $agentBackgroundToolCall->argumentsHash = $overrides['argumentsHash'] ?? md5('{}');
        $agentBackgroundToolCall->sourceUserMessageId = 9000;
        $agentBackgroundToolCall->loadedCapabilitiesMessageId = 8999;
        $agentBackgroundToolCall->gatePass = MCPToolGatePass::create('Some\\Package', ['paths' => ['/a.pdf']], null, null, null, null);
        $agentBackgroundToolCall->deliveryMode = AgentBackgroundToolCall::DELIVERY_ATTACHED;
        $agentBackgroundToolCall->executionStartedAt = null;
        $agentBackgroundToolCall->detachedAt = null;
        $agentBackgroundToolCall->endedAt = null;
        $agentBackgroundToolCall->cancelledAt = null;
        $agentBackgroundToolCall->outcomeToolCall = null;
        $agentBackgroundToolCall->resultAppendedAt = null;
        $agentBackgroundToolCall->resultMessageId = null;
        return $agentBackgroundToolCall;
    }

    protected function findStoredToolCallRow(AgentBackgroundToolCall $agentBackgroundToolCall): AgentBackgroundToolCall
    {
        $storedToolCall = $this->agentToolCallBackgroundJobsService->findToolCallOfJobWithoutCache((int)$agentBackgroundToolCall->agentBackgroundJobId);
        self::assertNotNull($storedToolCall, 'the row is stored');
        return $storedToolCall;
    }

    protected function countToolCallRows(): int
    {
        return (int)$this->getDatabaseConnection()->fetchOne('SELECT COUNT(*) FROM `' . DBAgentBackgroundToolCallModel::getTableName() . '`');
    }

    protected function countSignalRows(): int
    {
        return (int)$this->getDatabaseConnection()->fetchOne(
            'SELECT COUNT(*) FROM `' . DBAIConversationMessageModel::getTableName() . '` WHERE `aiConversationId` = :conversationId AND `signalSource` = :signalSource',
            ['conversationId' => self::PARENT_CONVERSATION_ID, 'signalSource' => AIConversationMessage::SIGNAL_SOURCE_BACKGROUND_JOB_ENDED]
        );
    }

    /**
     * @param object[] $entities
     * @return int[]
     */
    protected function collectIds(array $entities): array
    {
        $ids = [];
        foreach ($entities as $entity) {
            $ids[] = (int)$entity->id;
        }
        sort($ids);
        return $ids;
    }

    protected function authenticateAsAccount(int $accountId): void
    {
        $role = new Role();
        $role->setName('USER');
        $roles = new Roles();
        $roles->add($role);
        $account = new Account();
        $account->id = $accountId;
        $account->roles = $roles;
        AuthService::instance()->setAccount($account);
    }
}
