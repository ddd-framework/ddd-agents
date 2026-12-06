<?php

declare(strict_types=1);

namespace DDD\Tests\Agents\Domain\AI\Entities\Conversations\Agent\RunReports;

use DDD\Domain\AI\Entities\Conversations\Agent\AgentRunTerminalReport;
use DDD\Domain\AI\Entities\Conversations\Messages\AIConversationMessage;
use DDD\Domain\AI\Entities\Conversations\Messages\AIConversationMessages;
use DDD\Tests\Agents\Support\UnitTestCase;

/**
 * A report that hands the turn to the owner (OWNER_REPORT_WITH_QUESTION: the template closing message, the budget
 * closing step's text) is a delivered report as content like the pause report: the late delivery never appends a
 * second one beside it and the e-mail body reads it.
 */
class OwnerReportContentSignalSourcesTest extends UnitTestCase
{
    public function testAReportWithAQuestionCountsAsTheRunsReportContent(): void
    {
        $messages = $this->messagesWithReportRow(AIConversationMessage::SIGNAL_SOURCE_OWNER_REPORT_WITH_QUESTION);

        self::assertTrue($messages->hasOwnerReportWithContentForRun(null));
        self::assertSame('The task is done.', $messages->getNewestOwnerReportMessage()?->message);
    }

    public function testThePauseReportStillCounts(): void
    {
        self::assertTrue($this->messagesWithReportRow(AIConversationMessage::SIGNAL_SOURCE_OWNER_REPORT)->hasOwnerReportWithContentForRun(null));
    }

    public function testAnOrdinaryAnswerIsNoReport(): void
    {
        $messages = $this->messagesWithReportRow(null);

        self::assertFalse($messages->hasOwnerReportWithContentForRun(null));
        self::assertNull($messages->getNewestOwnerReportMessage());
    }

    public function testThePlainReplyWithoutAPlanKeepsThePauseReportSource(): void
    {
        $agentRunTerminalReport = AgentRunTerminalReport::forStallGiveUp('I could not make progress.');

        self::assertSame(AIConversationMessage::SIGNAL_SOURCE_OWNER_REPORT, $agentRunTerminalReport->composeChatMessageSignalSource(null));
    }

    protected function messagesWithReportRow(?string $signalSource): AIConversationMessages
    {
        $messages = new AIConversationMessages();
        $ownerMessage = new AIConversationMessage();
        $ownerMessage->indexInConversation = 0;
        $ownerMessage->messageType = AIConversationMessage::MESSAGE_TEXT;
        $ownerMessage->role = AIConversationMessage::ROLE_USER;
        $ownerMessage->authorType = AIConversationMessage::AUTHOR_USER;
        $ownerMessage->message = 'Please do it.';
        $messages->add($ownerMessage);
        $reportMessage = new AIConversationMessage();
        $reportMessage->indexInConversation = 1;
        $reportMessage->messageType = AIConversationMessage::MESSAGE_TEXT;
        $reportMessage->role = AIConversationMessage::ROLE_ASSISTANT;
        $reportMessage->authorType = AIConversationMessage::AUTHOR_ASSISTANT;
        $reportMessage->message = 'The task is done.';
        $reportMessage->signalSource = $signalSource;
        $messages->add($reportMessage);
        return $messages;
    }
}
