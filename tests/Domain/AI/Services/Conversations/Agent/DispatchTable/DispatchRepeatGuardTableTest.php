<?php

declare(strict_types=1);

namespace DDD\Tests\Agents\Domain\AI\Services\Conversations\Agent\DispatchTable;

use DDD\Domain\AI\Entities\Conversations\Agent\Turns\AgentRepeatedToolCallCheck;
use DDD\Domain\AI\Entities\Conversations\AIConversation;
use DDD\Domain\AI\Entities\Conversations\Messages\AIConversationMessage;
use DDD\Domain\AI\Entities\MCPPackages\ToolDefinition;
use DDD\Domain\AI\Entities\MCPPackages\ToolDefinitions;
use DDD\Infrastructure\Libs\Config;
use DDD\Presentation\Mcp\Services\MCPToolExecutorService;
use DDD\Tests\Agents\Support\UnitTestCase;
use PHPUnit\Framework\Attributes\DataProvider;
use DDD\Domain\AI\Entities\Conversations\Messages\Delegation\DelegationStatusReport;

/**
 * The per-turn repeat guard of {@see \DDD\Domain\AI\Services\Conversations\Agent\AgentToolCallDispatchService::dispatchToolCall()}:
 * the fourth identical call of every meta tool and of a read, a write and a read that keeps the turn's reads reusable is
 * aborted, answered with the corrective, or runs its own branch (the exempt names); the third identical call gets the
 * corrective and a gate refusal before it never counts; a tool that declares it refreshes state is exempt while its
 * identical calls succeed.
 */
class DispatchRepeatGuardTableTest extends UnitTestCase
{
    use DispatchTableFixtures;

    protected const string REPEAT_ABORT = 'Aborted: this exact tool call was repeated without progress.';


    /** A READ that declares it refreshes state; its definition is given by the conversation */
    protected const string STATE_REFRESHING_TOOL = 'readSiteState';

    protected function setUp(): void
    {
        parent::setUp();
        $this->addNeutralToolEffectsToTheCatalog();
    }

    protected function tearDown(): void
    {
        $this->restoreTheEffectCatalog();
        parent::tearDown();
    }

    /**
     * The fourth identical call (three identical calls before it in the turn, no outcome recorded): `abort`, `corrective`
     * (the abort-exempt names), or `branch` (the guard-exempt names run their own branch).
     *
     * @return array<string, array{0: string, 1: string}>
     */
    public static function fourthIdenticalCalls(): array
    {
        return [
            'load_skills: never aborted → corrective' => ['load_skills', 'corrective'],
            'load_tool → abort' => ['load_tool', 'abort'],
            'delegate without threads → abort' => ['delegate', 'abort'],
            'check_delegations: exempt → its branch' => ['check_delegations', 'branch'],
            'update_task_plan: exempt → its branch' => ['update_task_plan', 'branch'],
            'set_task_status: exempt → its branch' => ['set_task_status', 'branch'],
            'get_task_plans → abort' => ['get_task_plans', 'abort'],
            'send_owner_report → abort' => ['send_owner_report', 'abort'],
            'askOwner: never aborted → corrective' => ['askOwner', 'corrective'],
            'wait_for_sub_agents: exempt while it succeeds → its branch' => ['wait_for_sub_agents', 'branch'],
            'message_sub_agent → abort' => ['message_sub_agent', 'abort'],
            'findWidgets: never aborted → corrective' => ['findWidgets', 'corrective'],
            'a reused read → abort' => [self::REUSABLE_READ_TOOL, 'abort'],
            'a write → abort' => [self::WRITE_TOOL, 'abort'],
            'a read that keeps the reads reusable → abort' => [self::READ_KEEPING_READS_REUSABLE_TOOL, 'abort'],
        ];
    }

