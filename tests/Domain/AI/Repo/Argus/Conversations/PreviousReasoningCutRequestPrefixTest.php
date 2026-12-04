<?php

declare(strict_types=1);

namespace DDD\Tests\Agents\Domain\AI\Repo\Argus\Conversations;

use DDD\Domain\AI\Entities\Conversations\Agent\Context\AgentContextSegment;
use DDD\Domain\AI\Entities\Conversations\Agent\AgentModelInput;
use DDD\Domain\AI\Entities\Conversations\Agent\Context\AgentContextSegmentType;
use DDD\Domain\AI\Entities\Conversations\Agent\Wire\AgentAppendedHistoryInsertion;
use DDD\Domain\AI\Entities\Conversations\Agent\Wire\AgentAppendedHistoryItems;
use DDD\Domain\AI\Entities\Conversations\Agent\Wire\AgentPreviousReasoningCut;
use DDD\Domain\AI\Entities\Conversations\Agent\Wire\AgentWireConfiguration;
use DDD\Domain\AI\Entities\Conversations\Messages\AIConversationMessage;
use DDD\Domain\AI\Entities\Conversations\Messages\ContextRetentionSettings;
use DDD\Domain\AI\Entities\Conversations\Messages\RequestSnapshot;
use DDD\Domain\AI\Entities\Conversations\Messages\RunSettings;
use DDD\Domain\AI\Entities\Conversations\Messages\ToolCall;
use DDD\Domain\AI\Repo\Argus\Conversations\ArgusAIAgentConversation;
use DDD\Domain\AI\Repo\Argus\Conversations\Wire\AgentMessagesRequestComposer;
use DDD\Domain\AI\Repo\Argus\Conversations\Wire\AgentResponsesRequestComposer;
use DDD\Domain\AI\Repo\Argus\Conversations\Wire\AgentWireRequestParameters;
use DDD\Tests\Agents\Support\UnitTestCase;

/**
 * Three calls around a move of the reasoning cut (the cut kept from step 3, the cut call moves it to step 5), composed
 * into the request bodies of both wire APIs: with the cache markers taken out, the cut call repeats the call before it
 * byte for byte up to the earlier cut, and the call after it repeats the cut call byte for byte up to the cut call's
 * last marker — the system parts keep their split, only their markers are left out.
 */
class PreviousReasoningCutRequestPrefixTest extends UnitTestCase
{
    /** @var array<int, array<int, array<string, mixed>>> The wire messages (volatile tail included) of each egress built over rows, by object id. */
    protected array $wireMessagesByEgress = [];

    public function testResponsesRequestsRepeatTheirPrefixAroundACut(): void
    {
        $this->assertPrefixesRepeatAroundACut(RunSettings::AGENT_WIRE_API_RESPONSES, ArgusAIAgentConversation::PROMPT_CACHE_MARKERS_EXPLICIT_BREAKPOINTS, 'input');
    }

    public function testMessagesRequestsRepeatTheirPrefixAroundACut(): void
    {
        $this->assertPrefixesRepeatAroundACut(RunSettings::AGENT_WIRE_API_MESSAGES, ArgusAIAgentConversation::PROMPT_CACHE_MARKERS_ANTHROPIC_CACHE_CONTROL, 'messages');
    }

