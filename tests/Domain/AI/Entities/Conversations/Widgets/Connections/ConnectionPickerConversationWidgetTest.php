<?php

declare(strict_types=1);

namespace DDD\Tests\Agents\Domain\AI\Entities\Conversations\Widgets\Connections;

use DDD\Domain\AI\Entities\Connections\AgentConnection;
use DDD\Domain\AI\Entities\Conversations\Agent\Decisions\OwnerConsent\OwnerConsentLine;
use DDD\Domain\AI\Entities\Conversations\Messages\AIConversationMessage;
use DDD\Domain\AI\Entities\Conversations\Widgets\ConnectionPickerConversationWidget;
use DDD\Domain\AI\Entities\Conversations\Widgets\ConversationWidgetReaction;
use DDD\Domain\AI\Entities\Conversations\Widgets\WidgetBlocks;
use DDD\Tests\Agents\Domain\AI\Entities\Conversations\Widgets\ConversationWidgetTestRows;
use DDD\Tests\Agents\Support\UnitTestCase;

/**
 * The backend half of `web/src/widgets/ConnectionPickerConversationWidget/connection-picker-widget-contract.json`:
 * every example block restores the picker, every example sentence is read as the pick the fixture says and is the one
 * the class builds; a pick of a connection the picker does not offer, or the same words typed, is no answer. Plus the
 * "remember as default" reading at turn open (the newest reaction, not yet applied).
 */
class ConnectionPickerConversationWidgetTest extends UnitTestCase
{
    use ConversationWidgetTestRows;

    /** @return array<string, mixed> */
    protected static function readContract(): array
    {
        return json_decode((string)file_get_contents(dirname(__DIR__, 7) . '/web/src/widgets/ConnectionPickerConversationWidget/connection-picker-widget-contract.json'), true, 512, JSON_THROW_ON_ERROR);
    }

    protected static function buildPickerOfBlock(string $exampleBlock): ConnectionPickerConversationWidget
    {
        $widgetBlock = WidgetBlocks::fromMarkdown($exampleBlock)->findFirstBlockOfTypes(ConnectionPickerConversationWidget::WIDGET_TYPE);
        self::assertNotNull($widgetBlock);
        return ConnectionPickerConversationWidget::fromWidgetBlock($widgetBlock);
    }

    public function testEveryContractSentenceIsReadAsTheFixtureSays(): void
    {
        $contract = self::readContract();
        self::assertSame(ConnectionPickerConversationWidget::WIDGET_TYPE, $contract['wireName']);
        foreach ($contract['exampleReactions'] as $reactionNumber => $exampleReaction) {
            $connectionPicker = self::buildPickerOfBlock($contract['exampleBlocks'][$exampleReaction['exampleBlock']]);
            $conversationWidgetReaction = ConversationWidgetReaction::fromMessage(
                self::buildSignalRow(10 + $reactionNumber, AIConversationMessage::SIGNAL_SOURCE_FRONTEND_WIDGET_CLICK, $exampleReaction['text'])
            );
            self::assertNotNull($conversationWidgetReaction);
            self::assertTrue($connectionPicker->isReactionToThisWidget($conversationWidgetReaction), $exampleReaction['text']);
            $connectionPick = $connectionPicker->readAnswer($conversationWidgetReaction);
            self::assertNotNull($connectionPick);
            self::assertSame($exampleReaction['connectionId'], $connectionPick->connectionId);
            self::assertSame($exampleReaction['rememberAsDefault'], $connectionPick->rememberAsDefault);
            self::assertSame($exampleReaction['rememberAsDefault'] ? 'MAIL' : null, $connectionPick->capability);
            self::assertFalse($connectionPicker->isDeclined($conversationWidgetReaction));
            self::assertSame($exampleReaction['text'], $connectionPicker->buildPickSentence($exampleReaction['connectionId'], $exampleReaction['rememberAsDefault']));
        }
    }

    public function testAPickOfAnotherConnectionOrTypedWordsIsNoAnswer(): void
    {
        $contract = self::readContract();
        foreach ($contract['foreignReactions'] as $foreignReaction) {
            $connectionPicker = self::buildPickerOfBlock($contract['exampleBlocks'][$foreignReaction['exampleBlock']]);
            $conversationWidgetReaction = ConversationWidgetReaction::fromMessage(
                self::buildSignalRow(30, AIConversationMessage::SIGNAL_SOURCE_FRONTEND_WIDGET_CLICK, $foreignReaction['text'])
            );
            self::assertNotNull($conversationWidgetReaction);
            self::assertFalse($connectionPicker->isReactionToThisWidget($conversationWidgetReaction), $foreignReaction['why']);
        }
        $connectionPicker = self::buildPickerOfBlock($contract['exampleBlocks'][0]);
        $typedReaction = ConversationWidgetReaction::fromMessage(self::buildOwnerTextRow(31, $contract['exampleReactions'][0]['text']));
        self::assertNotNull($typedReaction);
        self::assertFalse($connectionPicker->isReactionToThisWidget($typedReaction), 'only the widget click counts, not the same words typed');
    }

