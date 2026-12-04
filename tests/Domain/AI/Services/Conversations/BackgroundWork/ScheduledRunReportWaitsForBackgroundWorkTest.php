<?php

declare(strict_types=1);

namespace DDD\Tests\Agents\Domain\AI\Services\Conversations\BackgroundWork;

use DDD\Domain\AI\Entities\Conversations\Agent\AgentRun;
use DDD\Domain\AI\Entities\Conversations\Agent\Turns\AgentTransientMessageIds;
use DDD\Domain\AI\Entities\Conversations\Agent\Tools\SendOwnerReportTool;
use DDD\Domain\AI\Entities\Conversations\Agent\Turns\AIConversationTurnOptions;
use DDD\Domain\AI\Entities\Conversations\AIConversation;
use DDD\Domain\AI\Entities\Conversations\AIConversationRunState;
use DDD\Domain\AI\Entities\Conversations\BackgroundJobs\AgentBackgroundJob;
use DDD\Domain\AI\Entities\Conversations\BackgroundJobs\AgentBackgroundJobs;
use DDD\Domain\AI\Entities\Conversations\BackgroundJobs\AgentWakingWork;
use DDD\Domain\AI\Entities\Conversations\Messages\AIConversationMessage;
use DDD\Domain\AI\Entities\Conversations\Messages\AIConversationMessages;
use DDD\Domain\AI\Entities\Conversations\Messages\ToolCall;
use DDD\Domain\AI\Entities\Conversations\Schedules\AIConversationSchedule;
use DDD\Domain\AI\Services\Conversations\Agent\AIConversationOwnerReportDeliveryService;
use DDD\Domain\AI\Services\Conversations\BackgroundJobs\AgentWakingWorkService;
use DDD\Infrastructure\Services\DDDService;
use DDD\Tests\Agents\Support\IntegrationTestCase;

/**
 * The report of a scheduled run that waits for its background work, without a database: the refusal of a
 * voluntary `send_owner_report` while a job or a sub-agent still runs (its words, both outcomes, nothing claimed), the
 * count of the calls that attempted the outcome (a refused one does not count, so the closing call of the strand the
 * job's end opened is still owed), and the forced closing step: not while the work runs, owed once it ended.
 */
class ScheduledRunReportWaitsForBackgroundWorkTest extends IntegrationTestCase
{
    protected const int RUN_CONVERSATION_ID = 5401;

    protected ScheduledRunWakingWorkServiceDouble $wakingWorkService;

    protected function setUp(): void
    {
        parent::setUp();
        $this->wakingWorkService = new ScheduledRunWakingWorkServiceDouble();
        $this->replaceService(AgentWakingWorkService::class, $this->wakingWorkService);
    }

    // ------------------------------------------------------------------ the words of the refusal

    public function testTheRefusalNamesTheJobsOrTheSubAgentThatStillRun(): void
    {
        self::assertNull(SendOwnerReportTool::buildRefusalWhileBackgroundWorkRuns(AgentWakingWork::create(false, AgentBackgroundJobs::newInstance())));
        self::assertSame(
            'Not sent: background job #12 still runs. The report goes out with its result: end this turn and wait for the notification.',
            SendOwnerReportTool::buildRefusalWhileBackgroundWorkRuns(static::wakingWork(false, 12))
        );
        self::assertSame(
            'Not sent: background jobs #12, #14 still run. The report goes out with their results: end this turn and wait for the notifications.',
            SendOwnerReportTool::buildRefusalWhileBackgroundWorkRuns(static::wakingWork(false, 12, 14))
        );
        self::assertSame(
            'Not sent: a sub-agent still runs. The report goes out with its result: end this turn and wait for the notification.',
            SendOwnerReportTool::buildRefusalWhileBackgroundWorkRuns(static::wakingWork(true))
        );
        self::assertSame(
            'Not sent: background job #12 and a sub-agent still run. The report goes out with their results: end this turn and wait for the notifications.',
            SendOwnerReportTool::buildRefusalWhileBackgroundWorkRuns(static::wakingWork(true, 12))
        );
    }

    // ------------------------------------------------------------------ the refusal at loop level

