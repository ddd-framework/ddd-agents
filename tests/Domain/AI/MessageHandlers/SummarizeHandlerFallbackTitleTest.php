<?php

declare(strict_types=1);

namespace DDD\Tests\Agents\Domain\AI\MessageHandlers;

use DDD\Domain\AI\MessageHandlers\AIConversationSummarizeMessage;
use DDD\Domain\AI\Services\Conversations\AIConversationsService;
use DDD\Tests\Agents\Domain\AI\Services\Conversations\Summaries\DisplaySummaryTestConversations;
use DDD\Tests\Agents\Support\IntegrationTestCase;
use RuntimeException;

/**
 * A summarize job that fails gives a conversation without a title the fallback title from the owner's words — also
 * when the failure comes before or around the model call (the service stores the fallback only for a failed model
 * call); a stored title is never replaced.
 */
class SummarizeHandlerFallbackTitleTest extends IntegrationTestCase
{
    public function testAJobFailingBeforeTheModelCallStoresTheFallbackTitle(): void
    {
        $aIConversationsService = new AIConversationsServiceFailingSummarizeJobDouble();
        $aIConversationsService->conversationToFind = DisplaySummaryTestConversations::buildStoredConversationWithRows(
            DisplaySummaryTestConversations::buildOwnerText('Plan the spring campaign'),
        );
        $aIConversationsService->jobFailure = new RuntimeException('preload failed');
        $this->replaceService(AIConversationsService::class, $aIConversationsService);

        (new SummarizeHandlerWithoutAuthDouble())(new AIConversationSummarizeMessage(1));

        self::assertCount(1, $aIConversationsService->persistedSummaries);
        self::assertSame('Plan the spring campaign', $aIConversationsService->persistedSummaries[0]->title);
    }

    public function testAFailedModelCallStoresTheFallbackOnce(): void
    {
        $aIConversationsService = new AIConversationsServiceFailingSummarizeJobDouble();
        $aIConversationsService->conversationToFind = DisplaySummaryTestConversations::buildStoredConversationWithRows(
            DisplaySummaryTestConversations::buildOwnerText('Show me last week'),
        );
        $aIConversationsService->modelFailure = new RuntimeException('AI Budget calculations are not possible without an Account set');
        $this->replaceService(AIConversationsService::class, $aIConversationsService);

        (new SummarizeHandlerWithoutAuthDouble())(new AIConversationSummarizeMessage(1));

        self::assertCount(1, $aIConversationsService->persistedSummaries, 'the fallback of the model failure, not a second one');
        self::assertSame('Show me last week', $aIConversationsService->persistedSummaries[0]->title);
    }
}