    protected function assertPrefixesRepeatAroundACut(string $wireApi, string $promptCacheMarkers, string $historyKey): void
    {
        // before: steps 1–5, items from step 3; cut call: steps 1–6, the cut moves to step 5; after: steps 1–7, from 5
        $bodyBeforeTheCut = $this->composeBody($wireApi, $promptCacheMarkers, 5, 3, null);
        $bodyOfTheCutCall = $this->composeBody($wireApi, $promptCacheMarkers, 6, 5, 3);
        $bodyAfterTheCut = $this->composeBody($wireApi, $promptCacheMarkers, 7, 5, null);

        self::assertLessThanOrEqual(4, static::countMarkers($bodyOfTheCutCall));
        $systemOf = static fn (array $body): string => json_encode(static::withoutMarkers($wireApi === RunSettings::AGENT_WIRE_API_MESSAGES ? $body['system'] : $body['input'][0]));
        self::assertSame($systemOf($bodyBeforeTheCut), $systemOf($bodyOfTheCutCall), 'the system parts keep their split and bytes on the cut call');
        self::assertSame($systemOf($bodyOfTheCutCall), $systemOf($bodyAfterTheCut));
        if ($wireApi === RunSettings::AGENT_WIRE_API_RESPONSES) {
            // on this wire a breakpoint is part of the prefix: the system item carries the same markers on every call
            self::assertSame(json_encode($bodyBeforeTheCut['input'][0]), json_encode($bodyOfTheCutCall['input'][0]));
            self::assertSame(json_encode($bodyOfTheCutCall['input'][0]), json_encode($bodyAfterTheCut['input'][0]));
            $systemItem = json_encode($bodyOfTheCutCall['input'][0]);
            self::assertSame(1, substr_count($systemItem, 'prompt_cache_breakpoint'), 'one marker in the system item');
            self::assertStringContainsString('"text":"persona and rules ","prompt_cache_breakpoint"', $systemItem, 'on the base prompt, not on the end');
            self::assertSame(4, static::countMarkers($bodyOfTheCutCall));
            self::assertSame(3, static::countMarkers($bodyAfterTheCut), 'base prompt, stable message, the previous call\'s message');
        }

        // the cut call up to its last marker = the call after it
        $lastMarkerPosition = static::findLastMarkedHistoryPosition($bodyOfTheCutCall[$historyKey]);
        self::assertNotNull($lastMarkerPosition);
        // the cut call marks its newest stable message: the result of its newest step
        $stableEntry = $bodyOfTheCutCall[$historyKey][$lastMarkerPosition];
        self::assertStringContainsString('result 6', json_encode($stableEntry));
        self::assertSame(
            json_encode(static::withoutMarkers(array_slice($bodyOfTheCutCall[$historyKey], 0, $lastMarkerPosition + 1))),
            json_encode(static::withoutMarkers(array_slice($bodyAfterTheCut[$historyKey], 0, $lastMarkerPosition + 1)))
        );

        // the call before the cut up to the earlier cut = the cut call, and the cut call marks the entry right there
        $firstMarkerPosition = static::findFirstMarkedHistoryPosition($bodyOfTheCutCall[$historyKey], $wireApi === RunSettings::AGENT_WIRE_API_RESPONSES ? 1 : 0);
        self::assertNotNull($firstMarkerPosition);
        self::assertSame(
            json_encode(static::withoutMarkers(array_slice($bodyBeforeTheCut[$historyKey], 0, $firstMarkerPosition + 1))),
            json_encode(static::withoutMarkers(array_slice($bodyOfTheCutCall[$historyKey], 0, $firstMarkerPosition + 1)))
        );
        self::assertStringContainsString('result 2', json_encode($bodyOfTheCutCall[$historyKey][$firstMarkerPosition]), 'the marker before the earlier cut sits on the result of step 2');
    }

    /** The request body of one call over `$stepCount` steps, the items from `$itemsFromStep`; a moved cut names its anchor. */
    public function testUnderTheSystemPromptSwapAResponsesCutCallKeepsTheSystemMarkersAndMarksBothCuts(): void
    {
        $bodyOfTheCutCall = $this->composeBody(RunSettings::AGENT_WIRE_API_RESPONSES, ArgusAIAgentConversation::PROMPT_CACHE_MARKERS_EXPLICIT_BREAKPOINTS, 6, 5, 3, ContextRetentionSettings::SKILL_LOADING_STRATEGY_SYSTEM_PROMPT_SWAP);
        $bodyAfterTheCut = $this->composeBody(RunSettings::AGENT_WIRE_API_RESPONSES, ArgusAIAgentConversation::PROMPT_CACHE_MARKERS_EXPLICIT_BREAKPOINTS, 7, 5, null, ContextRetentionSettings::SKILL_LOADING_STRATEGY_SYSTEM_PROMPT_SWAP);

        self::assertSame(1, substr_count(json_encode($bodyOfTheCutCall['input'][0]), 'prompt_cache_breakpoint'), 'the base prompt only, as on every call');
        self::assertSame(json_encode($bodyOfTheCutCall['input'][0]), json_encode($bodyAfterTheCut['input'][0]));
        self::assertSame(4, static::countMarkers($bodyOfTheCutCall), 'base prompt, stable message and the two cut markers');
    }