    #[DataProvider('fourthIdenticalCalls')]
    public function testTheFourthIdenticalCallIsAbortedCorrectedOrRunsItsBranch(string $toolName, string $expectedOutcome): void
    {
        $arguments = ['probe' => 'same'];
        $conversation = $this->conversation();
        foreach (['call-a', 'call-b', 'call-c'] as $earlierToolCallId) {
            $this->appendEarlierCall($conversation, $toolName, $arguments, null, null, $earlierToolCallId);
        }
        $callRow = $this->appendCallRow($conversation, $toolName, $arguments, 'call-current');
        $dispatchService = new DispatchTableDispatchServiceDouble();

        $loopFlags = $this->dispatch($dispatchService, $conversation, $callRow);

        if ($expectedOutcome === 'abort') {
            self::assertCallOutcome($callRow, $loopFlags, self::REPEAT_ABORT, AIConversationMessage::STATUS_FAILED, self::ABORT_ONLY);
            self::assertNothingBehindTheDispatchWasReached($dispatchService);
            return;
        }
        if ($expectedOutcome === 'corrective') {
            self::assertCallOutcome($callRow, $loopFlags, sprintf(AgentRepeatedToolCallCheck::REPEAT_WITHOUT_SUCCESS_CORRECTIVE, $toolName, 4), AIConversationMessage::STATUS_FAILED, self::TOOL_LESS_STEP_ONLY, true);
            self::assertNothingBehindTheDispatchWasReached($dispatchService);
            return;
        }
        self::assertFalse($callRow->toolCall->wasRefusedAsDuplicate, 'an exempt call is not refused');
        self::assertFalse($loopFlags['repeatedToolCallAbort']);
        $planApplications = $dispatchService->planRecordServiceDouble->calls;
        if ($toolName === 'check_delegations') {
            self::assertSame(DelegationStatusReport::NOTHING_TO_REPORT_TEXT, $callRow->toolCall->result);
            self::assertSame([], $planApplications);
        } elseif ($toolName === 'update_task_plan') {
            self::assertSame([['method' => 'applyUpdateTaskPlanCall', 'arguments' => $arguments]], $planApplications);
        } elseif ($toolName === 'set_task_status') {
            self::assertSame([['method' => 'applySetTaskStatusCall', 'arguments' => $arguments]], $planApplications);
        } else {
            self::assertSame('wait_for_sub_agents', $toolName);
            self::assertStringNotContainsString('You have already called', (string)$callRow->toolCall->result);
            self::assertNotSame(self::REPEAT_ABORT, $callRow->toolCall->result);
        }
    }

    /** A conversation whose loaded tools hold {@see STATE_REFRESHING_TOOL}, declared state-refreshing. */
    protected function conversationWithAStateRefreshingTool(): DispatchTableConversation
    {
        $toolDefinition = new ToolDefinition();
        $toolDefinition->name = self::STATE_REFRESHING_TOOL;
        $toolDefinition->refreshesStateOnEveryCall = true;
        $toolDefinitions = new ToolDefinitions();
        $toolDefinitions->add($toolDefinition);
        $conversation = $this->conversation();
        $conversation->stubbedLoadedToolDefinitions = $toolDefinitions;
        return $conversation;
    }

    public function testAStateRefreshingToolIsExemptWhileItsIdenticalCallsSucceed(): void
    {
        $arguments = ['siteId' => 7];
        $conversation = $this->conversationWithAStateRefreshingTool();
        foreach (['call-a', 'call-b', 'call-c'] as $earlierToolCallId) {
            $this->appendEarlierCall($conversation, self::STATE_REFRESHING_TOOL, $arguments, AIConversationMessage::STATUS_COMPLETED, 'state', $earlierToolCallId, true);
        }
        $callRow = $this->appendCallRow($conversation, self::STATE_REFRESHING_TOOL, $arguments, 'call-current');
        $dispatchService = new DispatchTableDispatchServiceDouble();

        $loopFlags = $this->dispatch($dispatchService, $conversation, $callRow);

        self::assertSame([self::STATE_REFRESHING_TOOL], $dispatchService->executedToolNames, 'the fourth call executes');
        self::assertCallOutcome($callRow, $loopFlags, 'result:' . self::STATE_REFRESHING_TOOL, AIConversationMessage::STATUS_COMPLETED, self::NO_LOOP_FLAGS);
    }

