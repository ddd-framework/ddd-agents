<?php

declare(strict_types=1);

namespace DDD\Tests\Agents\Domain\AI\Entities\Conversations\Widgets\Connections;

use DDD\Domain\AI\Entities\Conversations\Messages\AIConversationMessage;
use DDD\Domain\AI\Entities\Conversations\Widgets\ConnectionReleaseApprovalConversationWidget;
use DDD\Domain\AI\Entities\Conversations\Widgets\ConversationWidgetReaction;
use DDD\Domain\AI\Entities\Conversations\Widgets\WidgetBlocks;
use DDD\Tests\Agents\Domain\AI\Entities\Conversations\Widgets\ConversationWidgetTestRows;
use DDD\Tests\Agents\Support\UnitTestCase;

/**
 * The backend half of `web/src/widgets/ConnectionReleaseApprovalConversationWidget/connection-release-approval-widget-contract.json`:
 * every example sentence is read as the fixture says and is the one the class builds; a sentence of another level or
 * connection, or the same words typed, is no answer; an approval is found once and not after its applied signal.
 */
class ConnectionReleaseApprovalConversationWidgetTest extends UnitTestCase
{
    use ConversationWidgetTestRows;

    /** @return array<string, mixed> */
    protected static function readContract(): array
    {
        return json_decode((string)file_get_contents(dirname(__DIR__, 7) . '/web/src/widgets/ConnectionReleaseApprovalConversationWidget/connection-release-approval-widget-contract.json'), true, 512, JSON_THROW_ON_ERROR);
    }

    protected static function buildApprovalOfBlock(string $exampleBlock): ConnectionReleaseApprovalConversationWidget
    {
        $widgetBlock = WidgetBlocks::fromMarkdown($exampleBlock)->findFirstBlockOfTypes(ConnectionReleaseApprovalConversationWidget::WIDGET_TYPE);
        self::assertNotNull($widgetBlock);
        return ConnectionReleaseApprovalConversationWidget::fromWidgetBlock($widgetBlock);
    }

    public function testEveryContractSentenceIsReadAsTheFixtureSays(): void
    {
        $contract = self::readContract();
        self::assertSame(ConnectionReleaseApprovalConversationWidget::WIDGET_TYPE, $contract['wireName']);
        foreach ($contract['exampleReactions'] as $reactionNumber => $exampleReaction) {
            $releaseApproval = self::buildApprovalOfBlock($contract['exampleBlocks'][$exampleReaction['exampleBlock']]);
            $conversationWidgetReaction = ConversationWidgetReaction::fromMessage(
                self::buildSignalRow(10 + $reactionNumber, AIConversationMessage::SIGNAL_SOURCE_FRONTEND_WIDGET_CLICK, $exampleReaction['text'])
            );
            self::assertNotNull($conversationWidgetReaction);
            self::assertTrue($releaseApproval->isReactionToThisWidget($conversationWidgetReaction), $exampleReaction['text']);
            $releaseDecision = $releaseApproval->readAnswer($conversationWidgetReaction);
            self::assertNotNull($releaseDecision);
            self::assertSame($exampleReaction['isApproved'], $releaseDecision->isApproved);
            self::assertSame(!$exampleReaction['isApproved'], $releaseApproval->isDeclined($conversationWidgetReaction));
            self::assertSame(12, $releaseDecision->connectionId);
            self::assertSame(7, $releaseDecision->agentSpaceId);
            self::assertSame('SEND_WITH_APPROVAL', $releaseDecision->level);
            self::assertSame($exampleReaction['text'], $exampleReaction['isApproved'] ? $releaseApproval->buildApprovedSentence() : $releaseApproval->buildDeclinedSentence());
        }
    }

    public function testASentenceOfAnotherReleaseOrTypedWordsIsNoAnswer(): void
    {
        $contract = self::readContract();
        foreach ($contract['foreignReactions'] as $foreignReaction) {
            $releaseApproval = self::buildApprovalOfBlock($contract['exampleBlocks'][$foreignReaction['exampleBlock']]);
            $conversationWidgetReaction = ConversationWidgetReaction::fromMessage(
                self::buildSignalRow(30, AIConversationMessage::SIGNAL_SOURCE_FRONTEND_WIDGET_CLICK, $foreignReaction['text'])
            );
            self::assertNotNull($conversationWidgetReaction);
            self::assertFalse($releaseApproval->isReactionToThisWidget($conversationWidgetReaction), $foreignReaction['why']);
        }
        $releaseApproval = self::buildApprovalOfBlock($contract['exampleBlocks'][0]);
        $typedReaction = ConversationWidgetReaction::fromMessage(self::buildOwnerTextRow(31, $contract['exampleReactions'][0]['text']));
        self::assertNotNull($typedReaction);
        self::assertFalse($releaseApproval->isReactionToThisWidget($typedReaction), 'only the widget click counts');
    }

    public function testTheApprovalIsFoundOnceAndNotAfterItsAppliedSignal(): void
    {
        $contract = self::readContract();
        $approvalRow = self::buildToolRow(3, $contract['exampleBlocks'][0], 'proposeConnectionPermission');
        $approvedClick = self::buildSignalRow(4, AIConversationMessage::SIGNAL_SOURCE_FRONTEND_WIDGET_CLICK, $contract['exampleReactions'][0]['text']);
        $releaseDecision = ConnectionReleaseApprovalConversationWidget::findUnappliedApproval(self::buildMessages(self::buildOwnerTextRow(1, 'Send it'), $approvalRow, $approvedClick));
        self::assertNotNull($releaseDecision);
        self::assertTrue($releaseDecision->isApproved);

        $appliedSignal = self::buildSignalRow(5, AIConversationMessage::SIGNAL_SOURCE_OWNER_WIDGET_EDIT_APPLIED, 'The owner released MAIL.');
        self::assertNull(ConnectionReleaseApprovalConversationWidget::findUnappliedApproval(self::buildMessages($approvalRow, $approvedClick, $appliedSignal)), 'applied once');

        $declinedClick = self::buildSignalRow(4, AIConversationMessage::SIGNAL_SOURCE_FRONTEND_WIDGET_CLICK, $contract['exampleReactions'][1]['text']);
        self::assertNull(ConnectionReleaseApprovalConversationWidget::findUnappliedApproval(self::buildMessages($approvalRow, $declinedClick)), 'a no changes nothing');
        self::assertNull(ConnectionReleaseApprovalConversationWidget::findUnappliedApproval(self::buildMessages($approvedClick)), 'no proposal shown, no change');
        self::assertTrue(ConnectionReleaseApprovalConversationWidget::IS_WRITTEN_BY_TOOLS_ONLY);
    }
}