    public function testAnOutcomeIsRefusedWhileAJobRunsAndNothingIsClaimed(): void
    {
        $this->wakingWorkService->wakingWork = static::wakingWork(false, 12);
        foreach ([SendOwnerReportTool::OUTCOME_REPORT, SendOwnerReportTool::OUTCOME_NOTHING_TO_REPORT] as $outcome) {
            $conversation = $this->buildEmailRun($this->messagesOfTheSeedTurn());
            $toolCall = static::buildReportCall($outcome, AIConversationMessage::STATUS_PENDING);

            $this->getOwnerReportDeliveryService()->executeOwnerReportSendAtLoopLevel(
                AgentRun::outsideARun(new AIConversationTurnOptions()),
                $conversation,
                $toolCall,
                AgentTransientMessageIds::startingAt(10),
                null,
                false
            );

            self::assertSame(AIConversationMessage::STATUS_FAILED, $toolCall->status, $outcome);
            self::assertSame(
                'Not sent: background job #12 still runs. The report goes out with its result: end this turn and wait for the notification.',
                $toolCall->result,
                $outcome
            );
            self::assertNull($conversation->reportDeliveredAt ?? null, 'nothing claimed: ' . $outcome);
        }
        self::assertSame(['findWakingWork ' . self::RUN_CONVERSATION_ID, 'findWakingWork ' . self::RUN_CONVERSATION_ID], $this->wakingWorkService->questions);
    }

    // ------------------------------------------------------------------ the calls that attempted the outcome

    public function testACallRefusedWhileWorkRanDoesNotCountAsTheRunsAttempt(): void
    {
        $refusedWhileAJobRan = static::buildReportCallRow(SendOwnerReportTool::OUTCOME_REPORT, AIConversationMessage::STATUS_FAILED, 2);
        $refusedWhileAJobRan->toolCall->result = SendOwnerReportTool::buildRefusalWhileBackgroundWorkRuns(static::wakingWork(false, 12));
        $refusedForAnOpenPlanItem = static::buildReportCallRow(SendOwnerReportTool::OUTCOME_REPORT, AIConversationMessage::STATUS_FAILED, 5);
        $refusedForAnOpenPlanItem->toolCall->result = 'Not sent yet: your task plan still has an open item.';

        $onlyTheRefusalWhileTheJobRan = $this->messagesOfTheSeedTurn($refusedWhileAJobRan, static::buildTextRow(AIConversationMessage::ROLE_ASSISTANT, 'The import still runs.', 3));
        self::assertSame(0, SendOwnerReportTool::countCallsOfTurnThatAttemptedTheOutcome($onlyTheRefusalWhileTheJobRan->buildCurrentTurn()));

        $withAnotherRefusal = $this->messagesOfTheSeedTurn($refusedWhileAJobRan, $refusedForAnOpenPlanItem);
        self::assertSame(1, SendOwnerReportTool::countCallsOfTurnThatAttemptedTheOutcome($withAnotherRefusal->buildCurrentTurn()), 'any other refusal is the model\'s own attempt');

        $withASentReport = $this->messagesOfTheSeedTurn($refusedWhileAJobRan, static::buildReportCallRow(SendOwnerReportTool::OUTCOME_NOTHING_TO_REPORT, AIConversationMessage::STATUS_COMPLETED, 6));
        self::assertSame(1, SendOwnerReportTool::countCallsOfTurnThatAttemptedTheOutcome($withASentReport->buildCurrentTurn()));
    }

    // ------------------------------------------------------------------ the forced closing step

    public function testTheClosingStepIsOwedOnlyOnceTheWorkEnded(): void
    {
        // the run's first turn: the job was started, the voluntary report refused, the turn ended with one sentence;
        // the job's end opened the strand (an end starts no turn) and the strand's final text is the report
        $refusedWhileAJobRan = static::buildReportCallRow(SendOwnerReportTool::OUTCOME_REPORT, AIConversationMessage::STATUS_FAILED, 2);
        $refusedWhileAJobRan->toolCall->result = SendOwnerReportTool::buildRefusalWhileBackgroundWorkRuns(static::wakingWork(false, 12));
        $messages = $this->messagesOfTheSeedTurn(
            $refusedWhileAJobRan,
            static::buildTextRow(AIConversationMessage::ROLE_ASSISTANT, 'The import still runs.', 3),
            static::buildSignalRow(AIConversationMessage::SIGNAL_SOURCE_BACKGROUND_JOB_ENDED, 4)
        );
        $conversation = $this->buildEmailRun($messages);
        self::assertFalse($conversation->messages->currentTurnFollowsAnEarlierTurn(), 'the strand belongs to the run\'s first turn');

        $this->wakingWorkService->wakingWork = static::wakingWork(false, 14);
        self::assertFalse($this->getOwnerReportDeliveryService()->owesOwnerReportCallAfterFinalText($conversation, 'Imported 4,210 rows.'), 'another job still runs');

        $this->wakingWorkService->wakingWork = static::wakingWork(false);
        self::assertTrue($this->getOwnerReportDeliveryService()->owesOwnerReportCallAfterFinalText($conversation, 'Imported 4,210 rows.'), 'the last end was read: the closing step is forced');
    }

