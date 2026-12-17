<?php

declare(strict_types=1);

namespace DDD\Tests\Agents\Domain\AI\Services\Conversations\Agent\DispatchTable;

use DDD\Domain\AI\Entities\Conversations\Agent\Tools\ShowOwnerStepTool;
use DDD\Domain\AI\Entities\Conversations\Messages\AIConversationMessage;
use DDD\Domain\AI\Entities\Conversations\StepConfirmations\AgentStepShowAgainOutcome;
use DDD\Tests\Agents\Support\UnitTestCase;

/**
 * The `show_owner_step` branch of {@see \DDD\Domain\AI\Services\Conversations\Agent\AgentToolCallDispatchService::dispatchToolCall()}
 * with the step service replaced: the step number and the call's provenance reach the service, its outcome is the
 * answer; a call without a number and a sub-agent's call are answered before any read; the call never reaches the
 * execution of a tool.
 */
class DispatchShowOwnerStepBranchTest extends UnitTestCase
{
    use DispatchTableFixtures;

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

    public function testTheStepNumberReachesTheServiceAndItsOutcomeIsTheAnswer(): void
    {
        [$dispatchService, $stepConfirmationsService] = $this->dispatchServiceWithSteps();
        $conversation = $this->rootConversation();
        $callRow = $this->appendCallRow($conversation, ShowOwnerStepTool::NAME, ['step' => '#12'], 'call_show');

        $loopFlags = $this->dispatch($dispatchService, $conversation, $callRow);

        self::assertSame(AIConversationMessage::STATUS_COMPLETED, $callRow->toolCall->status);
        self::assertStringStartsWith('Shown again: its widget is in this reply now — step #12', (string)$callRow->toolCall->result);
        self::assertSame(self::NO_LOOP_FLAGS, $loopFlags);
        self::assertCount(1, $stepConfirmationsService->requests);
        [$stepNumber, $callProvenance] = $stepConfirmationsService->requests[0];
        self::assertSame(12, $stepNumber);
        self::assertSame('call_show', $callProvenance->toolCallId, 'the widget is written as this call\'s row');
        self::assertSame(70, $callProvenance->conversationId);
        self::assertSame([], $dispatchService->executedToolNames, 'a meta tool never reaches the execution');

        $stepConfirmationsService->outcome = AgentStepShowAgainOutcome::OUTCOME_NO_SUCH_STEP;
        $unknownRow = $this->appendCallRow($conversation, ShowOwnerStepTool::NAME, ['step' => 13], 'call_show_2');
        $this->dispatch($dispatchService, $conversation, $unknownRow);
        self::assertSame(AIConversationMessage::STATUS_FAILED, $unknownRow->toolCall->status);
        self::assertSame(ShowOwnerStepTool::answerOutcome(AgentStepShowAgainOutcome::forOutcome(AgentStepShowAgainOutcome::OUTCOME_NO_SUCH_STEP, 13))->text, $unknownRow->toolCall->result);
    }

    public function testACallWithoutANumberAndASubAgentsCallAreAnsweredBeforeAnyRead(): void
    {
        [$dispatchService, $stepConfirmationsService] = $this->dispatchServiceWithSteps();
        $conversation = $this->rootConversation();
        $withoutNumberRow = $this->appendCallRow($conversation, ShowOwnerStepTool::NAME, ['step' => 'the mail'], 'call_show');
        $this->dispatch($dispatchService, $conversation, $withoutNumberRow);
        self::assertSame(ShowOwnerStepTool::answerWithoutStepNumber()->text, $withoutNumberRow->toolCall->result);

        $child = $this->rootConversation();
        $child->delegatedFromMessageId = 77;
        $child->rootConversationId = 70;
        $childRow = $this->appendCallRow($child, ShowOwnerStepTool::NAME, ['step' => 12], 'call_show_child');
        $this->dispatch($dispatchService, $child, $childRow);
        self::assertSame(ShowOwnerStepTool::answerInASubAgent()->text, $childRow->toolCall->result);
        self::assertSame([], $stepConfirmationsService->requests, 'nothing was read');
    }

    /** @return array{0: DispatchShowOwnerStepDispatchServiceDouble, 1: DispatchShowOwnerStepStepConfirmationsServiceDouble} */
    protected function dispatchServiceWithSteps(): array
    {
        $stepConfirmationsService = new DispatchShowOwnerStepStepConfirmationsServiceDouble();
        $dispatchService = new DispatchShowOwnerStepDispatchServiceDouble();
        $dispatchService->stepConfirmationsServiceDouble = $stepConfirmationsService;
        return [$dispatchService, $stepConfirmationsService];
    }

    protected function rootConversation(): DispatchTableConversation
    {
        $conversation = $this->conversation();
        $conversation->id = 70;
        return $conversation;
    }
}