    public function testThreeIdenticalFailuresEndTheExemptionOfAStateRefreshingTool(): void
    {
        $arguments = ['siteId' => 7];
        $conversation = $this->conversationWithAStateRefreshingTool();
        foreach (['call-a', 'call-b', 'call-c'] as $earlierToolCallId) {
            $this->appendEarlierCall($conversation, self::STATE_REFRESHING_TOOL, $arguments, AIConversationMessage::STATUS_FAILED, 'no site', $earlierToolCallId, true);
        }
        $callRow = $this->appendCallRow($conversation, self::STATE_REFRESHING_TOOL, $arguments, 'call-current');
        $dispatchService = new DispatchTableDispatchServiceDouble();

        $loopFlags = $this->dispatch($dispatchService, $conversation, $callRow);

        self::assertCallOutcome($callRow, $loopFlags, self::REPEAT_ABORT, AIConversationMessage::STATUS_FAILED, self::ABORT_ONLY);
        self::assertNothingBehindTheDispatchWasReached($dispatchService);
    }

    public function testTheThirdIdenticalCallGetsTheCorrective(): void
    {
        $arguments = ['n' => 1];
        $conversation = $this->conversation();
        $this->appendEarlierCall($conversation, self::PLAIN_TOOL, $arguments, AIConversationMessage::STATUS_COMPLETED, 'x', 'call-a');
        $this->appendEarlierCall($conversation, self::PLAIN_TOOL, $arguments, AIConversationMessage::STATUS_COMPLETED, 'x', 'call-b');
        $callRow = $this->appendCallRow($conversation, self::PLAIN_TOOL, $arguments, 'call-current');
        $dispatchService = new DispatchTableDispatchServiceDouble();

        $loopFlags = $this->dispatch($dispatchService, $conversation, $callRow);

        self::assertCallOutcome($callRow, $loopFlags, sprintf(AgentRepeatedToolCallCheck::REPEAT_AFTER_SUCCESS_CORRECTIVE, self::PLAIN_TOOL, 3), AIConversationMessage::STATUS_FAILED, self::TOOL_LESS_STEP_ONLY, true);
        self::assertNothingBehindTheDispatchWasReached($dispatchService);
    }

    public function testWithoutAnEarlierSuccessTheCorrectiveNeverSaysTheWorkIsDone(): void
    {
        $arguments = ['n' => 1];
        $conversation = $this->conversation();
        $this->appendEarlierCall($conversation, self::PLAIN_TOOL, $arguments, AIConversationMessage::STATUS_FAILED, 'Execution failed: no such page', 'call-a');
        $this->appendEarlierCall($conversation, self::PLAIN_TOOL, $arguments, AIConversationMessage::STATUS_FAILED, 'Execution failed: no such page', 'call-b');
        $callRow = $this->appendCallRow($conversation, self::PLAIN_TOOL, $arguments, 'call-current');
        $dispatchService = new DispatchTableDispatchServiceDouble();

        $loopFlags = $this->dispatch($dispatchService, $conversation, $callRow);

        self::assertCallOutcome($callRow, $loopFlags, sprintf(AgentRepeatedToolCallCheck::REPEAT_WITHOUT_SUCCESS_CORRECTIVE, self::PLAIN_TOOL, 3), AIConversationMessage::STATUS_FAILED, self::TOOL_LESS_STEP_ONLY, true);
        self::assertStringNotContainsString('work IS done', (string)$callRow->toolCall->result);
        self::assertNothingBehindTheDispatchWasReached($dispatchService);
    }

    public function testRetriesAfterTemporaryRefusalsRunAndAreNoIdenticalCalls(): void
    {
        $arguments = ['page' => 3, 'edit' => 'brighter'];
        $conversation = $this->conversation();
        foreach (['call-a', 'call-b', 'call-c'] as $earlierToolCallId) {
            $temporarilyRefusedCallRow = $this->appendEarlierCall($conversation, self::PLAIN_TOOL, $arguments, AIConversationMessage::STATUS_FAILED, "Execution failed for Tool 'probe': a service it needs is busy right now — retry the same call in about 24 s", $earlierToolCallId);
            $temporarilyRefusedCallRow->toolCall->wasRefusedTemporarily = true;
        }
        $callRow = $this->appendCallRow($conversation, self::PLAIN_TOOL, $arguments, 'call-current');
        $dispatchService = new DispatchTableDispatchServiceDouble();

        $loopFlags = $this->dispatch($dispatchService, $conversation, $callRow);

        self::assertSame([self::PLAIN_TOOL], $dispatchService->executedToolNames, 'the retry the refusal asked for runs');
        self::assertCallOutcome($callRow, $loopFlags, 'result:' . self::PLAIN_TOOL, AIConversationMessage::STATUS_COMPLETED, self::NO_LOOP_FLAGS);
    }