    public function testResponsesFirstCutReadsTheEntryTheCallThatProducedTheOldestCutStepWrote(): void
    {
        $this->assertTheFirstCutReadsTheEntryOfTheProducingCall(RunSettings::AGENT_WIRE_API_RESPONSES, ArgusAIAgentConversation::PROMPT_CACHE_MARKERS_EXPLICIT_BREAKPOINTS, 'input');
    }

    public function testMessagesFirstCutReadsTheEntryTheCallThatProducedTheOldestCutStepWrote(): void
    {
        $this->assertTheFirstCutReadsTheEntryOfTheProducingCall(RunSettings::AGENT_WIRE_API_MESSAGES, ArgusAIAgentConversation::PROMPT_CACHE_MARKERS_ANTHROPIC_CACHE_CONTROL, 'messages');
    }

    /**
     * The first cut of a conversation (no earlier cut): steps 1–6, the items of the steps from `$oldestStepWithItems`
     * on, the cut moves to step 5. Its first history marker sits on the entry the call that produced the oldest cut
     * step marked last, and both requests are byte-identical up to it (markers taken out; the Responses system item
     * with its markers).
     */
    protected function assertTheFirstCutReadsTheEntryOfTheProducingCall(string $wireApi, string $promptCacheMarkers, string $historyKey): void
    {
        $historyStartPosition = $wireApi === RunSettings::AGENT_WIRE_API_RESPONSES ? 1 : 0;
        // the oldest step with items is the first one, or an earlier step holds none (e.g. it ran on Chat Completions)
        foreach ([1, 2] as $oldestStepWithItems) {
            // the call that produced the oldest cut step saw only the steps before it — none of them with items
            $bodyOfTheProducingCall = $this->composeBody($wireApi, $promptCacheMarkers, $oldestStepWithItems - 1, $oldestStepWithItems, null);
            $bodyOfTheCutCall = $this->composeBody($wireApi, $promptCacheMarkers, 6, 5, null, oldestCutStepOfAFirstCut: $oldestStepWithItems);

            $producingCallsLastMarkerPosition = static::findLastMarkedHistoryPosition(array_slice($bodyOfTheProducingCall[$historyKey], $historyStartPosition));
            self::assertNotNull($producingCallsLastMarkerPosition);
            $producingCallsLastMarkerPosition += $historyStartPosition;
            self::assertSame(
                $producingCallsLastMarkerPosition,
                static::findFirstMarkedHistoryPosition($bodyOfTheCutCall[$historyKey], $historyStartPosition),
                'the first history marker of the cut call sits on the entry the producing call marked last'
            );
            self::assertStringContainsString($oldestStepWithItems === 1 ? 'question' : 'result 1', json_encode($bodyOfTheCutCall[$historyKey][$producingCallsLastMarkerPosition]));
            self::assertSame(
                json_encode(static::withoutMarkers(array_slice($bodyOfTheProducingCall[$historyKey], 0, $producingCallsLastMarkerPosition + 1))),
                json_encode(static::withoutMarkers(array_slice($bodyOfTheCutCall[$historyKey], 0, $producingCallsLastMarkerPosition + 1))),
                'the cut call repeats the producing call byte for byte up to that entry'
            );
            self::assertLessThanOrEqual(4, static::countMarkers($bodyOfTheCutCall));
            if ($wireApi === RunSettings::AGENT_WIRE_API_RESPONSES) {
                // the system item with its one marker is part of the prefix: unchanged
                self::assertSame(json_encode($bodyOfTheProducingCall['input'][0]), json_encode($bodyOfTheCutCall['input'][0]));
                self::assertSame(4, static::countMarkers($bodyOfTheCutCall), 'base prompt, the producing call\'s entry, the new cut, the stable message');
            } else {
                self::assertSame(json_encode(static::withoutMarkers($bodyOfTheProducingCall['system'])), json_encode(static::withoutMarkers($bodyOfTheCutCall['system'])));
                self::assertSame(4, static::countMarkers($bodyOfTheCutCall), 'the end of the system content, the producing call\'s entry, the new cut, the stable message');
            }
        }
    }

