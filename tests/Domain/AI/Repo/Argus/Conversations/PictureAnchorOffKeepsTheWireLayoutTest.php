<?php

declare(strict_types=1);

namespace DDD\Tests\Agents\Domain\AI\Repo\Argus\Conversations;

use DDD\Domain\AI\Entities\Conversations\Agent\AgentModelInput;
use DDD\Domain\AI\Entities\Conversations\Agent\Images\AgentToolCallImageStoreSettings;
use DDD\Domain\AI\Entities\Conversations\AIConversation;
use DDD\Domain\AI\Entities\Conversations\Messages\AIConversationMessage;
use DDD\Domain\AI\Entities\Conversations\Messages\ToolCall;
use DDD\Domain\AI\Entities\Models\AIModel;
use DDD\Domain\AI\Repo\Argus\Conversations\ArgusAIAgentConversation;
use DDD\Domain\AI\Services\Conversations\Agent\AgentToolCallImageStoreService;
use DDD\Tests\Agents\Domain\AI\Services\Conversations\Agent\TieredAgentToolCallImageStoreServiceDouble;
use DDD\Tests\Agents\Domain\AI\Services\Conversations\Agent\ToolCallImagesResolvingModelCallsServiceDouble;
use DDD\Tests\Agents\Domain\AI\Services\Conversations\Agent\ToolPictureFixtures;
use DDD\Tests\Agents\Support\IntegrationTestCase;
use ReflectionClass;

/**
 * The picture anchor of the prompt cache can be switched off (`AI.toolCallImageStore.retention.promptCacheAnchor`, default on).
 * Off, no anchor is named and every wire with cache markers carries, byte for byte, the bodies of the release before the
 * anchor: the stored reference `Fixtures/picture-wire-markers-before-the-picture-anchor.json` was composed by
 * {@see PictureWireMarkerLayoutScenarios} on that release (Messages API, Responses API and Chat Completions with Anthropic
 * cache control; three calls around a picture step cut, a turn-change retirement, a recorded reasoning cut).
 * Measured with the anchor on: over OpenRouter without an explicit provider route every Claude call with a picture in
 * the context failed with an upstream `authentication_error`; the same build without the anchor answered.
 */
class PictureAnchorOffKeepsTheWireLayoutTest extends IntegrationTestCase
{
    protected const string REFERENCE_FILE = __DIR__ . '/Fixtures/picture-wire-markers-before-the-picture-anchor.json';

    public function testWithoutAnAnchorEveryWireSendsTheBodiesOfTheReleaseBeforeTheAnchor(): void
    {
        $reference = json_decode((string)file_get_contents(self::REFERENCE_FILE), true);
        $bodies = PictureWireMarkerLayoutScenarios::composeAllBodies((string)$reference['pictureBase64']);

        self::assertSame(array_keys($reference['bodies']), array_keys($bodies));
        foreach ($reference['bodies'] as $scenarioName => $referenceBody) {
            self::assertSame(
                json_encode($referenceBody, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE),
                json_encode($bodies[$scenarioName], JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE),
                "scenario $scenarioName: the body differs from the release before the picture anchor"
            );
        }
    }

    public function testTheReferenceTellsTheAnchorApart(): void
    {
        $reference = json_decode((string)file_get_contents(self::REFERENCE_FILE), true);
        $anchoredBodies = PictureWireMarkerLayoutScenarios::composeAllBodies(
            (string)$reference['pictureBase64'],
            static function (ArgusAIAgentConversation $argusAIAgentConversation): void {
                $argusAIAgentConversation->pictureAnchorWirePosition = 2;
                $argusAIAgentConversation->previousCallsPictureAnchorWirePosition = 2;
            }
        );
        self::assertNotSame(
            json_encode($reference['bodies']['messages.call1']),
            json_encode($anchoredBodies['messages.call1']),
            'an anchored call moves the base prompt marker: the comparison above would see it'
        );
    }

    public function testTheAnchorIsOnByDefaultAndCanBeSwitchedOff(): void
    {
        self::assertTrue((new AgentToolCallImageStoreSettings())->retentionPromptCacheAnchor);
        self::assertTrue(AgentToolCallImageStoreSettings::fromConfigNode(['retention' => ['enabled' => true]])->retentionPromptCacheAnchor);
        self::assertFalse(AgentToolCallImageStoreSettings::fromConfigNode(['retention' => ['promptCacheAnchor' => false]])->retentionPromptCacheAnchor);
    }

    public function testWithTheAnchorOffThePictureResolutionNamesNoAnchor(): void
    {
        $agentModelInput = $this->resolvePicturesOfTwoResults(['retention' => ['promptCacheAnchor' => false]]);

        self::assertNotNull($agentModelInput->resolvedToolImages, 'the pictures still ride');
        self::assertNull($agentModelInput->promptCacheAnchorImageToolCallId);
        self::assertNull($agentModelInput->previousCallsPromptCacheAnchorImageToolCallId);
    }

    public function testWithTheAnchorOnThePictureResolutionNamesTheOldestPictureResult(): void
    {
        $agentModelInput = $this->resolvePicturesOfTwoResults(['retention' => ['promptCacheAnchor' => true]]);

        self::assertSame('call_a', $agentModelInput->promptCacheAnchorImageToolCallId);
        self::assertSame('call_a', $agentModelInput->previousCallsPromptCacheAnchorImageToolCallId);
    }

    /** @param array<string, mixed> $storeConfig */
    protected function resolvePicturesOfTwoResults(array $storeConfig): AgentModelInput
    {
        $storeDouble = TieredAgentToolCallImageStoreServiceDouble::withTiers(false, true, null, $storeConfig);
        $this->replaceService(AgentToolCallImageStoreService::class, $storeDouble);
        $conversation = new AIConversation();
        $conversation->id = 4713;
        $rows = [];
        foreach ([[2, 'call_a', 0], [4, 'call_b', 1200]] as [$indexInConversation, $toolCallId, $inputTokens]) {
            $toolResult = ToolPictureFixtures::buildToolResultWithPicture(null, 'screen ' . $toolCallId);
            $storeDouble->storeInlineToolResultImages($toolResult, $conversation);
            $toolCall = new ToolCall();
            $toolCall->toolCallId = $toolCallId;
            $toolCall->name = 'viewScreen';
            $toolCall->result = $toolResult->content;
            $toolCall->status = AIConversationMessage::STATUS_COMPLETED;
            $toolCall->applyResultImages($toolResult);
            /** @var AIConversationMessage $pictureRow */
            $pictureRow = (new ReflectionClass(AIConversationMessage::class))->newInstanceWithoutConstructor();
            $pictureRow->messageType = AIConversationMessage::MESSAGE_TOOL_CALL;
            $pictureRow->indexInConversation = $indexInConversation;
            $pictureRow->inputTokens = $inputTokens;
            $pictureRow->toolCall = $toolCall;
            $rows[] = $pictureRow;
        }
        $agentModelInput = new AgentModelInput();
        $agentModelInput->messages = $rows;
        /** @var AIModel $visionModel */
        $visionModel = (new ReflectionClass(AIModel::class))->newInstanceWithoutConstructor();
        $visionModel->hasVisionCapabilities = true;
        (new ToolCallImagesResolvingModelCallsServiceDouble())->resolveToolCallImagesOfCall($conversation, $agentModelInput, $visionModel);
        return $agentModelInput;
    }
}
