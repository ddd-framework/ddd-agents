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
use DDD\Domain\AI\Repo\Argus\Conversations\Wire\AgentMessagesRequestComposer;
use DDD\Domain\AI\Repo\Argus\Conversations\Wire\AgentResponsesRequestComposer;
use DDD\Domain\AI\Repo\Argus\Conversations\Wire\AgentWireRequestParameters;
use DDD\Tests\Agents\Domain\AI\Services\Conversations\Agent\ToolPictureFixtures;
use DDD\Tests\Agents\Support\UnitTestCase;
use ReflectionClass;

/**
 * The picture anchor of the prompt cache while the image retention cuts in steps, on both wire APIs with explicit
 * markers. Three calls of one turn: call 1 sends the pictures of results A and B; call 2 is a step cut (A leaves the
 * wire, B stays); call 3 follows the cut. Every call marks the entry right before its oldest picture result; the cut
 * call marks the entry before the result the previous call anchored (unchanged bytes up to there, so the entry the
 * earlier calls kept alive is read) AND the one before the new oldest result, instead of the previous call's entry
 * (which lies behind the change). No call carries more than four markers.
 */
class PictureAnchorCacheMarkerTest extends UnitTestCase
{
    protected const int RESULT_A_POSITION = 2;
    protected const int RESULT_B_POSITION = 4;

    public function testMessagesCallsAnchorTheOldestPictureAndTheCutCallReadsTheAnchorBeforeTheChange(): void
    {
        $this->assertThePictureAnchorKeepsTheCache(RunSettings::AGENT_WIRE_API_MESSAGES, ArgusAIAgentConversation::PROMPT_CACHE_MARKERS_ANTHROPIC_CACHE_CONTROL, 'messages');
    }

    public function testResponsesCallsAnchorTheOldestPictureAndTheCutCallReadsTheAnchorBeforeTheChange(): void
    {
        $this->assertThePictureAnchorKeepsTheCache(RunSettings::AGENT_WIRE_API_RESPONSES, ArgusAIAgentConversation::PROMPT_CACHE_MARKERS_EXPLICIT_BREAKPOINTS, 'input');
    }

    public function testMessagesCallWithoutPicturesKeepsTheBasePromptMarkerAndThePreviousCallsMarker(): void
    {
        $body = $this->composeBody(RunSettings::AGENT_WIRE_API_MESSAGES, ArgusAIAgentConversation::PROMPT_CACHE_MARKERS_ANTHROPIC_CACHE_CONTROL, 3, null, null);
        $systemJson = (string)json_encode($body['system']);
        self::assertSame(2, substr_count($systemJson, '"cache_control"'), 'base prompt and end of the system content, as before');
        self::assertSame(4, static::countMarkers($body));
    }

    public function testMessagesAnchoredCallGivesTheBasePromptSlotToTheAnchor(): void
    {
        $body = $this->composeBody(RunSettings::AGENT_WIRE_API_MESSAGES, ArgusAIAgentConversation::PROMPT_CACHE_MARKERS_ANTHROPIC_CACHE_CONTROL, 1, self::RESULT_A_POSITION, self::RESULT_A_POSITION);
        $systemParts = array_values((array)$body['system']);
        self::assertCount(2, $systemParts, 'the split of the system parts stays');
        self::assertArrayNotHasKey('cache_control', (array)$systemParts[0], 'the base prompt gives its slot to the anchor');
        self::assertArrayHasKey('cache_control', (array)$systemParts[1], 'the end of the system content keeps its marker');
        self::assertSame(4, static::countMarkers($body));
    }