    /**
     * The wire build of the stored rows on the Responses API: the call that produced step 1 loaded a skill (its
     * developer item sits at the end of its stable history and carries its last marker); later calls place that item
     * before the row of step 1. The first cut (steps 1–6 of 1,500 reasoning tokens, cap 4,000: the cut moves to step 5)
     * counts the item into the position of the oldest cut step, so its read marker lands on the item, and the request
     * repeats the producing call byte for byte up to it.
     */
    public function testTheFirstCutCountsTheItemsAppendedBeforeTheOldestCutStep(): void
    {
        $producingCall = $this->buildEgressOverRows([$this->ownerRow()], $this->buildAppendedItems(null));
        $bodyOfTheProducingCall = $this->composeBodyOfEgress($producingCall, $this->wireMessagesByEgress[spl_object_id($producingCall)]);

        $rows = [$this->ownerRow()];
        for ($step = 1; $step <= 6; $step++) {
            $rows[] = $this->stepRow($step, 1500);
        }
        $cutCall = $this->buildEgressOverRows($rows, $this->buildAppendedItems(1));
        self::assertTrue($cutCall->lastPreviousReasoningCut?->movedOnThisCall);
        self::assertSame(5, $cutCall->lastPreviousReasoningCut->cutFromMessageIndex);
        self::assertSame(1, $cutCall->lastPreviousReasoningCut->oldestCutStepMarkerMessageIndex);
        self::assertNull($cutCall->previousReasoningAnchorCutWirePosition, 'the anchor 0 the earlier calls recorded is no cut');
        self::assertSame(2, $cutCall->previousReasoningOldestCutStepWirePosition, 'the owner message and the appended developer item come first');
        self::assertSame(10, $cutCall->previousReasoningNewCutWirePosition);
        $bodyOfTheCutCall = $this->composeBodyOfEgress($cutCall, $this->wireMessagesByEgress[spl_object_id($cutCall)]);

        $producingCallsLastMarkerPosition = static::findLastMarkedHistoryPosition($bodyOfTheProducingCall['input']);
        self::assertSame(2, $producingCallsLastMarkerPosition, 'the producing call marked its developer item (input 0 is the system item)');
        self::assertSame('developer', $bodyOfTheProducingCall['input'][2]['role'] ?? null);
        self::assertSame($producingCallsLastMarkerPosition, static::findFirstMarkedHistoryPosition($bodyOfTheCutCall['input'], 1));
        self::assertSame(
            json_encode(array_slice($bodyOfTheProducingCall['input'], 0, $producingCallsLastMarkerPosition + 1)),
            json_encode(array_slice($bodyOfTheCutCall['input'], 0, $producingCallsLastMarkerPosition + 1)),
            'byte for byte up to the item, markers included'
        );
        self::assertSame(4, static::countMarkers($bodyOfTheCutCall));
    }

    /** @param AIConversationMessage[] $rows */
    protected function buildEgressOverRows(array $rows, AgentAppendedHistoryItems $agentAppendedHistoryItems): ArgusAIAgentConversation
    {
        /** @var ArgusAIAgentConversation $argusAIAgentConversation */
        $argusAIAgentConversation = self::instantiateWithoutConstructor(ArgusAIAgentConversation::class);
        $agentWireConfiguration = new AgentWireConfiguration();
        $agentWireConfiguration->wireApi = RunSettings::AGENT_WIRE_API_RESPONSES;
        $agentWireConfiguration->skillLoadingStrategy = ContextRetentionSettings::SKILL_LOADING_STRATEGY_CONVERSATION_APPEND;
        $agentWireConfiguration->previousReasoningCarryOver = RunSettings::PREVIOUS_REASONING_CARRY_OVER_CAPPED;
        $agentWireConfiguration->previousReasoningCapTokens = 4000;
        $argusAIAgentConversation->agentWireConfiguration = $agentWireConfiguration;
        /** @var AgentModelInput $agentModelInput */
        $agentModelInput = self::instantiateWithoutConstructor(AgentModelInput::class);
        $agentModelInput->appendedHistoryItems = $agentAppendedHistoryItems;
        $wireMessages = $argusAIAgentConversation->buildOpenAiChatMessagesArray($rows, PHP_INT_MIN, $agentModelInput);
        $argusAIAgentConversation->stableWireMessageCount = count($wireMessages);
        $wireMessages[] = ['role' => 'user', 'content' => 'volatile tail of call ' . count($rows)];
        $this->wireMessagesByEgress[spl_object_id($argusAIAgentConversation)] = $wireMessages;
        return $argusAIAgentConversation;
    }

