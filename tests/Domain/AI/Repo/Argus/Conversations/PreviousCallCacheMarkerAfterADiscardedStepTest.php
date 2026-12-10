<?php

declare(strict_types=1);

namespace DDD\Tests\Agents\Domain\AI\Repo\Argus\Conversations;

use DDD\Domain\AI\Entities\Conversations\Agent\Context\AgentContextSegment;
use DDD\Domain\AI\Entities\Conversations\Agent\Context\AgentContextSegmentType;
use DDD\Domain\AI\Entities\Conversations\Agent\Wire\AgentPreviousReasoningCut;
use DDD\Domain\AI\Entities\Conversations\Agent\Wire\AgentWireConfiguration;
use DDD\Domain\AI\Entities\Conversations\Messages\AIConversationMessage;
use DDD\Domain\AI\Entities\Conversations\Messages\ContextRetentionSettings;
use DDD\Domain\AI\Entities\Conversations\Messages\RunSettings;
use DDD\Domain\AI\Entities\Conversations\Messages\ToolCall;
use DDD\Domain\AI\Repo\Argus\Conversations\ArgusAIAgentConversation;
use DDD\Tests\Agents\Support\UnitTestCase;

/**
 * The previous call's cache marker on the Responses API follows the newest row a model call stamped with its usage, not
 * the newest assistant entry. After a discarded step (a task-plan bounce) the stamped row is the signal row: the
 * discarded call's input ended right before it and that call marked its newest stable entry there, while the newest
 * assistant entry is an older step the discarded call did not mark. A call that keeps the reasoning cut also marks the
 * entry before that cut, which the cut call that set it wrote.
 */
class PreviousCallCacheMarkerAfterADiscardedStepTest extends UnitTestCase
{
    protected int $nextIndexInConversation = 0;

    public function testTheFoldRecordsTheWirePositionOfTheNewestStampedRow(): void
    {
        $rows = [
            $this->ownerTextRow('import the seven sponsors'),
            $this->callRow('findSponsors', 'none found'),
            $this->assistantAnswerRow('Five sponsors are created.'),
            $this->signalRow(AIConversationMessage::SIGNAL_SOURCE_STEP_CONFIRMATION, 'The owner clicked "Run" on step #643.', 0),
            $this->signalRow(AIConversationMessage::SIGNAL_SOURCE_TASK_PLAN_OPEN_BOUNCE, 'Your task plan still has OPEN items.', 120),
        ];
        $egress = $this->buildEgress();

        $wireMessages = $egress->buildOpenAiChatMessagesArray($rows);

        self::assertSame('user', $wireMessages[$egress->previousCallsStampedRowWirePosition]['role']);
        self::assertStringContainsString('OPEN items', (string)json_encode($wireMessages[$egress->previousCallsStampedRowWirePosition]));
    }

    public function testAfterADiscardedStepThePreviousCallsMarkerSitsBeforeTheSignalRow(): void
    {
        $rows = [
            $this->ownerTextRow('import the seven sponsors'),
            $this->callRow('findSponsors', 'none found'),
            $this->assistantAnswerRow('Five sponsors are created.'),
            $this->signalRow(AIConversationMessage::SIGNAL_SOURCE_STEP_CONFIRMATION, 'The owner clicked "Run" on step #643.', 0),
            $this->signalRow(AIConversationMessage::SIGNAL_SOURCE_TASK_PLAN_OPEN_BOUNCE, 'Your task plan still has OPEN items.', 120),
        ];
        $egress = $this->buildEgress();
        $wireMessages = $egress->buildOpenAiChatMessagesArray($rows);
        $stampedRowPosition = $egress->previousCallsStampedRowWirePosition;

        $egress->addPromptCacheBreakpointToPreviousCallsWireMessage($wireMessages);

        self::assertSame(
            [$stampedRowPosition - 1],
            static::findMarkedPositions($wireMessages),
            'the step confirmation right before the bounce: the discarded call\'s newest stable entry'
        );
        self::assertStringContainsString('clicked', (string)json_encode($wireMessages[$stampedRowPosition - 1]));
    }

    public function testWithoutAStampedRowThePreviousCallsMarkerFollowsTheNewestAssistantEntry(): void
    {
        $egress = $this->buildEgress();
        $egress->stableWireMessageCount = 4;
        $wireMessages = [
            ['role' => 'user', 'content' => '0'],
            ['role' => 'tool', 'content' => '1'],
            ['role' => 'assistant', 'content' => '2'],
            ['role' => 'tool', 'content' => '3'],
        ];

        $egress->addPromptCacheBreakpointToPreviousCallsWireMessage($wireMessages);

        self::assertSame([1], static::findMarkedPositions($wireMessages));
    }

