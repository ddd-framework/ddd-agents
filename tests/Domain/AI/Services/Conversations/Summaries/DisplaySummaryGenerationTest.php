<?php

declare(strict_types=1);

namespace DDD\Tests\Agents\Domain\AI\Services\Conversations\Summaries;

use DDD\Domain\AI\Entities\Conversations\AIConversation;
use DDD\Domain\AI\Entities\Conversations\AIConversationSummary;
use DDD\Tests\Agents\Support\UnitTestCase;
use RuntimeException;

/**
 * Why history cards stayed empty, and what keeps them filled: a conversation without text costs no model call and
 * gets no summary; a model answer without title or text, a failed model call and a refused scope each leave the
 * conversation with the fallback title from the owner's first words (stale by design, so the next settle asks the
 * model again); a stored summary and a title edited by hand are never replaced by a fallback.
 */
class DisplaySummaryGenerationTest extends UnitTestCase
{
    public function testAConversationWithoutOwnerOrAssistantTextHasNothingToSummarize(): void
    {
        $conversation = DisplaySummaryTestConversations::buildStoredConversationWithRows(
            DisplaySummaryTestConversations::buildSystemSignal('In-app call started'),
        );
        $aIConversationsService = new AIConversationsServiceDisplaySummaryDouble();

        self::assertFalse($conversation->hasContentForDisplaySummary());
        self::assertNull($conversation->buildFallbackDisplaySummary());
        $aIConversationsService->generateAndPersistSummary($conversation);

        self::assertSame(0, $aIConversationsService->modelCallCount, 'no model call for an empty conversation');
        self::assertSame([], $aIConversationsService->persistedSummaries);
    }

    public function testTheFallbackTakesTheOwnersFirstWordsShortenedAtAWordBoundary(): void
    {
        $conversation = DisplaySummaryTestConversations::buildStoredConversationWithRows(
            DisplaySummaryTestConversations::buildAssistantText('Hello, how can I help?'),
            DisplaySummaryTestConversations::buildOwnerText("Please   prepare the weekly offers for the spring campaign of all three shops and check the prices\nsecond line"),
        );

        $fallbackSummary = $conversation->buildFallbackDisplaySummary();

        self::assertNotNull($fallbackSummary);
        self::assertSame('Please prepare the weekly offers for the spring campaign…', $fallbackSummary->title);
        self::assertLessThanOrEqual(AIConversation::FALLBACK_DISPLAY_SUMMARY_TITLE_MAX_CHARACTERS, mb_strlen($fallbackSummary->title));
        self::assertSame('Please prepare the weekly offers for the spring campaign of all three shops and check the prices second line', $fallbackSummary->text);
        self::assertNull($fallbackSummary->coveredUpToMessageIndex, 'no marker: the conversation stays stale');
        self::assertFalse($fallbackSummary->manuallyEdited);
    }

    public function testWithoutAnOwnerTextTheFallbackTakesTheAssistantsFirstAnswer(): void
    {
        $conversation = DisplaySummaryTestConversations::buildStoredConversationWithRows(
            DisplaySummaryTestConversations::buildSystemSignal('scheduled run'),
            DisplaySummaryTestConversations::buildAssistantText('Weekly report: 12 new reviews'),
        );

        self::assertTrue($conversation->hasContentForDisplaySummary());
        self::assertSame('Weekly report: 12 new reviews', $conversation->buildFallbackDisplaySummary()?->title);
    }

    public function testTheModelsSummaryIsStoredWithItsCoverageMarker(): void
    {
        $conversation = DisplaySummaryTestConversations::buildStoredConversationWithRows(
            DisplaySummaryTestConversations::buildOwnerText('Wie viele Bewertungen habe ich?'),
            DisplaySummaryTestConversations::buildAssistantText('Sie haben 12 neue Bewertungen.'),
        );
        $aIConversationsService = new AIConversationsServiceDisplaySummaryDouble();
        $aIConversationsService->scriptedModelSummary = $this->buildModelSummary('Neue Bewertungen', 'Frage nach neuen Bewertungen');

        $aIConversationsService->generateAndPersistSummary($conversation);

        self::assertCount(1, $aIConversationsService->persistedSummaries);
        self::assertSame('Neue Bewertungen', $aIConversationsService->persistedSummaries[0]->title);
        self::assertSame(1, $aIConversationsService->persistedSummaries[0]->coveredUpToMessageIndex);
        self::assertFalse($conversation->isDisplaySummaryStale());
    }

