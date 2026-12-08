<?php

declare(strict_types=1);

namespace DDD\Tests\Agents\Domain\AI\Services\Conversations\Summaries;

use DDD\Domain\AI\Entities\Conversations\AIConversation;
use DDD\Domain\AI\Repo\Argus\Conversations\ArgusAIConversationSummary;
use DDD\Domain\AI\Services\AgentSpaces\AgentSpacesService;
use DDD\Tests\Agents\Support\IntegrationTestCase;

/**
 * The display summary is written in the user's interface language, not in the language the conversation's first
 * messages happen to be written in: the language the conversation confirmed, else the language of its space (an
 * application's `AgentSpace::findLanguageCode()`); only when neither is known the conversation's own language.
 */
class DisplaySummaryLanguageTest extends IntegrationTestCase
{
    public function testTheConfirmedInterfaceLanguageBindsTheSummaryOfAConversationWrittenInAnotherLanguage(): void
    {
        $conversation = DisplaySummaryTestConversations::buildStoredConversationWithRows(
            DisplaySummaryTestConversations::buildOwnerText('Bună ziua, am nevoie de ajutor cu ofertele.'),
        );
        $conversation->agentSpace = null;
        $conversation->getOrCreateAgentWorkingState()->interfaceLanguageConfirmedCode = 'de';

        $promptText = $this->buildSummaryPromptText($conversation);

        self::assertStringContainsString('Write title, text and outcome in the language with the code "de"', $promptText);
        self::assertStringNotContainsString('{%SUMMARY_LANGUAGE%}', $promptText);
    }

    public function testTheLanguageOfTheSpaceIsTheInterfaceLanguageWhenTheConversationConfirmedNone(): void
    {
        $conversation = DisplaySummaryTestConversations::buildStoredConversationWithRows(
            DisplaySummaryTestConversations::buildOwnerText('Bună ziua'),
        );
        $conversation->agentSpace = new DisplaySummaryLanguageGermanAgentSpace();

        self::assertSame('de', (new AgentSpacesService())->findKnownUserLanguageCode($conversation));
        self::assertStringContainsString('the language with the code "de"', $this->buildSummaryPromptText($conversation));
    }

    public function testWithoutAKnownInterfaceLanguageTheSummaryFollowsTheConversation(): void
    {
        $conversation = DisplaySummaryTestConversations::buildStoredConversationWithRows(
            DisplaySummaryTestConversations::buildOwnerText('Bună ziua'),
        );
        $conversation->agentSpace = null;

        self::assertNull((new AgentSpacesService())->findKnownUserLanguageCode($conversation));
        $promptText = $this->buildSummaryPromptText($conversation);
        self::assertStringContainsString('Write title, text and outcome in ' . ArgusAIConversationSummary::SUMMARY_LANGUAGE_OF_THE_CONVERSATION, $promptText);
    }

    protected function buildSummaryPromptText(AIConversation $conversation): string
    {
        $summarizer = ArgusAIConversationSummary::newInstance();
        $summarizerParent = $conversation;
        $summarizer->setParent($summarizerParent);
        return $summarizer->getAIPromptWithParametersApplied()->getPromptTextWithParametersApplied();
    }
}