    /**
     * @param array<int, array<string, mixed>> $wireMessages
     * @return array<string, mixed>
     */
    protected function composeBodyOfEgress(ArgusAIAgentConversation $argusAIAgentConversation, array $wireMessages): array
    {
        $argusAIAgentConversation->lastSystemSegments = [
            static::segment(AgentContextSegmentType::BASE_PROMPT, 'persona and rules '),
            static::segment(AgentContextSegmentType::LOADED_SKILLS, 'loaded skills'),
        ];
        $agentWireRequestParameters = new AgentWireRequestParameters();
        $agentWireRequestParameters->modelId = 'probe/model';
        $agentWireRequestParameters->chatCompletionsMessages = $argusAIAgentConversation->addSystemMessageAndPromptCacheMarkers(
            $wireMessages,
            ArgusAIAgentConversation::PROMPT_CACHE_MARKERS_EXPLICIT_BREAKPOINTS
        );
        $agentWireRequestParameters->chatCompletionsTools = [['type' => 'function', 'function' => ['name' => 'getOrder', 'parameters' => ['type' => 'object']]]];
        return AgentResponsesRequestComposer::composeBody($agentWireRequestParameters);
    }

    /** The developer item of the skill the call that produced step 1 loaded: its own (null) or placed before a row. */
    protected function buildAppendedItems(?int $placedBeforeMessageIndex): AgentAppendedHistoryItems
    {
        $agentAppendedHistoryInsertion = new AgentAppendedHistoryInsertion();
        $agentAppendedHistoryInsertion->developerText = 'instructions of the loaded skill';
        $agentAppendedHistoryItems = new AgentAppendedHistoryItems();
        if ($placedBeforeMessageIndex === null) {
            $agentAppendedHistoryItems->insertionOfThisCall = $agentAppendedHistoryInsertion;
        } else {
            $agentAppendedHistoryItems->addInsertionBeforeMessageIndex($placedBeforeMessageIndex, $agentAppendedHistoryInsertion);
        }
        return $agentAppendedHistoryItems;
    }

    protected function ownerRow(): AIConversationMessage
    {
        /** @var AIConversationMessage $message */
        $message = self::instantiateWithoutConstructor(AIConversationMessage::class);
        $message->messageType = AIConversationMessage::MESSAGE_TEXT;
        $message->role = AIConversationMessage::ROLE_USER;
        $message->authorType = AIConversationMessage::AUTHOR_USER;
        $message->message = 'question';
        $message->indexInConversation = 0;
        return $message;
    }

    /** One step on the Responses API with its reasoning items; its call recorded the cut 0 (no cut yet). */
    protected function stepRow(int $messageIndex, int $reasoningTokens): AIConversationMessage
    {
        /** @var AIConversationMessage $message */
        $message = self::instantiateWithoutConstructor(AIConversationMessage::class);
        $message->messageType = AIConversationMessage::MESSAGE_TOOL_CALL;
        $message->role = AIConversationMessage::ROLE_ASSISTANT;
        $message->authorType = AIConversationMessage::AUTHOR_ASSISTANT;
        $message->indexInConversation = $messageIndex;
        $message->inputTokens = 100;
        $toolCall = new ToolCall();
        $toolCall->toolCallId = 'call_' . $messageIndex;
        $toolCall->name = 'getOrder';
        $toolCall->arguments = ['orderId' => (string)$messageIndex];
        $toolCall->result = 'order ' . $messageIndex;
        $toolCall->status = AIConversationMessage::STATUS_COMPLETED;
        $message->toolCall = $toolCall;
        $requestSnapshot = new RequestSnapshot();
        $requestSnapshot->wireReasoningApi = RunSettings::AGENT_WIRE_API_RESPONSES;
        $requestSnapshot->wireReasoningItemsJson = '[{"type":"reasoning","id":"rs_' . $messageIndex . '","encrypted_content":"enc-' . $messageIndex . '","summary":[]}]';
        $requestSnapshot->wireReasoningTokens = $reasoningTokens;
        $requestSnapshot->previousReasoningCutFromMessageIndex = 0;
        $message->requestSnapshot = $requestSnapshot;
        return $message;
    }