    protected function assertThePictureAnchorKeepsTheCache(string $wireApi, string $promptCacheMarkers, string $historyKey): void
    {
        $callBeforeTheCut = $this->composeBody($wireApi, $promptCacheMarkers, 1, self::RESULT_A_POSITION, self::RESULT_A_POSITION);
        $callBeforeTheCutWithoutAnchor = $this->composeBody($wireApi, $promptCacheMarkers, 1, null, null);
        $cutCall = $this->composeBody($wireApi, $promptCacheMarkers, 2, self::RESULT_B_POSITION, self::RESULT_A_POSITION);
        $callAfterTheCut = $this->composeBody($wireApi, $promptCacheMarkers, 3, self::RESULT_B_POSITION, self::RESULT_B_POSITION);

        foreach ([$callBeforeTheCut, $cutCall, $callAfterTheCut] as $body) {
            self::assertLessThanOrEqual(4, static::countMarkers($body), 'at most four markers');
        }

        $resultAPosition = static::findToolResultPosition($cutCall[$historyKey], 'call_a');
        self::assertNotNull($resultAPosition);
        // the anchor before A: one marker more there than without the anchor
        self::assertSame(
            static::countMarkersBefore($callBeforeTheCutWithoutAnchor[$historyKey], $resultAPosition) + 1,
            static::countMarkersBefore($callBeforeTheCut[$historyKey], $resultAPosition),
            'every call marks the entry right before its oldest picture result'
        );
        // the cut call repeats the bytes before A and marks the same entry: the anchor entry is read
        self::assertSame(
            json_encode(static::withoutMarkers(array_slice($callBeforeTheCut[$historyKey], 0, $resultAPosition))),
            json_encode(static::withoutMarkers(array_slice($cutCall[$historyKey], 0, $resultAPosition))),
            'everything before the first result that changes repeats byte for byte'
        );
        self::assertSame(
            static::findMarkedEntryPositionsBefore($callBeforeTheCut[$historyKey], $resultAPosition),
            static::findMarkedEntryPositionsBefore($cutCall[$historyKey], $resultAPosition),
            'the cut call reads the anchor the calls before it marked'
        );
        self::assertNotSame(
            json_encode(static::withoutMarkers($callBeforeTheCut[$historyKey][$resultAPosition])),
            json_encode(static::withoutMarkers($cutCall[$historyKey][$resultAPosition])),
            'the result A changed on the cut call'
        );

        // the cut call anchors the new oldest picture result (B), the call after it reads that anchor
        $resultBPosition = static::findToolResultPosition($cutCall[$historyKey], 'call_b');
        self::assertNotNull($resultBPosition);
        $markedBeforeBOnTheCutCall = static::findMarkedEntryPositionsBetween($cutCall[$historyKey], $resultAPosition - 1, $resultBPosition);
        self::assertNotSame([], $markedBeforeBOnTheCutCall, 'the cut call writes the new anchor before B');
        self::assertSame(
            json_encode(static::withoutMarkers(array_slice($cutCall[$historyKey], 0, $resultBPosition))),
            json_encode(static::withoutMarkers(array_slice($callAfterTheCut[$historyKey], 0, $resultBPosition)))
        );
        self::assertSame(
            $markedBeforeBOnTheCutCall,
            static::findMarkedEntryPositionsBetween($callAfterTheCut[$historyKey], $resultAPosition - 1, $resultBPosition),
            'the call after the cut reads the anchor the cut call wrote'
        );
    }

    /**
     * The request body of one call of the turn: the owner message, the step with result A (pictures from call 1 on,
     * the dropped marker from the cut call on), the step with result B (pictures), and for call 3 one more step with a
     * text result; each call ends on its volatile tail. Call 3 without anchors stands for a wire without pictures.
     *
     * @return array<string, mixed>
     */
    protected function composeBody(string $wireApi, string $promptCacheMarkers, int $callNumber, ?int $pictureAnchorWirePosition, ?int $previousCallsPictureAnchorWirePosition): array
    {
        $usesMessagesApi = $wireApi === RunSettings::AGENT_WIRE_API_MESSAGES;
        $wireMessages = [['role' => 'user', 'content' => 'compare the two screenshots']];
        $wireMessages[] = static::buildAssistantEntry($wireApi, 1, 'call_a', 'viewScreen');
        $wireMessages[] = static::buildPictureResultEntry('call_a', 'screen A', $callNumber >= 2 && $pictureAnchorWirePosition !== null);
        $wireMessages[] = static::buildAssistantEntry($wireApi, 3, 'call_b', 'viewScreen');
        $wireMessages[] = static::buildPictureResultEntry('call_b', 'screen B', false);
        if ($callNumber >= 3) {
            $wireMessages[] = static::buildAssistantEntry($wireApi, 5, 'call_shell', 'shell');
            $wireMessages[] = ['role' => 'tool', 'tool_call_id' => 'call_shell', 'content' => 'diff: 3 pixels'];
        }
        $stableWireMessageCount = count($wireMessages);
        $volatileTail = 'volatile tail of call ' . $callNumber;
        $wireMessages[] = $usesMessagesApi
            ? ArgusAIAgentConversation::buildMessagesWireNoteEntry([$volatileTail])
            : ['role' => 'user', 'content' => $volatileTail];

        /** @var ArgusAIAgentConversation $argusAIAgentConversation */
        $argusAIAgentConversation = (new ReflectionClass(ArgusAIAgentConversation::class))->newInstanceWithoutConstructor();
        $agentWireConfiguration = new AgentWireConfiguration();
        $agentWireConfiguration->wireApi = $wireApi;
        $agentWireConfiguration->skillLoadingStrategy = ContextRetentionSettings::SKILL_LOADING_STRATEGY_CONVERSATION_APPEND;
        $agentWireConfiguration->previousReasoningCarryOver = RunSettings::PREVIOUS_REASONING_CARRY_OVER_ALL;
        $argusAIAgentConversation->agentWireConfiguration = $agentWireConfiguration;
        $argusAIAgentConversation->stableWireMessageCount = $stableWireMessageCount;
        $argusAIAgentConversation->pictureAnchorWirePosition = $pictureAnchorWirePosition;
        $argusAIAgentConversation->previousCallsPictureAnchorWirePosition = $previousCallsPictureAnchorWirePosition;
        $argusAIAgentConversation->lastSystemSegments = [
            static::segment(AgentContextSegmentType::BASE_PROMPT, 'persona and rules '),
            static::segment(AgentContextSegmentType::LOADED_SKILLS, 'loaded skills'),
        ];
        $argusAIAgentConversation->lastPreviousReasoningCut = new AgentPreviousReasoningCut();

        $agentWireRequestParameters = new AgentWireRequestParameters();
        $agentWireRequestParameters->modelId = 'probe/model';
        $agentWireRequestParameters->chatCompletionsMessages = $argusAIAgentConversation->addSystemMessageAndPromptCacheMarkers($wireMessages, $promptCacheMarkers);
        $agentWireRequestParameters->chatCompletionsTools = [
            ['type' => 'function', 'function' => ['name' => 'viewScreen', 'parameters' => ['type' => 'object']]],
            ['type' => 'function', 'function' => ['name' => 'shell', 'parameters' => ['type' => 'object']]],
        ];
        $body = $usesMessagesApi
            ? AgentMessagesRequestComposer::composeBody($agentWireRequestParameters)
            : AgentResponsesRequestComposer::composeBody($agentWireRequestParameters);
        return json_decode((string)json_encode($body), true);
    }