    public function testAfterTheJobEndedTheForcedReportGoesOutOverTheMailPath(): void
    {
        // the strand the job's end opened: its final text, then the forced closing call bound to that text
        $refusedWhileAJobRan = static::buildReportCallRow(SendOwnerReportTool::OUTCOME_REPORT, AIConversationMessage::STATUS_FAILED, 2);
        $refusedWhileAJobRan->toolCall->result = SendOwnerReportTool::buildRefusalWhileBackgroundWorkRuns(static::wakingWork(false, 12));
        $reportText = static::buildTextRow(AIConversationMessage::ROLE_ASSISTANT, 'Imported 4,210 rows.', 5);
        $reportText->id = 9005;
        $conversation = $this->buildEmailRun($this->messagesOfTheSeedTurn(
            $refusedWhileAJobRan,
            static::buildTextRow(AIConversationMessage::ROLE_ASSISTANT, 'The import still runs.', 3),
            static::buildSignalRow(AIConversationMessage::SIGNAL_SOURCE_BACKGROUND_JOB_ENDED, 4),
            $reportText
        ));
        $this->wakingWorkService->wakingWork = static::wakingWork(false);
        self::assertTrue($this->getOwnerReportDeliveryService()->owesOwnerReportCallAfterFinalText($conversation, 'Imported 4,210 rows.'), 'the closing step is forced');
        $forcedCall = static::buildReportCall(SendOwnerReportTool::OUTCOME_REPORT, AIConversationMessage::STATUS_COMPLETED);
        $forcedCall->ownerReportMessageId = $reportText->id;
        $deliveryService = new OwnerReportDeliveryServiceRecordingTheMailPath();

        $deliveryService->executeOwnerReportSendAtLoopLevel(AgentRun::outsideARun(new AIConversationTurnOptions()), $conversation, $forcedCall, AgentTransientMessageIds::startingAt(10), null, false);

        self::assertSame(['claim ' . self::RUN_CONVERSATION_ID, 'persist 9005', 'mail ' . self::RUN_CONVERSATION_ID . ' async'], $deliveryService->recordedSteps->steps);
        self::assertSame(AIConversationMessage::SIGNAL_SOURCE_OWNER_REPORT, $reportText->signalSource, 'the final text is the report');
        self::assertStringStartsWith('Report visible in chat and queued for email.', (string)$forcedCall->result);
        self::assertSame(AIConversationMessage::STATUS_COMPLETED, $forcedCall->status);
    }

    public function testATextWrittenWhileACallOfTheSameStepRunsInTheBackgroundIsNotBoundAsTheReport(): void
    {
        // send_owner_report was accepted, then a later call of the same step detached into a job
        $acceptedCall = static::buildReportCallRow(SendOwnerReportTool::OUTCOME_REPORT, AIConversationMessage::STATUS_COMPLETED, 2);
        $textBeforeTheResult = static::buildTextRow(AIConversationMessage::ROLE_ASSISTANT, 'The import runs in the background.', 3);
        $textBeforeTheResult->id = 9003;
        $conversation = $this->buildEmailRun($this->messagesOfTheSeedTurn($acceptedCall, $textBeforeTheResult));
        $this->wakingWorkService->wakingWork = static::wakingWork(false, 12);
        $deliveryService = new class extends OwnerReportDeliveryServiceRecordingTheMailPath {
            public function findOwnerReportWithContentForCurrentRun(AIConversation $conversation): ?AIConversationMessage
            {
                return null;
            }
        };

        $deliveryService->deliverOwnerReportWrittenAfterTheCall(AgentRun::outsideARun(new AIConversationTurnOptions()), $conversation, $textBeforeTheResult, null, false);

        self::assertSame([], $deliveryService->recordedSteps->steps, 'nothing claimed, nothing mailed');
        self::assertNull($acceptedCall->toolCall->ownerReportMessageId, 'the call stays pending for the text after the result');
        self::assertContains('hasUnfinishedWorkThatWakes ' . self::RUN_CONVERSATION_ID, $this->wakingWorkService->questions);
    }