    public function testACallThatKeepsTheCutAlsoMarksTheEntryBeforeTheCut(): void
    {
        $egress = $this->buildEgress();
        $agentWireConfiguration = new AgentWireConfiguration();
        $agentWireConfiguration->wireApi = RunSettings::AGENT_WIRE_API_RESPONSES;
        $agentWireConfiguration->skillLoadingStrategy = ContextRetentionSettings::SKILL_LOADING_STRATEGY_CONVERSATION_APPEND;
        $agentWireConfiguration->previousReasoningCarryOver = RunSettings::PREVIOUS_REASONING_CARRY_OVER_CAPPED;
        $egress->agentWireConfiguration = $agentWireConfiguration;
        $egress->lastPreviousReasoningCut = new AgentPreviousReasoningCut();
        $egress->lastSystemSegments = [static::segment(AgentContextSegmentType::BASE_PROMPT, 'persona and rules ')];
        $egress->stableWireMessageCount = 7;
        $egress->previousReasoningAnchorCutWirePosition = 2;
        $egress->previousCallsStampedRowWirePosition = 6;
        $wireMessages = [
            ['role' => 'user', 'content' => '0'],
            ['role' => 'tool', 'content' => '1'],
            ['role' => 'assistant', 'content' => '2'],
            ['role' => 'tool', 'content' => '3'],
            ['role' => 'assistant', 'content' => '4'],
            ['role' => 'tool', 'content' => '5'],
            ['role' => 'assistant', 'content' => '6'],
            ['role' => 'user', 'content' => 'volatile tail'],
        ];

        $withSystemMessage = $egress->addSystemMessageAndPromptCacheMarkers($wireMessages, ArgusAIAgentConversation::PROMPT_CACHE_MARKERS_EXPLICIT_BREAKPOINTS);

        // without the system item: the cut (last text before 2) at 1, the previous call (before 6) and the newest
        // stable entry (before 7) both at 5; the system item shifts every position by one
        self::assertSame([0, 2, 6], static::findMarkedPositions($withSystemMessage), 'system base prompt, before the cut, the previous call');
        self::assertLessThanOrEqual(4, substr_count((string)json_encode($withSystemMessage), 'prompt_cache_breakpoint'));
    }

    protected function buildEgress(): ArgusAIAgentConversation
    {
        /** @var ArgusAIAgentConversation $egress */
        $egress = self::instantiateWithoutConstructor(ArgusAIAgentConversation::class);
        return $egress;
    }

    protected function ownerTextRow(string $text): AIConversationMessage
    {
        /** @var AIConversationMessage $message */
        $message = self::instantiateWithoutConstructor(AIConversationMessage::class);
        $message->messageType = AIConversationMessage::MESSAGE_TEXT;
        $message->role = AIConversationMessage::ROLE_USER;
        $message->authorType = AIConversationMessage::AUTHOR_USER;
        $message->message = $text;
        $message->indexInConversation = $this->nextIndexInConversation++;
        return $message;
    }

    protected function assistantAnswerRow(string $text): AIConversationMessage
    {
        /** @var AIConversationMessage $message */
        $message = self::instantiateWithoutConstructor(AIConversationMessage::class);
        $message->messageType = AIConversationMessage::MESSAGE_TEXT;
        $message->role = AIConversationMessage::ROLE_ASSISTANT;
        $message->authorType = AIConversationMessage::AUTHOR_ASSISTANT;
        $message->message = $text;
        $message->inputTokens = 110;
        $message->indexInConversation = $this->nextIndexInConversation++;
        return $message;
    }

    protected function signalRow(string $signalSource, string $text, int $inputTokens): AIConversationMessage
    {
        /** @var AIConversationMessage $message */
        $message = self::instantiateWithoutConstructor(AIConversationMessage::class);
        $message->messageType = AIConversationMessage::MESSAGE_SIGNAL;
        $message->role = AIConversationMessage::ROLE_SYSTEM;
        $message->authorType = AIConversationMessage::AUTHOR_AGENT;
        $message->signalSource = $signalSource;
        $message->message = $text;
        if ($inputTokens > 0) {
            $message->inputTokens = $inputTokens;
        }
        $message->indexInConversation = $this->nextIndexInConversation++;
        return $message;
    }

    protected function callRow(string $toolName, string $result): AIConversationMessage
    {
        /** @var AIConversationMessage $message */
        $message = self::instantiateWithoutConstructor(AIConversationMessage::class);
        $message->messageType = AIConversationMessage::MESSAGE_TOOL_CALL;
        $message->role = AIConversationMessage::ROLE_ASSISTANT;
        $message->authorType = AIConversationMessage::AUTHOR_ASSISTANT;
        $message->indexInConversation = $this->nextIndexInConversation;
        $message->inputTokens = 100;
        $toolCall = new ToolCall();
        $toolCall->toolCallId = 'call_' . $this->nextIndexInConversation++;
        $toolCall->name = $toolName;
        $toolCall->arguments = [];
        $toolCall->result = $result;
        $toolCall->status = AIConversationMessage::STATUS_COMPLETED;
        $message->toolCall = $toolCall;
        return $message;
    }

    protected static function segment(AgentContextSegmentType $type, string $text): AgentContextSegment
    {
        $agentContextSegment = new AgentContextSegment();
        $agentContextSegment->type = $type;
        $agentContextSegment->text = $text;
        return $agentContextSegment;
    }

    /**
     * @param array<int, array<string, mixed>> $wireMessages
     * @return int[]
     */
    protected static function findMarkedPositions(array $wireMessages): array
    {
        $markedPositions = [];
        foreach ($wireMessages as $position => $wireMessage) {
            if (str_contains((string)json_encode($wireMessage['content'] ?? null), 'prompt_cache_breakpoint')) {
                $markedPositions[] = $position;
            }
        }
        return $markedPositions;
    }
}