    /** The request body of one call over `$stepCount` steps, the items from `$itemsFromStep`; a moved cut names its anchor, a first cut its oldest cut step. */
    protected function composeBody(string $wireApi, string $promptCacheMarkers, int $stepCount, int $itemsFromStep, ?int $anchorStepOfAMovedCut, string $skillLoadingStrategy = ContextRetentionSettings::SKILL_LOADING_STRATEGY_CONVERSATION_APPEND, ?int $oldestCutStepOfAFirstCut = null): array
    {
        $wireMessages = [['role' => 'user', 'content' => 'question']];
        $assistantPositionsByStep = [];
        for ($step = 1; $step <= $stepCount; $step++) {
            $assistantPositionsByStep[$step] = count($wireMessages);
            $wireMessages[] = static::buildAssistantEntry($wireApi, $step, $step >= $itemsFromStep);
            $wireMessages[] = ['role' => 'tool', 'tool_call_id' => 'call_' . $step, 'content' => 'result ' . $step];
        }
        $stableWireMessageCount = count($wireMessages);
        // the volatile tail: a user message on Responses, a note (`role: "system"`) on the Messages API
        $wireMessages[] = $wireApi === RunSettings::AGENT_WIRE_API_MESSAGES
            ? ArgusAIAgentConversation::buildMessagesWireNoteEntry(['volatile tail of call ' . $stepCount])
            : ['role' => 'user', 'content' => 'volatile tail of call ' . $stepCount];

        /** @var ArgusAIAgentConversation $argusAIAgentConversation */
        $argusAIAgentConversation = self::instantiateWithoutConstructor(ArgusAIAgentConversation::class);
        $agentWireConfiguration = new AgentWireConfiguration();
        $agentWireConfiguration->wireApi = $wireApi;
        $agentWireConfiguration->skillLoadingStrategy = $skillLoadingStrategy;
        $agentWireConfiguration->previousReasoningCarryOver = RunSettings::PREVIOUS_REASONING_CARRY_OVER_CAPPED;
        $argusAIAgentConversation->agentWireConfiguration = $agentWireConfiguration;
        $argusAIAgentConversation->stableWireMessageCount = $stableWireMessageCount;
        $argusAIAgentConversation->lastSystemSegments = [
            static::segment(AgentContextSegmentType::BASE_PROMPT, 'persona and rules '),
            static::segment(AgentContextSegmentType::SKILL_CATALOG, 'catalog '),
            static::segment(AgentContextSegmentType::LOADED_SKILLS, 'loaded skills'),
        ];
        $agentPreviousReasoningCut = new AgentPreviousReasoningCut();
        $agentPreviousReasoningCut->movedOnThisCall = $anchorStepOfAMovedCut !== null || $oldestCutStepOfAFirstCut !== null;
        $argusAIAgentConversation->lastPreviousReasoningCut = $agentPreviousReasoningCut;
        if ($anchorStepOfAMovedCut !== null) {
            $argusAIAgentConversation->previousReasoningAnchorCutWirePosition = $assistantPositionsByStep[$anchorStepOfAMovedCut];
        }
        if ($oldestCutStepOfAFirstCut !== null) {
            $argusAIAgentConversation->previousReasoningOldestCutStepWirePosition = $assistantPositionsByStep[$oldestCutStepOfAFirstCut];
        }
        if ($agentPreviousReasoningCut->movedOnThisCall) {
            $argusAIAgentConversation->previousReasoningNewCutWirePosition = $assistantPositionsByStep[$itemsFromStep];
        }

        $agentWireRequestParameters = new AgentWireRequestParameters();
        $agentWireRequestParameters->modelId = 'probe/model';
        $agentWireRequestParameters->chatCompletionsMessages = $argusAIAgentConversation->addSystemMessageAndPromptCacheMarkers($wireMessages, $promptCacheMarkers);
        $agentWireRequestParameters->chatCompletionsTools = [['type' => 'function', 'function' => ['name' => 'getOrder', 'parameters' => ['type' => 'object']]]];
        return $wireApi === RunSettings::AGENT_WIRE_API_MESSAGES
            ? AgentMessagesRequestComposer::composeBody($agentWireRequestParameters)
            : AgentResponsesRequestComposer::composeBody($agentWireRequestParameters);
    }

