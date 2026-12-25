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
use DDD\Domain\AI\Entities\MCPPackages\ToolResult;
use DDD\Domain\AI\Entities\MCPPackages\ToolResultImage;
use DDD\Domain\AI\Repo\Argus\Conversations\ArgusAIAgentConversation;
use DDD\Domain\AI\Repo\Argus\Conversations\Wire\AgentChatCompletionsRequestComposer;
use DDD\Domain\AI\Repo\Argus\Conversations\Wire\AgentMessagesRequestComposer;
use DDD\Domain\AI\Repo\Argus\Conversations\Wire\AgentResponsesRequestComposer;
use DDD\Domain\AI\Repo\Argus\Conversations\Wire\AgentWireRequestParameters;
use ReflectionClass;

/**
 * The request bodies of a picture turn on every wire with cache markers, composed through the egress's marker
 * placement ({@see ArgusAIAgentConversation::addSystemMessageAndPromptCacheMarkers()}) and the wire's composer. Written
 * only against members that existed before the picture anchor, so the same code composed the bodies of the stored
 * reference (`Fixtures/picture-wire-markers-before-the-picture-anchor.json`) on the release before it.
 *
 * Calls of one turn: 1 sends the pictures of results A and B; 2 is a step cut (A carries the dropped marker); 3 follows
 * with one more text result. Variants: a turn-change retirement at A on call 2, a recorded reasoning cut before A on
 * call 3.
 */
class PictureWireMarkerLayoutScenarios
{
    /** @var string[] The wires: [wire API, marker kind, skill-loading strategy] by scenario prefix */
    public const array WIRES = [
        'messages' => [RunSettings::AGENT_WIRE_API_MESSAGES, ArgusAIAgentConversation::PROMPT_CACHE_MARKERS_ANTHROPIC_CACHE_CONTROL, ContextRetentionSettings::SKILL_LOADING_STRATEGY_CONVERSATION_APPEND],
        'responses' => [RunSettings::AGENT_WIRE_API_RESPONSES, ArgusAIAgentConversation::PROMPT_CACHE_MARKERS_EXPLICIT_BREAKPOINTS, ContextRetentionSettings::SKILL_LOADING_STRATEGY_CONVERSATION_APPEND],
        'chatCompletionsAnthropic' => [RunSettings::AGENT_WIRE_API_CHAT_COMPLETIONS, ArgusAIAgentConversation::PROMPT_CACHE_MARKERS_ANTHROPIC_CACHE_CONTROL, ContextRetentionSettings::SKILL_LOADING_STRATEGY_SYSTEM_PROMPT_SWAP],
    ];

    /**
     * Every scenario's body: name ⇒ body. `$configureEgress` is called with each egress before its markers are placed
     * (a caller sets members the release before did not have).
     *
     * @param callable(ArgusAIAgentConversation): void|null $configureEgress
     * @return array<string, array<string, mixed>>
     */
    public static function composeAllBodies(string $pictureBase64, ?callable $configureEgress = null): array
    {
        $bodies = [];
        foreach (self::WIRES as $wireName => [$wireApi, $promptCacheMarkers, $skillLoadingStrategy]) {
            for ($callNumber = 1; $callNumber <= 3; $callNumber++) {
                $bodies["$wireName.call$callNumber"] = static::composeBody($pictureBase64, $wireApi, $promptCacheMarkers, $skillLoadingStrategy, $callNumber, null, null, $configureEgress);
            }
            $bodies["$wireName.call2.turnChangeRetirement"] = static::composeBody($pictureBase64, $wireApi, $promptCacheMarkers, $skillLoadingStrategy, 2, 2, null, $configureEgress);
            $bodies["$wireName.call3.reasoningCutRecorded"] = static::composeBody($pictureBase64, $wireApi, $promptCacheMarkers, $skillLoadingStrategy, 3, null, 2, $configureEgress);
        }
        return $bodies;
    }