    public function testTheBlockCarriesTheOptionsWithTheirLevelsAndAChoiceNeedsTwoUsableOnes(): void
    {
        $connectionPicker = ConnectionPickerConversationWidget::forCapability('MAIL', 'SEND_WITH_APPROVAL', OwnerConsentLine::of('Send the offer to %recipient%', ['recipient' => 'jonas@example.org']));
        $connectionPicker->addOption(self::buildConnection(12, 'Anna (Google)', AgentConnection::STATUS_CONNECTED), 'SEND_WITH_APPROVAL', true);
        self::assertFalse($connectionPicker->hasChoice(), 'one usable option is no choice');
        $connectionPicker->addOption(self::buildConnection(19, 'Info mailbox', AgentConnection::STATUS_CONNECTED), 'DRAFT', false);
        self::assertFalse($connectionPicker->hasChoice());
        $connectionPicker->addOption(self::buildConnection(15, 'Office', AgentConnection::STATUS_CONNECTED), 'SEND_WITH_APPROVAL', true);
        self::assertTrue($connectionPicker->hasChoice());
        $widgetBlock = WidgetBlocks::fromMarkdown($connectionPicker->buildWidgetBlock())->findFirstBlockOfTypes(ConnectionPickerConversationWidget::WIDGET_TYPE);
        self::assertNotNull($widgetBlock);
        $fields = $widgetBlock->getFieldsAsArray();
        self::assertSame('MAIL', $fields['capability']);
        self::assertSame('SEND_WITH_APPROVAL', $fields['neededLevel']);
        self::assertSame('Send the offer to %recipient%', $fields['requestSummary']['template']);
        self::assertSame([12, 19, 15], array_column($fields['options'], 'connectionId'));
        self::assertSame([true, false, true], array_column($fields['options'], 'isUsableForStep'));
        self::assertSame('DRAFT', $fields['options'][1]['level']);
        self::assertTrue(ConnectionPickerConversationWidget::IS_WRITTEN_BY_TOOLS_ONLY);
    }

    public function testTheRememberedPickIsFoundOnceAndNotAfterItsAppliedSignal(): void
    {
        $contract = self::readContract();
        $pickerRow = self::buildToolRow(3, $contract['exampleBlocks'][0], 'sendMail');
        $rememberedPick = self::buildSignalRow(4, AIConversationMessage::SIGNAL_SOURCE_FRONTEND_WIDGET_CLICK, $contract['exampleReactions'][1]['text']);
        $connectionPick = ConnectionPickerConversationWidget::findUnappliedRememberedPick(self::buildMessages(self::buildOwnerTextRow(1, 'Send the offer'), $pickerRow, $rememberedPick));
        self::assertNotNull($connectionPick);
        self::assertSame(15, $connectionPick->connectionId);
        self::assertSame('MAIL', $connectionPick->capability);

        $appliedSignal = self::buildSignalRow(5, AIConversationMessage::SIGNAL_SOURCE_OWNER_WIDGET_EDIT_APPLIED, 'The connection "Office" is now the default for MAIL.');
        self::assertNull(ConnectionPickerConversationWidget::findUnappliedRememberedPick(self::buildMessages($pickerRow, $rememberedPick, $appliedSignal)), 'applied once');

        $plainPick = self::buildSignalRow(4, AIConversationMessage::SIGNAL_SOURCE_FRONTEND_WIDGET_CLICK, $contract['exampleReactions'][0]['text']);
        self::assertNull(ConnectionPickerConversationWidget::findUnappliedRememberedPick(self::buildMessages($pickerRow, $plainPick)), 'a pick without remember changes no default');
        self::assertNull(ConnectionPickerConversationWidget::findUnappliedRememberedPick(self::buildMessages($rememberedPick)), 'no picker shown, no edit');
    }

    protected static function buildConnection(int $connectionId, string $displayName, string $status): AgentConnection
    {
        $agentConnection = AgentConnection::newInstance();
        $agentConnection->id = $connectionId;
        $agentConnection->displayName = $displayName;
        $agentConnection->provider = 'GOOGLE';
        $agentConnection->status = $status;
        return $agentConnection;
    }
}
