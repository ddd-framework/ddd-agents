<?php

declare(strict_types=1);

namespace DDD\Tests\Agents\Domain\AI\Entities\Conversations\Widgets\Connections;

use DDD\Domain\AI\Entities\Connections\Adapters\AgentConnectionMailMessages;
use DDD\Domain\AI\Entities\Conversations\Widgets\MailMessagesConversationWidget;
use DDD\Domain\AI\Entities\Conversations\Widgets\WidgetBlocks;
use DDD\Infrastructure\Base\DateTime\DateTime;
use DDD\Tests\Agents\Support\Connections\MailWidgetTestMessages;
use DDD\Tests\Agents\Support\UnitTestCase;

/**
 * The search snapshot: the connection's chip and the "as of" time around the mails, each mail's fields as the
 * component reads them, the caps (20 mails, 5 recipients, a 300-character snippet) and the "more" mark.
 */
class MailMessagesConversationWidgetTest extends UnitTestCase
{
    use MailWidgetTestMessages;

    public function testTheBlockCarriesTheChipTheMailsAndTheMomentOfTheRead(): void
    {
        $mailMessages = new AgentConnectionMailMessages();
        $mailMessage = self::buildMailMessage('m1');
        $mailMessage->addAttachment(self::buildAttachment('2', 'sketch.pdf'));
        $mailMessages->add($mailMessage);
        $mailMessagesWidget = MailMessagesConversationWidget::forSearch(self::buildMailConnection(), ' is:unread ', $mailMessages, false, DateTime::fromString('2026-12-07T09:40:00+00:00'));

        $fields = WidgetBlocks::fromMarkdown($mailMessagesWidget->buildWidgetBlock())->findFirstBlockOfTypes(MailMessagesConversationWidget::WIDGET_TYPE)?->getFieldsAsArray() ?? [];
        self::assertSame(['type', 'connectionId', 'connection', 'connectionAddress', 'provider', 'query', 'messages', 'hasMore', 'readAt'], array_keys($fields));
        self::assertSame(12, $fields['connectionId']);
        self::assertSame('Anna (Google)', $fields['connection']);
        self::assertSame('anna@example.org', $fields['connectionAddress']);
        self::assertSame('GOOGLE', $fields['provider']);
        self::assertSame('is:unread', $fields['query']);
        self::assertFalse($fields['hasMore']);
        self::assertSame('2026-12-07T09:40:00+00:00', (new \DateTimeImmutable($fields['readAt']))->setTimezone(new \DateTimeZone('UTC'))->format(DATE_ATOM));
        self::assertSame([
            'messageId' => 'm1',
            'threadId' => 'thread-1',
            'from' => 'lena@example.org',
            'fromName' => 'Lena Berg',
            'to' => ['anna@example.org'],
            'subject' => 'Offer for the wedding cake',
            'snippet' => 'Thank you for the offer',
            'sentAt' => $mailMessage->sentAt?->format(DateTime::ATOM),
            'isUnread' => true,
            'hasAttachments' => true,
            'senderAuthenticated' => true,
            'webLink' => 'https://mail.example.org/thread/thread-1',
        ], $fields['messages'][0]);
        $restoredWidget = MailMessagesConversationWidget::fromWidgetBlock(WidgetBlocks::fromMarkdown($mailMessagesWidget->buildWidgetBlock())->findFirstBlockOfTypes(MailMessagesConversationWidget::WIDGET_TYPE));
        self::assertCount(1, $restoredWidget->messages);
        self::assertTrue(MailMessagesConversationWidget::IS_WRITTEN_BY_TOOLS_ONLY, 'the model never writes it');
    }

