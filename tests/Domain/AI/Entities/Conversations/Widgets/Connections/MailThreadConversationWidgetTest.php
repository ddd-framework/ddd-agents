<?php

declare(strict_types=1);

namespace DDD\Tests\Agents\Domain\AI\Entities\Conversations\Widgets\Connections;

use DDD\Domain\AI\Entities\Connections\Adapters\AgentConnectionMailMessages;
use DDD\Domain\AI\Entities\Conversations\Widgets\MailThreadConversationWidget;
use DDD\Domain\AI\Entities\Conversations\Widgets\WidgetBlocks;
use DDD\Tests\Agents\Support\Connections\MailWidgetTestMessages;
use DDD\Tests\Agents\Support\UnitTestCase;

/**
 * The thread snapshot: its mails oldest first with the newest last, the newest 15 kept and the older ones counted,
 * each body cut to 4 000 characters and marked, the attachments by name, type and size, the thread's link.
 */
class MailThreadConversationWidgetTest extends UnitTestCase
{
    use MailWidgetTestMessages;

    public function testTheMailsAreOldestFirstWithTheirAttachmentsAndTheThreadsLink(): void
    {
        $mailMessages = new AgentConnectionMailMessages();
        $newerMessage = self::buildMailMessage('m2', '2026-12-07T09:12:00+01:00');
        $newerMessage->addAttachment(self::buildAttachment('2', 'sketch.pdf'));
        $newerMessage->cc = ['team@example.org'];
        $olderMessage = self::buildMailMessage('m1', '2026-11-25T10:00:00+01:00');
        $olderMessage->subject = 'Wedding cake';
        $mailMessages->add($newerMessage);
        $mailMessages->add($olderMessage);
        $mailThreadWidget = MailThreadConversationWidget::forThread(self::buildMailConnection(), 'thread-1', $mailMessages);

        $fields = WidgetBlocks::fromMarkdown($mailThreadWidget->buildWidgetBlock())->findFirstBlockOfTypes(MailThreadConversationWidget::WIDGET_TYPE)?->getFieldsAsArray() ?? [];
        self::assertSame(['type', 'connectionId', 'connection', 'connectionAddress', 'provider', 'threadId', 'subject', 'messages', 'webLink', 'readAt'], array_keys($fields));
        self::assertSame('thread-1', $fields['threadId']);
        self::assertSame('Wedding cake', $fields['subject'], 'the subject of the first mail');
        self::assertSame(['m1', 'm2'], array_column($fields['messages'], 'messageId'), 'the newest last');
        self::assertSame([['fileName' => 'sketch.pdf', 'mimeType' => 'application/pdf', 'sizeBytes' => 245760, 'fileReference' => 'mail/12-m2-2']], $fields['messages'][1]['attachments'], 'since 0.41.0 with the reference the file viewer opens');
        self::assertSame(['team@example.org'], $fields['messages'][1]['cc']);
        self::assertSame("Hello Anna,\n\nthank you for the offer.", $fields['messages'][1]['bodyText']);
        self::assertFalse($fields['messages'][1]['isTruncated']);
        self::assertSame('Lena Berg', $fields['messages'][1]['fromName']);
        self::assertSame('https://mail.example.org/thread/thread-1', $fields['webLink']);
    }

    public function testFifteenNewestMailsAndACutBodyAtMost(): void
    {
        $mailMessages = new AgentConnectionMailMessages();
        for ($mailNumber = 1; $mailNumber <= 18; $mailNumber++) {
            $mailMessage = self::buildMailMessage('m' . $mailNumber, sprintf('2026-12-%02dT09:00:00+01:00', $mailNumber));
            $mailMessage->bodyText = str_repeat('x', 5000);
            $mailMessages->add($mailMessage);
        }
        $mailThreadWidget = MailThreadConversationWidget::forThread(self::buildMailConnection(), 'thread-1', $mailMessages);

        self::assertCount(MailThreadConversationWidget::MAXIMUM_MESSAGES, $mailThreadWidget->messages);
        self::assertSame(3, $mailThreadWidget->omittedMessageCount, 'the three oldest are left out');
        self::assertSame('m4', $mailThreadWidget->messages[0]['messageId']);
        self::assertSame('m18', $mailThreadWidget->messages[14]['messageId']);
        self::assertSame(MailThreadConversationWidget::MAXIMUM_BODY_CHARACTERS, mb_strlen($mailThreadWidget->messages[0]['bodyText']));
        self::assertTrue($mailThreadWidget->messages[0]['isTruncated']);
        $fields = WidgetBlocks::fromMarkdown($mailThreadWidget->buildWidgetBlock())->findFirstBlockOfTypes(MailThreadConversationWidget::WIDGET_TYPE)?->getFieldsAsArray() ?? [];
        self::assertSame(3, $fields['omittedMessageCount']);
    }

    public function testATextWithMarkupStaysTextInTheBlock(): void
    {
        $mailMessages = new AgentConnectionMailMessages();
        $mailMessage = self::buildMailMessage('m1');
        $mailMessage->bodyText = 'Look <img src=x onerror=alert(1)> here';
        $mailMessage->webLink = null;
        $mailMessages->add($mailMessage);
        $mailThreadWidget = MailThreadConversationWidget::forThread(self::buildMailConnection(), 'thread-1', $mailMessages);
        self::assertSame('Look <img src=x onerror=alert(1)> here', $mailThreadWidget->messages[0]['bodyText'], 'the block keeps the text as it is; the component shows it as text');
        self::assertNull($mailThreadWidget->webLink);
        $fields = WidgetBlocks::fromMarkdown($mailThreadWidget->buildWidgetBlock())->findFirstBlockOfTypes(MailThreadConversationWidget::WIDGET_TYPE)?->getFieldsAsArray() ?? [];
        self::assertArrayNotHasKey('webLink', $fields);
        self::assertArrayNotHasKey('omittedMessageCount', $fields);
    }
}