    /** @return array<string, mixed> */
    protected static function buildAssistantEntry(string $wireApi, int $step, bool $sendsItsReasoning): array
    {
        $assistantEntry = [
            'role' => 'assistant',
            'content' => '',
            'tool_calls' => [['id' => 'call_' . $step, 'type' => 'function', 'function' => ['name' => 'getOrder', 'arguments' => '{"orderId":"' . $step . '"}']]],
        ];
        if ($wireApi === RunSettings::AGENT_WIRE_API_MESSAGES) {
            $assistantEntry[AgentMessagesRequestComposer::KEY_ASSISTANT_CONTENT_JSON] = '[{"type":"thinking","thinking":"step ' . $step . '","signature":"sig-' . $step . '"},'
                . '{"type":"tool_use","id":"call_' . $step . '","name":"getOrder","input":{"orderId":"' . $step . '"}}]';
            $assistantEntry[AgentMessagesRequestComposer::KEY_STEP_MARKER_MESSAGE_INDEX] = $step;
            if (!$sendsItsReasoning) {
                $assistantEntry[AgentMessagesRequestComposer::KEY_ASSISTANT_CONTENT_WITHOUT_THINKING] = true;
            }
        } elseif ($sendsItsReasoning) {
            $assistantEntry['reasoning_details'] = [['type' => 'reasoning', 'id' => 'rs_' . $step, 'encrypted_content' => 'enc-' . $step, 'summary' => []]];
        }
        return $assistantEntry;
    }

    protected static function withoutMarkers(mixed $value): mixed
    {
        if (is_object($value)) {
            $value = (array)$value;
        }
        if (!is_array($value)) {
            return $value;
        }
        unset($value['cache_control'], $value['prompt_cache_breakpoint']);
        return array_map(static fn (mixed $innerValue): mixed => static::withoutMarkers($innerValue), $value);
    }

    protected static function countMarkers(array $body): int
    {
        return substr_count(json_encode($body), '"cache_control"') + substr_count(json_encode($body), '"prompt_cache_breakpoint"');
    }

    protected static function isMarked(mixed $historyEntry): bool
    {
        $encoded = json_encode($historyEntry);
        return str_contains($encoded, '"cache_control"') || str_contains($encoded, '"prompt_cache_breakpoint"');
    }

    protected static function findLastMarkedHistoryPosition(array $history): ?int
    {
        for ($position = count($history) - 1; $position >= 0; $position--) {
            if (static::isMarked($history[$position])) {
                return $position;
            }
        }
        return null;
    }

    /** The first marked history entry from `$fromPosition` on (the Responses input starts with the system item). */
    protected static function findFirstMarkedHistoryPosition(array $history, int $fromPosition): ?int
    {
        for ($position = $fromPosition; $position < count($history); $position++) {
            if (static::isMarked($history[$position])) {
                return $position;
            }
        }
        return null;
    }

    protected static function segment(AgentContextSegmentType $agentContextSegmentType, string $text): AgentContextSegment
    {
        $agentContextSegment = new AgentContextSegment();
        $agentContextSegment->type = $agentContextSegmentType;
        $agentContextSegment->text = $text;
        return $agentContextSegment;
    }
}