    public function testTheHeadlineInTheOwnersWordsFollowsTheChipOnOneLineAndCut(): void
    {
        $mailMessagesWidget = MailMessagesConversationWidget::forSearch(self::buildMailConnection(), 'is:unread', new AgentConnectionMailMessages(), false)
            ->withTitle("Unread mails\n · last 7 days");

        $block = WidgetBlocks::fromMarkdown($mailMessagesWidget->buildWidgetBlock())->findFirstBlockOfTypes(MailMessagesConversationWidget::WIDGET_TYPE);
        $fields = $block?->getFieldsAsArray() ?? [];
        self::assertSame(['type', 'connectionId', 'connection', 'connectionAddress', 'provider', 'title', 'query', 'messages', 'hasMore', 'readAt'], array_keys($fields));
        self::assertSame('Unread mails · last 7 days', $fields['title']);
        self::assertSame('Unread mails · last 7 days', MailMessagesConversationWidget::fromWidgetBlock($block)->title, 'the stored block keeps it');
        self::assertSame(MailMessagesConversationWidget::MAX_TITLE_CHARACTERS, mb_strlen((string)$mailMessagesWidget->withTitle(str_repeat('ä', 300))->title));
        self::assertNull($mailMessagesWidget->withTitle('   ')->title, 'a blank headline is none');
    }

    public function testTwentyMailsFiveRecipientsAndAShortSnippetAtMost(): void
    {
        $mailMessages = new AgentConnectionMailMessages();
        for ($mailNumber = 1; $mailNumber <= 23; $mailNumber++) {
            $mailMessage = self::buildMailMessage('m' . $mailNumber);
            $mailMessage->to = ['a@example.org', 'b@example.org', 'c@example.org', 'd@example.org', 'e@example.org', 'f@example.org', 'g@example.org'];
            $mailMessage->snippet = str_repeat('word ', 100) . "\n\nlast";
            $mailMessages->add($mailMessage);
        }
        $mailMessagesWidget = MailMessagesConversationWidget::forSearch(self::buildMailConnection(), '', $mailMessages, false);

        self::assertCount(MailMessagesConversationWidget::MAXIMUM_MESSAGES, $mailMessagesWidget->messages);
        self::assertTrue($mailMessagesWidget->hasMore, 'three mails beyond the cap are more');
        self::assertNull($mailMessagesWidget->query, 'an empty query is the newest mails');
        self::assertCount(5, $mailMessagesWidget->messages[0]['to']);
        self::assertSame(300, mb_strlen($mailMessagesWidget->messages[0]['snippet']));
        self::assertStringEndsWith('…', $mailMessagesWidget->messages[0]['snippet']);
        self::assertStringNotContainsString("\n", $mailMessagesWidget->messages[0]['snippet'], 'a snippet is one line');
    }

    public function testTheProviderSaysThereIsMoreAndAnEmptySearchIsAnEmptyList(): void
    {
        $mailMessagesWidget = MailMessagesConversationWidget::forSearch(self::buildMailConnection(), 'from:nobody', new AgentConnectionMailMessages(), true);
        self::assertSame([], $mailMessagesWidget->messages);
        self::assertTrue($mailMessagesWidget->hasMore);
        $fields = WidgetBlocks::fromMarkdown($mailMessagesWidget->buildWidgetBlock())->findFirstBlockOfTypes(MailMessagesConversationWidget::WIDGET_TYPE)?->getFieldsAsArray() ?? [];
        self::assertSame([], $fields['messages']);
    }

    public function testAMailWithoutADisplayNameOrALinkLeavesThemOut(): void
    {
        $mailMessage = self::buildMailMessage('m1');
        $mailMessage->applyFromHeader('plain@example.org');
        $mailMessage->webLink = null;
        $mailMessage->senderAuthenticated = false;
        $mailMessagesWidget = MailMessagesConversationWidget::forSearch(self::buildMailConnection(), '', new AgentConnectionMailMessages(), false);
        $mailMessagesWidget->addMessage($mailMessage);
        self::assertSame('plain@example.org', $mailMessagesWidget->messages[0]['from']);
        self::assertArrayNotHasKey('fromName', $mailMessagesWidget->messages[0]);
        self::assertArrayNotHasKey('webLink', $mailMessagesWidget->messages[0]);
        self::assertFalse($mailMessagesWidget->messages[0]['senderAuthenticated']);
    }
}