    public function testPastTheCapOfTemporaryRefusalsTheCallIsNotRunAndTheModelStopsRetrying(): void
    {
        $arguments = ['page' => 3];
        $conversation = $this->conversation();
        foreach (['call-a', 'call-b', 'call-c', 'call-d'] as $earlierToolCallId) {
            $this->appendTemporarilyRefusedCall($conversation, $arguments, $earlierToolCallId);
        }
        $callRow = $this->appendCallRow($conversation, self::PLAIN_TOOL, $arguments, 'call-current');
        $dispatchService = new DispatchTableDispatchServiceDouble();

        $loopFlags = $this->dispatch($dispatchService, $conversation, $callRow);

        self::assertCallOutcome($callRow, $loopFlags, sprintf(AgentRepeatedToolCallCheck::TEMPORARY_REFUSAL_CAP_REFUSAL, self::PLAIN_TOOL, 4), AIConversationMessage::STATUS_FAILED, self::NO_LOOP_FLAGS, true);
        self::assertStringContainsString('stop retrying it in this turn', (string)$callRow->toolCall->result);
        self::assertStringContainsString('the work is NOT done', (string)$callRow->toolCall->result);
        self::assertFalse($callRow->toolCall->isRefusedTemporarily(), 'the cap is no refusal for now: it counts for the repeat guard');
        self::assertNothingBehindTheDispatchWasReached($dispatchService);
    }

    public function testTheCapOfTemporaryRefusalsIsASetting(): void
    {
        Config::overrideSettingForTest(AgentRepeatedToolCallCheck::MAX_TEMPORARY_REFUSALS_PER_TURN_SETTING, 2);
        try {
            $arguments = ['page' => 3];
            $conversation = $this->conversation();
            $this->appendTemporarilyRefusedCall($conversation, $arguments, 'call-a');
            $this->appendTemporarilyRefusedCall($conversation, $arguments, 'call-b');
            $callRow = $this->appendCallRow($conversation, self::PLAIN_TOOL, $arguments, 'call-current');
            $repeatedCallCheck = AgentRepeatedToolCallCheck::forToolCall($callRow->toolCall, $conversation);

            self::assertSame(2, $repeatedCallCheck->findMaxTemporaryRefusalsPerTurn());
            self::assertTrue($repeatedCallCheck->hasReachedTheTemporaryRefusalCap());
            self::assertTrue($repeatedCallCheck->wouldInterceptBeforeAppend([self::PLAIN_TOOL]), 'never forked past the cap');
        } finally {
            Config::resetSettingOverridesForTest();
        }
    }

    public function testARetryBeforeTheNamedRetryTimeIsRefusedWithTheSecondsLeftAndCounted(): void
    {
        $arguments = ['page' => 3];
        $conversation = $this->conversation();
        $refusedCallRow = $this->appendTemporarilyRefusedCall($conversation, $arguments, 'call-a');
        $refusedCallRow->toolCall->refusalRetryAfterSeconds = 30;
        $refusedCallRow->toolCall->executionStartedAt = date('Y-m-d H:i:s', time() - 2) . '.250';
        $refusedCallRow->toolCall->durationSeconds = 0.4;
        $callRow = $this->appendCallRow($conversation, self::PLAIN_TOOL, $arguments, 'call-current');
        $dispatchService = new DispatchTableDispatchServiceDouble();

        $loopFlags = $this->dispatch($dispatchService, $conversation, $callRow);

        self::assertSame([], $dispatchService->executedToolNames, 'not run before its time');
        self::assertSame(AIConversationMessage::STATUS_FAILED, $callRow->toolCall->status);
        self::assertTrue($callRow->toolCall->isRefusedTemporarily());
        self::assertFalse($loopFlags['repeatedToolCallAbort']);
        self::assertMatchesRegularExpression('/call it again in (2[789]|30) s, not sooner/', (string)$callRow->toolCall->result);
        self::assertStringContainsString(MCPToolExecutorService::TRANSIENT_SERVICE_REFUSAL_MARK, (string)$callRow->toolCall->result, 'no plan note holds it back');
        $nextCallRow = $this->appendCallRow($conversation, self::PLAIN_TOOL, $arguments, 'call-next');
        self::assertSame(2, AgentRepeatedToolCallCheck::forToolCall($nextCallRow->toolCall, $conversation)->countTemporaryRefusalsOfTheSameCallInTurn(), 'the early retry counts toward the cap');
    }

