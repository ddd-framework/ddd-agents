<?php

declare(strict_types=1);

namespace DDD\Tests\Agents\Domain\AI\Entities\Conversations\Widgets\Connections;

use DDD\Domain\AI\Entities\Conversations\Messages\AIConversationMessage;
use DDD\Domain\AI\Entities\Conversations\Widgets\ConversationWidgetReaction;
use DDD\Domain\AI\Entities\Conversations\Widgets\MailMessagesConversationWidget;
use DDD\Domain\AI\Entities\Conversations\Widgets\MailMessagesPick;
use DDD\Domain\AI\Entities\Conversations\Widgets\WidgetBlocks;
use DDD\Tests\Agents\Domain\AI\Entities\Conversations\Widgets\ConversationWidgetTestRows;
use DDD\Tests\Agents\Support\UnitTestCase;

/**
 * The backend half of `web/src/widgets/MailMessagesConversationWidget/mail-messages-widget-contract.json`: every
 * example block restores the list, every example sentence is read as the pick of the thread the fixture names (with
 * the list's connection) and is the one the class builds; a thread the list does not hold, a longer text, another
 * widget's sentence or the same words typed are no answer. The pick never declines and the list never waits for it.
 */
class MailMessagesPickContractTest extends UnitTestCase
{
    use ConversationWidgetTestRows;

    /** @return array<string, mixed> */
    protected static function readContract(): array
    {
        return json_decode((string)file_get_contents(dirname(__DIR__, 7) . '/web/src/widgets/MailMessagesConversationWidget/mail-messages-widget-contract.json'), true, 512, JSON_THROW_ON_ERROR);
    }

    protected static function buildListOfBlock(string $exampleBlock): MailMessagesConversationWidget
    {
        $widgetBlock = WidgetBlocks::fromMarkdown($exampleBlock)->findFirstBlockOfTypes(MailMessagesConversationWidget::WIDGET_TYPE);
        self::assertNotNull($widgetBlock);
        return MailMessagesConversationWidget::fromWidgetBlock($widgetBlock);
    }

    public function testEveryContractSentenceIsReadAsTheFixtureSays(): void
    {
        $contract = self::readContract();
        self::assertSame(MailMessagesConversationWidget::WIDGET_TYPE, $contract['wireName']);
        self::assertFalse(MailMessagesConversationWidget::AWAITS_OWNER_INPUT, 'the pick is optional');
        foreach ($contract['exampleReactions'] as $reactionNumber => $exampleReaction) {
            $mailMessagesWidget = self::buildListOfBlock($contract['exampleBlocks'][$exampleReaction['exampleBlock']]);
            $conversationWidgetReaction = ConversationWidgetReaction::fromMessage(
                self::buildSignalRow(10 + $reactionNumber, AIConversationMessage::SIGNAL_SOURCE_FRONTEND_WIDGET_CLICK, $exampleReaction['text'])
            );
            self::assertNotNull($conversationWidgetReaction);
            self::assertTrue($mailMessagesWidget->isReactionToThisWidget($conversationWidgetReaction), $exampleReaction['text']);
            $mailMessagesPick = $mailMessagesWidget->readAnswer($conversationWidgetReaction);
            self::assertInstanceOf(MailMessagesPick::class, $mailMessagesPick);
            self::assertSame($exampleReaction['threadId'], $mailMessagesPick->threadId);
            self::assertSame(12, $mailMessagesPick->connectionId);
            self::assertSame(10 + $reactionNumber, $mailMessagesPick->reactionIndexInConversation);
            self::assertFalse($mailMessagesWidget->isDeclined($conversationWidgetReaction));
            self::assertSame($exampleReaction['text'], $mailMessagesWidget->buildPickSentence($exampleReaction['threadId']));
        }
    }

    public function testAForeignThreadALongerTextOrTypedWordsAreNoAnswer(): void
    {
        $contract = self::readContract();
        foreach ($contract['foreignReactions'] as $foreignReaction) {
            $mailMessagesWidget = self::buildListOfBlock($contract['exampleBlocks'][$foreignReaction['exampleBlock']]);
            $conversationWidgetReaction = ConversationWidgetReaction::fromMessage(
                self::buildSignalRow(30, AIConversationMessage::SIGNAL_SOURCE_FRONTEND_WIDGET_CLICK, $foreignReaction['text'])
            );
            self::assertNotNull($conversationWidgetReaction);
            self::assertFalse($mailMessagesWidget->isReactionToThisWidget($conversationWidgetReaction), $foreignReaction['why']);
            self::assertNull($mailMessagesWidget->readAnswer($conversationWidgetReaction), $foreignReaction['why']);
        }
        $mailMessagesWidget = self::buildListOfBlock($contract['exampleBlocks'][0]);
        $typedReaction = ConversationWidgetReaction::fromMessage(self::buildOwnerTextRow(31, $contract['exampleReactions'][0]['text']));
        self::assertNotNull($typedReaction);
        self::assertFalse($mailMessagesWidget->isReactionToThisWidget($typedReaction), 'only the widget click counts, not the same words typed');
    }

    public function testTheListNamesEachThreadOnceAndSkipsMailsWithoutOne(): void
    {
        $mailMessagesWidget = self::buildListOfBlock(self::readContract()['exampleBlocks'][0]);
        self::assertSame(['18c2f0a9d1e2b3c4', '18c1e7d2a0b4c6e7', '4711'], $mailMessagesWidget->getThreadIds());
        $mailMessagesWidget->messages[] = ['messageId' => 'm9', 'threadId' => '4711'];
        $mailMessagesWidget->messages[] = ['messageId' => 'm10'];
        self::assertSame(['18c2f0a9d1e2b3c4', '18c1e7d2a0b4c6e7', '4711'], $mailMessagesWidget->getThreadIds());
        self::assertNull(MailMessagesConversationWidget::readPickSentence('User picked the mail thread a b on the MailMessages widget.'));
    }
}
