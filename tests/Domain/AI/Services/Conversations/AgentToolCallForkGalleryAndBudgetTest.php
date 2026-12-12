<?php

declare(strict_types=1);

namespace DDD\Tests\Agents\Domain\AI\Services\Conversations;

use DDD\Domain\AI\Entities\Conversations\Agent\Turns\AgentToolCallFork;
use DDD\Domain\AI\Entities\Conversations\Messages\AIConversationMessage;
use DDD\Domain\AI\Entities\Conversations\Messages\ToolCall;
use DDD\Domain\AI\Entities\Conversations\Widgets\ConversationWidgetDelivery;
use DDD\Domain\AI\Entities\Conversations\Widgets\ImageGalleryConversationWidget;
use DDD\Domain\AI\Services\Conversations\AgentToolCallForkJoinService;
use DDD\Tests\Agents\Support\UnitTestCase;

/**
 * The picture calls of one response run side by side: their pictures show in ONE gallery after the join (a failed
 * call named), and each call reserves its estimated cost from the reply's budget before its child starts.
 */
class AgentToolCallForkGalleryAndBudgetTest extends UnitTestCase
{
    public function testThePicturesOfEveryForkedCallShowInOneGallery(): void
    {
        $agentToolCallFork = new AgentToolCallFork();
        $agentToolCallFork->toolCalls = [
            $this->buildToolCall('call_1', 'generateImages', ['drive/901'], 'Generated · gpt-image'),
            $this->buildToolCall('call_2', 'generateImages', ['drive/902', 'drive/903']),
            $this->buildFailedToolCall('call_3', 'generateImages'),
            $this->buildToolCall('call_4', 'readDocument', []),
        ];
        $imageGalleryWidget = (new AgentToolCallForkJoinService())->buildGalleryOfForkedCalls($agentToolCallFork);

        self::assertNotNull($imageGalleryWidget);
        self::assertSame(['drive/901', 'drive/902', 'drive/903'], array_column($imageGalleryWidget->files, 'reference'));
        self::assertSame('3 new pictures · 1 failed', $imageGalleryWidget->title);
        self::assertFalse($imageGalleryWidget->awaitsOwnerInput());
        // the row holds references only: the pictures never enter the model's context
        self::assertLessThan(400, strlen($imageGalleryWidget->buildWidgetBlock()));
    }

    public function testNoGalleryWithoutAContribution(): void
    {
        $agentToolCallFork = new AgentToolCallFork();
        $agentToolCallFork->toolCalls = [$this->buildToolCall('call_1', 'readDocument', [])];
        self::assertNull((new AgentToolCallForkJoinService())->buildGalleryOfForkedCalls($agentToolCallFork));
    }

    public function testEachCallReservesItsEstimateAndTheOneBeyondTheBudgetIsRefused(): void
    {
        $agentToolCallForkJoinService = new class () extends AgentToolCallForkJoinService {
            protected function estimateToolCallCostInUSD(ToolCall $toolCall): ?float
            {
                return $toolCall->name === 'generateImages' ? 0.2 : null;
            }
        };
        $agentToolCallFork = new AgentToolCallFork();
        $agentToolCallFork->turnCostLeftInUSD = 0.5;
        self::assertNull($agentToolCallForkJoinService->reserveTurnCostOfToolCall($agentToolCallFork, $this->buildToolCall('call_1', 'generateImages', [])));
        self::assertNull($agentToolCallForkJoinService->reserveTurnCostOfToolCall($agentToolCallFork, $this->buildToolCall('call_2', 'generateImages', [])));
        self::assertNull($agentToolCallForkJoinService->reserveTurnCostOfToolCall($agentToolCallFork, $this->buildToolCall('call_3', 'readDocument', [])), 'a free call reserves nothing');
        $refusalText = $agentToolCallForkJoinService->reserveTurnCostOfToolCall($agentToolCallFork, $this->buildToolCall('call_4', 'generateImages', []));
        self::assertNotNull($refusalText);
        self::assertStringContainsString('Nothing was spent', $refusalText);
        self::assertEqualsWithDelta(0.1, $agentToolCallFork->turnCostLeftInUSD, 0.0001);

        $uncappedFork = new AgentToolCallFork();
        self::assertNull($agentToolCallForkJoinService->reserveTurnCostOfToolCall($uncappedFork, $this->buildToolCall('call_5', 'generateImages', [])), 'no cap, no reservation');
    }

    public function testAWidgetOfAParallelChildIsDictated(): void
    {
        $imageGalleryWidget = new ImageGalleryConversationWidget();
        $imageGalleryWidget->addFile('drive/901');
        $dictationNote = $imageGalleryWidget->buildDictationNote(ConversationWidgetDelivery::parallelChild(), 'Describe it.');
        self::assertStringContainsString('ran beside the other calls of your response', (string)$dictationNote);
        self::assertStringContainsString('drive/901', (string)$dictationNote);
    }

    /** @param string[] $galleryFileReferences */
    protected function buildToolCall(string $toolCallId, string $toolName, array $galleryFileReferences, ?string $galleryTitle = null): ToolCall
    {
        $toolCall = new ToolCall();
        $toolCall->toolCallId = $toolCallId;
        $toolCall->name = $toolName;
        $toolCall->status = AIConversationMessage::STATUS_COMPLETED;
        $toolCall->galleryFileReferences = $galleryFileReferences;
        $toolCall->galleryTitle = $galleryTitle;
        return $toolCall;
    }

    protected function buildFailedToolCall(string $toolCallId, string $toolName): ToolCall
    {
        $toolCall = $this->buildToolCall($toolCallId, $toolName, []);
        $toolCall->status = AIConversationMessage::STATUS_FAILED;
        return $toolCall;
    }
}