    public function testARetryAfterTheNamedRetryTimeRuns(): void
    {
        $arguments = ['page' => 3];
        $conversation = $this->conversation();
        $refusedCallRow = $this->appendTemporarilyRefusedCall($conversation, $arguments, 'call-a');
        $refusedCallRow->toolCall->refusalRetryAfterSeconds = 10;
        $refusedCallRow->toolCall->executionStartedAt = date('Y-m-d H:i:s', time() - 60) . '.000';
        $refusedCallRow->toolCall->durationSeconds = 0.4;
        $callRow = $this->appendCallRow($conversation, self::PLAIN_TOOL, $arguments, 'call-current');
        $dispatchService = new DispatchTableDispatchServiceDouble();

        $loopFlags = $this->dispatch($dispatchService, $conversation, $callRow);

        self::assertSame([self::PLAIN_TOOL], $dispatchService->executedToolNames);
        self::assertCallOutcome($callRow, $loopFlags, 'result:' . self::PLAIN_TOOL, AIConversationMessage::STATUS_COMPLETED, self::NO_LOOP_FLAGS);
    }

    public function testAGuardedRepeatIsNoFailureOfTheTool(): void
    {
        $arguments = ['n' => 1];
        $conversation = $this->conversation();
        $this->appendEarlierCall($conversation, self::PLAIN_TOOL, $arguments, AIConversationMessage::STATUS_FAILED, 'Execution failed: no such page', 'call-a');
        $guardedRepeatRow = $this->appendEarlierCall($conversation, self::PLAIN_TOOL, $arguments, AIConversationMessage::STATUS_FAILED, 'NOT executed: …', 'call-b');
        $guardedRepeatRow->toolCall->wasRefusedAsDuplicate = true;
        $callRow = $this->appendCallRow($conversation, self::PLAIN_TOOL, $arguments, 'call-current');

        self::assertSame(1, AgentRepeatedToolCallCheck::forToolCall($callRow->toolCall, $conversation)->countIdenticalFailedCallsInTurn());
    }

    /** @param array<string, mixed> $arguments */
    protected function appendTemporarilyRefusedCall(AIConversation $conversation, array $arguments, string $toolCallId): AIConversationMessage
    {
        $refusedCallRow = $this->appendEarlierCall($conversation, self::PLAIN_TOOL, $arguments, AIConversationMessage::STATUS_FAILED, "Execution failed for Tool 'probe': a service it needs is busy right now — retry the same call in about 10 s", $toolCallId);
        $refusedCallRow->toolCall->wasRefusedTemporarily = true;
        return $refusedCallRow;
    }

    public function testAnEarlierCallRefusedByAGateIsNoIdenticalCall(): void
    {
        $arguments = ['n' => 1];
        $conversation = $this->conversation();
        $this->appendEarlierCall($conversation, self::PLAIN_TOOL, $arguments, AIConversationMessage::STATUS_COMPLETED, 'x', 'call-a');
        $gateRefusedCallRow = $this->appendEarlierCall($conversation, self::PLAIN_TOOL, $arguments, AIConversationMessage::STATUS_FAILED, 'gate', 'call-b');
        $gateRefusedCallRow->toolCall->wasRefusedByGate = true;
        $callRow = $this->appendCallRow($conversation, self::PLAIN_TOOL, $arguments, 'call-current');
        $dispatchService = new DispatchTableDispatchServiceDouble();

        $loopFlags = $this->dispatch($dispatchService, $conversation, $callRow);

        self::assertSame([self::PLAIN_TOOL], $dispatchService->executedToolNames);
        self::assertCallOutcome($callRow, $loopFlags, 'result:' . self::PLAIN_TOOL, AIConversationMessage::STATUS_COMPLETED, self::NO_LOOP_FLAGS);
    }
}