    /**
     * @param callable(ArgusAIAgentConversation): void|null $configureEgress
     * @return array<string, mixed>
     */
    public static function composeBody(
        string $pictureBase64,
        string $wireApi,
        string $promptCacheMarkers,
        string $skillLoadingStrategy,
        int $callNumber,
        ?int $imageRetentionCutWirePosition,
        ?int $previousReasoningAnchorCutWirePosition,
        ?callable $configureEgress
    ): array {
        $usesMessagesApi = $wireApi === RunSettings::AGENT_WIRE_API_MESSAGES;
        $wireMessages = [['role' => 'user', 'content' => 'compare the two screenshots']];
        $wireMessages[] = static::buildAssistantEntry($wireApi, 1, 'call_a');
        $wireMessages[] = static::buildPictureResultEntry($pictureBase64, 'call_a', 'screen A', $callNumber === 2);
        $wireMessages[] = static::buildAssistantEntry($wireApi, 3, 'call_b');
        $wireMessages[] = static::buildPictureResultEntry($pictureBase64, 'call_b', 'screen B', false);
        if ($callNumber >= 3) {
            $wireMessages[] = static::buildAssistantEntry($wireApi, 5, 'call_shell');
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
        $agentWireConfiguration->skillLoadingStrategy = $skillLoadingStrategy;
        $agentWireConfiguration->previousReasoningCarryOver = RunSettings::PREVIOUS_REASONING_CARRY_OVER_ALL;
        $argusAIAgentConversation->agentWireConfiguration = $agentWireConfiguration;
        $argusAIAgentConversation->stableWireMessageCount = $stableWireMessageCount;
        $argusAIAgentConversation->imageRetentionCutWirePosition = $imageRetentionCutWirePosition;
        $argusAIAgentConversation->previousReasoningAnchorCutWirePosition = $previousReasoningAnchorCutWirePosition;
        $argusAIAgentConversation->lastSystemSegments = [
            static::segment(AgentContextSegmentType::BASE_PROMPT, 'persona and rules '),
            static::segment(AgentContextSegmentType::LOADED_SKILLS, 'loaded skills '),
            static::segment(AgentContextSegmentType::COMPACTION_SUMMARY, 'summary'),
        ];
        $argusAIAgentConversation->lastPreviousReasoningCut = new AgentPreviousReasoningCut();
        if ($configureEgress !== null) {
            $configureEgress($argusAIAgentConversation);
        }

        $agentWireRequestParameters = new AgentWireRequestParameters();
        $agentWireRequestParameters->modelId = 'probe/model';
        $agentWireRequestParameters->chatCompletionsMessages = $argusAIAgentConversation->addSystemMessageAndPromptCacheMarkers($wireMessages, $promptCacheMarkers);
        $agentWireRequestParameters->chatCompletionsTools = [
            ['type' => 'function', 'function' => ['name' => 'viewScreen', 'parameters' => ['type' => 'object']]],
            ['type' => 'function', 'function' => ['name' => 'shell', 'parameters' => ['type' => 'object']]],
        ];
        $body = match ($wireApi) {
            RunSettings::AGENT_WIRE_API_MESSAGES => AgentMessagesRequestComposer::composeBody($agentWireRequestParameters),
            RunSettings::AGENT_WIRE_API_RESPONSES => AgentResponsesRequestComposer::composeBody($agentWireRequestParameters),
            default => AgentChatCompletionsRequestComposer::composeBody($agentWireRequestParameters),
        };
        return json_decode((string)json_encode($body), true);
    }

    /** @return array<string, mixed> */
    protected static function buildPictureResultEntry(string $pictureBase64, string $toolCallId, string $text, bool $picturesDropped): array
    {
        $toolResult = new ToolResult($text);
        $toolResult->images = [ToolResultImage::fromMcpImageContentPart(['type' => 'image', 'data' => $pictureBase64])];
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
    protected static function buildAssistantEntry(string $wireApi, int $stepMarkerMessageIndex, string $toolCallId): array
    {
        $toolName = $toolCallId === 'call_shell' ? 'shell' : 'viewScreen';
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

    protected static function segment(AgentContextSegmentType $agentContextSegmentType, string $text): AgentContextSegment
    {
        $agentContextSegment = new AgentContextSegment();
        $agentContextSegment->type = $agentContextSegmentType;
        $agentContextSegment->text = $text;
        return $agentContextSegment;
    }
}