    protected function buildEmailRun(AIConversationMessages $messages): AIConversation
    {
        $conversation = new AIConversation();
        $conversation->id = self::RUN_CONVERSATION_ID;
        $conversation->scheduleId = 31;
        $conversation->runState = AIConversationRunState::RUNNING;
        $conversation->reportChannel = AIConversationSchedule::REPORT_CHANNEL_EMAIL;
        $conversation->initiatorType = AIConversation::INITIATOR_TYPE_SCHEDULE;
        $conversation->delegatedFromMessageId = null;
        $conversation->messages = $messages;
        return $conversation;
    }

    protected function messagesOfTheSeedTurn(AIConversationMessage ...$rowsAfterTheSeed): AIConversationMessages
    {
        $messages = new AIConversationMessages();
        $seed = static::buildTextRow(AIConversationMessage::ROLE_USER, 'Import the new orders and report the count.', 0);
        $messages->add($seed);
        $startCall = static::buildReportCallRow(SendOwnerReportTool::OUTCOME_REPORT, AIConversationMessage::STATUS_COMPLETED, 1);
        $startCall->toolCall->name = 'runShell';
        $messages->add($startCall);
        foreach ($rowsAfterTheSeed as $row) {
            $messages->add($row);
        }
        return $messages;
    }

    protected static function buildTextRow(string $role, string $text, int $index): AIConversationMessage
    {
        /** @var AIConversationMessage $message */
        $message = (new \ReflectionClass(AIConversationMessage::class))->newInstanceWithoutConstructor();
        $message->role = $role;
        $message->authorType = $role === AIConversationMessage::ROLE_USER ? AIConversationMessage::AUTHOR_USER : AIConversationMessage::AUTHOR_ASSISTANT;
        $message->messageType = AIConversationMessage::MESSAGE_TEXT;
        $message->message = $text;
        $message->indexInConversation = $index;
        return $message;
    }

    protected static function buildSignalRow(string $signalSource, int $index): AIConversationMessage
    {
        $message = static::buildTextRow(AIConversationMessage::ROLE_SYSTEM, '[SIGNAL] ' . $signalSource, $index);
        $message->authorType = AIConversationMessage::AUTHOR_AGENT;
        $message->messageType = AIConversationMessage::MESSAGE_SIGNAL;
        $message->signalSource = $signalSource;
        return $message;
    }

    protected static function buildReportCallRow(string $outcome, string $status, int $index): AIConversationMessage
    {
        /** @var AIConversationMessage $message */
        $message = (new \ReflectionClass(AIConversationMessage::class))->newInstanceWithoutConstructor();
        $message->role = AIConversationMessage::ROLE_ASSISTANT;
        $message->authorType = AIConversationMessage::AUTHOR_ASSISTANT;
        $message->messageType = AIConversationMessage::MESSAGE_TOOL_CALL;
        $message->message = '';
        $message->indexInConversation = $index;
        $message->toolCall = static::buildReportCall($outcome, $status);
        return $message;
    }

    protected static function buildReportCall(string $outcome, string $status): ToolCall
    {
        $toolCall = new ToolCall();
        $toolCall->toolCallId = 'call-report';
        $toolCall->name = SendOwnerReportTool::NAME;
        $toolCall->arguments = ['outcome' => $outcome, 'subject' => 'Orders imported'];
        $toolCall->status = $status;
        return $toolCall;
    }

    protected static function wakingWork(bool $hasUnfinishedSubAgentRun, int ...$unreportedJobIds): AgentWakingWork
    {
        $unreportedBackgroundJobs = AgentBackgroundJobs::newInstance();
        foreach ($unreportedJobIds as $unreportedJobId) {
            $agentBackgroundJob = AgentBackgroundJob::newInstance();
            $agentBackgroundJob->id = $unreportedJobId;
            $agentBackgroundJob->delivery = AgentBackgroundJob::DELIVERY_RESUME;
            $unreportedBackgroundJobs->add($agentBackgroundJob);
        }
        return AgentWakingWork::create($hasUnfinishedSubAgentRun, $unreportedBackgroundJobs);
    }

    protected function getOwnerReportDeliveryService(): AIConversationOwnerReportDeliveryService
    {
        /** @var AIConversationOwnerReportDeliveryService $aIConversationOwnerReportDeliveryService */
        $aIConversationOwnerReportDeliveryService = DDDService::instance()->getService(AIConversationOwnerReportDeliveryService::class);
        return $aIConversationOwnerReportDeliveryService;
    }
}