    /** @return array<string, mixed> */
    protected static function buildPictureResultEntry(string $toolCallId, string $text, bool $picturesDropped): array
    {
        $toolResult = ToolPictureFixtures::buildToolResultWithPicture(null, $text);
        $pictureCall = new ToolCall();
        $pictureCall->toolCallId = $toolCallId;
        $pictureCall->name = 'viewScreen';
        $pictureCall->result = $toolResult->content;
        $pictureCall->status = AIConversationMessage::STATUS_COMPLETED;
        $pictureCall->applyResultImages($toolResult);
        return $picturesDropped
            ? $pictureCall->toOpenAiToolResultArray(true, [], false, false, true)
            : $pictureCall->toOpenAiToolResultArray(true, $toolResult->images);
    }

    /** @return array<string, mixed> */
    protected static function buildAssistantEntry(string $wireApi, int $stepMarkerMessageIndex, string $toolCallId, string $toolName): array
    {
        $assistantEntry = [
            'role' => 'assistant',
            'content' => '',
            'tool_calls' => [['id' => $toolCallId, 'type' => 'function', 'function' => ['name' => $toolName, 'arguments' => '{}']]],
        ];
        if ($wireApi === RunSettings::AGENT_WIRE_API_MESSAGES) {
            $assistantEntry[AgentMessagesRequestComposer::KEY_ASSISTANT_CONTENT_JSON] = '[{"type":"thinking","thinking":"step ' . $stepMarkerMessageIndex . '","signature":"sig-' . $stepMarkerMessageIndex . '"},'
                . '{"type":"tool_use","id":"' . $toolCallId . '","name":"' . $toolName . '","input":{}}]';
            $assistantEntry[AgentMessagesRequestComposer::KEY_STEP_MARKER_MESSAGE_INDEX] = $stepMarkerMessageIndex;
        }
        return $assistantEntry;
    }

    protected static function countMarkers(array $body): int
    {
        $encoded = (string)json_encode($body);
        return substr_count($encoded, '"cache_control"') + substr_count($encoded, '"prompt_cache_breakpoint"');
    }

    protected static function countMarkersBefore(array $history, int $endPosition): int
    {
        return count(static::findMarkedEntryPositionsBetween($history, -1, $endPosition));
    }

    /** @return int[] */
    protected static function findMarkedEntryPositionsBefore(array $history, int $endPosition): array
    {
        return static::findMarkedEntryPositionsBetween($history, -1, $endPosition);
    }

    /** @return int[] the positions after `$afterPosition` and before `$beforePosition` whose entry carries a marker */
    protected static function findMarkedEntryPositionsBetween(array $history, int $afterPosition, int $beforePosition): array
    {
        $markedPositions = [];
        foreach (array_values($history) as $position => $historyEntry) {
            if ($position <= $afterPosition || $position >= $beforePosition) {
                continue;
            }
            $encoded = (string)json_encode($historyEntry);
            if (str_contains($encoded, '"cache_control"') || str_contains($encoded, '"prompt_cache_breakpoint"')) {
                $markedPositions[] = $position;
            }
        }
        return $markedPositions;
    }

    /** The position of the history entry that carries the result of `$toolCallId`. */
    protected static function findToolResultPosition(array $history, string $toolCallId): ?int
    {
        foreach (array_values($history) as $position => $historyEntry) {
            $encoded = (string)json_encode($historyEntry);
            if ((str_contains($encoded, '"tool_result"') || str_contains($encoded, '"function_call_output"')) && str_contains($encoded, '"' . $toolCallId . '"')) {
                return $position;
            }
        }
        return null;
    }

    protected static function withoutMarkers(mixed $value): mixed
    {
        if (!is_array($value)) {
            return $value;
        }
        unset($value['cache_control'], $value['prompt_cache_breakpoint']);
        return array_map(static fn (mixed $innerValue): mixed => static::withoutMarkers($innerValue), $value);
    }

    protected static function segment(AgentContextSegmentType $agentContextSegmentType, string $text): AgentContextSegment
    {
        $agentContextSegment = new AgentContextSegment();
        $agentContextSegment->type = $agentContextSegmentType;
        $agentContextSegment->text = $text;
        return $agentContextSegment;
    }
}
