<?php

declare(strict_types=1);

namespace DDD\Tests\Agents\Domain\AI\Entities\Conversations\Agent\Decisions;

use DDD\Domain\AI\Entities\Conversations\Agent\Decisions\AgentDecision;
use DDD\Domain\AI\Entities\Conversations\Agent\Decisions\AgentReplyLanguageDecision;
use DDD\Domain\AI\Entities\Conversations\AIConversation;
use DDD\Domain\AI\Entities\Conversations\Messages\AIConversationMessage;
use DDD\Domain\AI\Entities\Conversations\Messages\AIConversationMessages;
use DDD\Tests\Agents\Support\UnitTestCase;

/**
 * A turn without owner words keeps the conversation's reply language. The scenario: a German conversation (the
 * decision model stamped `de` on the owner's German message, the configured language is English), then a step click
 * (a signal, no owner row) and an owner row without words (an attachment alone): the next answers stay German. Only a
 * conversation without an applied decision falls back to the configured language, and an owner row WITH words is
 * decided anew (until then nothing is carried).
 */
class AgentReplyLanguageWithoutOwnerWordsTest extends UnitTestCase
{
    public function testAStepClickKeepsTheDecisionOfTheNewestOwnerMessage(): void
    {
        $conversation = $this->germanConversation([
            $this->signalRow('The owner clicked "Run" on step #680 (set image #17296 as the logo of sponsor #619850).'),
        ]);

        self::assertSame('de', $conversation->getAppliedReplyLanguageDecision()?->languageCode);
    }

    public function testAnOwnerRowWithoutWordsCarriesTheConversationsDecision(): void
    {
        $attachmentOnly = $this->germanConversation([
            $this->signalRow('The owner clicked "Run" on step #680.'),
            $this->ownerRow(''),
        ]);
        $blankText = $this->germanConversation([$this->ownerRow("  \n ")]);
        $notAText = $this->germanConversation([$this->ownerRow('drive/24267', AIConversationMessage::MESSAGE_SIGNAL)]);

        self::assertSame('de', $attachmentOnly->getAppliedReplyLanguageDecision()?->languageCode);
        self::assertSame('de', $blankText->getAppliedReplyLanguageDecision()?->languageCode);
        self::assertSame('de', $notAText->getAppliedReplyLanguageDecision()?->languageCode);
    }

    public function testAnOwnerRowWithWordsIsDecidedAnewAndCarriesNothing(): void
    {
        $conversation = $this->germanConversation([$this->ownerRow('please answer in English from now on')]);

        self::assertNull($conversation->getAppliedReplyLanguageDecision(), 'its own decision runs; the stamp of an earlier turn names no language for it');
    }

    public function testWithoutAnAppliedDecisionTheConfiguredLanguageStays(): void
    {
        $withoutDecision = $this->conversationOfRows([$this->ownerRow('Leg bitte die Sponsoren an.'), $this->ownerRow('')]);
        $fallbackOnly = $this->germanConversation([$this->ownerRow('')], AgentDecision::DECIDED_BY_SHADOW);

        self::assertNull($withoutDecision->getAppliedReplyLanguageDecision());
        self::assertNull($fallbackOnly->getAppliedReplyLanguageDecision(), 'a shadow stamp is a record, never carried');
    }

    public function testOnlyANewerOwnerRowWithoutWordsIsCarriedOver(): void
    {
        $decision = $this->decision(4, AgentDecision::DECIDED_BY_DECISION_MODEL);
        $olderRow = $this->ownerRow('');
        $olderRow->indexInConversation = 2;
        $newerRow = $this->ownerRow('');
        $newerRow->indexInConversation = 6;
        $newerRowWithWords = $this->ownerRow('Danke dir!');
        $newerRowWithWords->indexInConversation = 6;

        self::assertFalse(AgentReplyLanguageDecision::carriesOverOwnerRowWithoutWords($decision, $olderRow));
        self::assertTrue(AgentReplyLanguageDecision::carriesOverOwnerRowWithoutWords($decision, $newerRow));
        self::assertFalse(AgentReplyLanguageDecision::carriesOverOwnerRowWithoutWords($decision, $newerRowWithWords));
        self::assertTrue($this->ownerRow('Danke dir!')->carriesWords());
        self::assertFalse($this->ownerRow(' ')->carriesWords());
    }

    /**
     * Owner text "Leg bitte die Sponsoren aus der Liste an." at index 0, the agent's German answer at 1, the stamp `de`
     * of the decision model for index 0, then `$laterRows`.
     *
     * @param AIConversationMessage[] $laterRows
     */
    protected function germanConversation(array $laterRows, string $decidedBy = AgentDecision::DECIDED_BY_DECISION_MODEL): AIConversation
    {
        $conversation = $this->conversationOfRows(array_merge([
            $this->ownerRow('Leg bitte die Sponsoren aus der Liste an.'),
            $this->assistantRow('Sechs neue Sponsoren sind angelegt.'),
        ], $laterRows));
        $conversation->getOrCreateAgentWorkingState()->replyLanguageDecision = $this->decision(0, $decidedBy);
        return $conversation;
    }

    protected function decision(int $ownerMessageIndex, string $decidedBy): AgentReplyLanguageDecision
    {
        $replyLanguageDecision = new AgentReplyLanguageDecision();
        $replyLanguageDecision->ownerMessageIndex = $ownerMessageIndex;
        $replyLanguageDecision->decidedBy = $decidedBy;
        $replyLanguageDecision->languageCode = 'de';
        $replyLanguageDecision->source = AgentReplyLanguageDecision::SOURCE_WRITTEN;
        $replyLanguageDecision->configuredLanguageCode = 'en';
        return $replyLanguageDecision;
    }

    /** @param AIConversationMessage[] $rows */
    protected function conversationOfRows(array $rows): AIConversation
    {
        $messages = new AIConversationMessages();
        foreach ($rows as $indexInConversation => $row) {
            $row->indexInConversation = $indexInConversation;
            $messages->add($row);
        }
        $conversation = AIConversation::newInstance();
        $conversation->id = 912960;
        $conversation->messages = $messages;
        return $conversation;
    }

    protected function ownerRow(string $text, string $messageType = AIConversationMessage::MESSAGE_TEXT): AIConversationMessage
    {
        $message = self::instantiateWithoutConstructor(AIConversationMessage::class);
        $message->messageType = $messageType;
        $message->role = AIConversationMessage::ROLE_USER;
        $message->authorType = AIConversationMessage::AUTHOR_USER;
        $message->message = $text;
        return $message;
    }

    protected function assistantRow(string $text): AIConversationMessage
    {
        $message = self::instantiateWithoutConstructor(AIConversationMessage::class);
        $message->messageType = AIConversationMessage::MESSAGE_TEXT;
        $message->role = AIConversationMessage::ROLE_ASSISTANT;
        $message->authorType = AIConversationMessage::AUTHOR_ASSISTANT;
        $message->message = $text;
        return $message;
    }

    /** A step click as the platform stores it: a SIGNAL row of the system role, written by the agent side */
    protected function signalRow(string $text): AIConversationMessage
    {
        $message = self::instantiateWithoutConstructor(AIConversationMessage::class);
        $message->messageType = AIConversationMessage::MESSAGE_SIGNAL;
        $message->role = AIConversationMessage::ROLE_SYSTEM;
        $message->authorType = AIConversationMessage::AUTHOR_AGENT;
        $message->signalSource = 'STEP_CONFIRMATION';
        $message->message = $text;
        return $message;
    }
}
