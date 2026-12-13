<?php

declare(strict_types=1);

namespace DDD\Tests\Agents\Domain\AI\Services\Files\ToolRunSets;

use DDD\Domain\AI\Entities\Conversations\AIConversation;
use PHPUnit\Framework\TestCase;

/**
 * The turn of a set item takes the provider call the set run started ahead for it: ONE provider call and ONE booking
 * per picture. A named folder asks for its picture type on both sides; a request the turn builds otherwise (a drift
 * between how the start and the tool build it) still takes the started call and never calls the provider again.
 */
class TurnTakesTheCallStartedAheadOnceTest extends TestCase
{
    protected const int TOOL_RUN_CONVERSATION_ID = 7;

    public function testAPictureOfANamedFolderIsCalledAndBookedOnce(): void
    {
        $imageGenerationService = new FingerprintingSetRunImageGenerationService();
        $toolArguments = ['prompt' => 'a red bicycle', 'fileName' => 'bicycle', 'folder' => 'work/flashcards/img'];

        $this->startAheadAndSettle($imageGenerationService, $toolArguments);
        $imageGenerationService->runToolRunTurnCall(self::TOOL_RUN_CONVERSATION_ID, $toolArguments);

        $fakeProviderImageGenerationService = $imageGenerationService->fakeProviderImageGenerationService;
        self::assertSame(['png'], $fakeProviderImageGenerationService->fakeAdapter->startedOutputFormats, 'the call started ahead asks for the folder\'s picture type');
        self::assertSame(1, $fakeProviderImageGenerationService->fakeAdapter->startedCallCount);
        self::assertSame(0, $fakeProviderImageGenerationService->fakeAdapter->synchronousCallCount, 'the turn calls the provider no second time');
        self::assertSame(1, array_sum($fakeProviderImageGenerationService->recordingLedger->bookingCountByConversationId), 'one booking');
    }

    public function testARequestTheTurnBuildsOtherwiseStillTakesTheStartedCall(): void
    {
        $imageGenerationService = new FingerprintingSetRunImageGenerationService();

        $this->startAheadAndSettle($imageGenerationService, ['prompt' => 'a red bicycle', 'quality' => 'high']);
        // the turn resolves another quality than the start did (e.g. a quality the start did not see)
        $imageGenerationService->runToolRunTurnCall(self::TOOL_RUN_CONVERSATION_ID, ['prompt' => 'a red bicycle', 'quality' => 'low']);

        $fakeProviderImageGenerationService = $imageGenerationService->fakeProviderImageGenerationService;
        self::assertSame(1, $fakeProviderImageGenerationService->fakeAdapter->startedCallCount);
        self::assertSame(0, $fakeProviderImageGenerationService->fakeAdapter->synchronousCallCount, 'the started call is the tool run\'s one call');
        self::assertSame(1, array_sum($fakeProviderImageGenerationService->recordingLedger->bookingCountByConversationId), 'the picture is paid once');
        self::assertNull($imageGenerationService->findImageCallStartedAhead(self::TOOL_RUN_CONVERSATION_ID), 'the call was taken');
    }

    public function testWithoutACallStartedAheadTheTurnCallsTheProviderItself(): void
    {
        $imageGenerationService = new FingerprintingSetRunImageGenerationService();

        $imageGenerationService->runToolRunTurnCall(self::TOOL_RUN_CONVERSATION_ID, ['prompt' => 'a red bicycle']);

        self::assertSame(1, $imageGenerationService->fakeProviderImageGenerationService->fakeAdapter->synchronousCallCount);
        self::assertSame(0, $imageGenerationService->fakeProviderImageGenerationService->fakeAdapter->startedCallCount);
    }

    protected function startAheadAndSettle(FingerprintingSetRunImageGenerationService $imageGenerationService, array $toolArguments): void
    {
        $toolRunConversation = new AIConversation();
        $toolRunConversation->id = self::TOOL_RUN_CONVERSATION_ID;
        $agentImageCallAhead = $imageGenerationService->startImageCallAheadOfToolRun($toolRunConversation, 'generateImages', $toolArguments);
        self::assertNotNull($agentImageCallAhead);
        self::assertNull($agentImageCallAhead->startRefusal, (string)$agentImageCallAhead->startRefusal?->getMessage());
        $imageGenerationService->waitForImageCallsStartedAhead(1.0);
        self::assertTrue($agentImageCallAhead->isSettled());
    }
}