    public function testAModelAnswerWithoutTitleOrTextLeavesTheFallbackTitleAndTheConversationStale(): void
    {
        $conversation = DisplaySummaryTestConversations::buildStoredConversationWithRows(
            DisplaySummaryTestConversations::buildOwnerText('Find me a strategy to get rich'),
        );
        $aIConversationsService = new AIConversationsServiceDisplaySummaryDouble();
        $aIConversationsService->scriptedModelSummary = $this->buildModelSummary('  ', 'text without a title');

        $aIConversationsService->generateAndPersistSummary($conversation);

        self::assertSame(1, $aIConversationsService->modelCallCount);
        self::assertCount(1, $aIConversationsService->persistedSummaries);
        self::assertSame('Find me a strategy to get rich', $aIConversationsService->persistedSummaries[0]->title);
        self::assertTrue($conversation->isDisplaySummaryStale(), 'the next settle asks the model again');
    }

    public function testAFailedModelCallStoresTheFallbackAndThenThrows(): void
    {
        $conversation = DisplaySummaryTestConversations::buildStoredConversationWithRows(
            DisplaySummaryTestConversations::buildOwnerText('Show me last week'),
        );
        $aIConversationsService = new AIConversationsServiceDisplaySummaryDouble();
        $aIConversationsService->modelFailure = new RuntimeException('budget exceeded');

        try {
            $aIConversationsService->generateAndPersistSummary($conversation);
            self::fail('the error goes on to the caller');
        } catch (RuntimeException $modelFailure) {
            self::assertSame('budget exceeded', $modelFailure->getMessage());
        }
        self::assertSame('Show me last week', $aIConversationsService->persistedSummaries[0]->title ?? null);
    }

    public function testAStoredSummaryIsNeverReplacedByAFallback(): void
    {
        $conversation = DisplaySummaryTestConversations::buildStoredConversationWithRows(
            DisplaySummaryTestConversations::buildOwnerText('first question'),
            DisplaySummaryTestConversations::buildAssistantText('answer'),
            DisplaySummaryTestConversations::buildOwnerText('second question'),
        );
        $storedSummary = $this->buildModelSummary('Stored title', 'stored text');
        $storedSummary->coveredUpToMessageIndex = 1;
        $conversation->summary = $storedSummary;
        $aIConversationsService = new AIConversationsServiceDisplaySummaryDouble();
        $aIConversationsService->scriptedModelSummary = new AIConversationSummary();

        $aIConversationsService->generateAndPersistSummary($conversation);

        self::assertSame(1, $aIConversationsService->modelCallCount, 'stale: the model is asked');
        self::assertSame([], $aIConversationsService->persistedSummaries);
        self::assertSame('Stored title', $conversation->summary->title);
        self::assertFalse($aIConversationsService->persistFallbackSummaryWhenNoneIsStored($conversation, 'suppressed'));
    }

    public function testATitleEditedByHandIsNeverRefreshedNorRebuilt(): void
    {
        $conversation = DisplaySummaryTestConversations::buildStoredConversationWithRows(
            DisplaySummaryTestConversations::buildOwnerText('a question'),
            DisplaySummaryTestConversations::buildAssistantText('an answer'),
        );
        $manualSummary = new AIConversationSummary();
        $manualSummary->editTitleManually('My title');
        $conversation->summary = $manualSummary;
        $aIConversationsService = new AIConversationsServiceDisplaySummaryDouble();

        $aIConversationsService->generateAndPersistSummary($conversation);
        $aIConversationsService->generateAndPersistSummary($conversation, forceFullRebuild: true);

        self::assertSame(0, $aIConversationsService->modelCallCount);
        self::assertSame([], $aIConversationsService->persistedSummaries);
    }

    protected function buildModelSummary(string $title, string $text): AIConversationSummary
    {
        $modelSummary = new AIConversationSummary();
        $modelSummary->title = $title;
        $modelSummary->text = $text;
        return $modelSummary;
    }
}
