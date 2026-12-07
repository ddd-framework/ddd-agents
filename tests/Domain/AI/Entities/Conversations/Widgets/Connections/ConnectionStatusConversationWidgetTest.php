<?php

declare(strict_types=1);

namespace DDD\Tests\Agents\Domain\AI\Entities\Conversations\Widgets\Connections;

use DDD\Domain\AI\Entities\Conversations\Widgets\ConnectionStatusConversationWidget;
use DDD\Domain\AI\Entities\Conversations\Widgets\WidgetBlocks;
use DDD\Tests\Agents\Support\UnitTestCase;

/**
 * The backend half of `web/src/widgets/ConnectionStatusConversationWidget/connection-status-widget-contract.json`: the
 * example blocks restore the widget (a blocked step and the overview), the reconnect sentence is the one the class
 * builds and reads; the blocks the gate and `showConnections` write carry exactly the fields the component reads.
 */
class ConnectionStatusConversationWidgetTest extends UnitTestCase
{
    /** @return array<string, mixed> */
    protected static function readContract(): array
    {
        return json_decode((string)file_get_contents(dirname(__DIR__, 7) . '/web/src/widgets/ConnectionStatusConversationWidget/connection-status-widget-contract.json'), true, 512, JSON_THROW_ON_ERROR);
    }

    public function testTheContractBlocksAndTheReconnectSentence(): void
    {
        $contract = self::readContract();
        self::assertSame(ConnectionStatusConversationWidget::WIDGET_TYPE, $contract['wireName']);
        $restoredWidgets = [];
        foreach ($contract['exampleBlocks'] as $exampleBlock) {
            $widgetBlock = WidgetBlocks::fromMarkdown($exampleBlock)->findFirstBlockOfTypes(ConnectionStatusConversationWidget::WIDGET_TYPE);
            self::assertNotNull($widgetBlock);
            $restoredWidgets[] = ConnectionStatusConversationWidget::fromWidgetBlock($widgetBlock);
        }
        self::assertSame([12], $restoredWidgets[0]->connectionIds);
        self::assertSame('EXPIRED', $restoredWidgets[0]->reason);
        self::assertFalse($restoredWidgets[0]->isOverview());
        self::assertTrue($restoredWidgets[1]->isOverview());
        foreach ($contract['exampleReactions'] as $exampleReaction) {
            self::assertSame($exampleReaction['text'], ConnectionStatusConversationWidget::buildReconnectedSentence($exampleReaction['connectionId']));
            self::assertSame($exampleReaction['connectionId'], ConnectionStatusConversationWidget::readReconnectedConnectionId($exampleReaction['text']));
        }
        self::assertNull(ConnectionStatusConversationWidget::readReconnectedConnectionId('User reconnected the connection on the ConnectionStatus widget.'));
    }

    public function testTheGateAndTheOverviewWriteTheirFields(): void
    {
        $blockedWidget = ConnectionStatusConversationWidget::forBlockedConnection(12, 'PAUSED', 'CALENDAR');
        self::assertSame(['connectionIds' => [12], 'reason' => 'PAUSED', 'capability' => 'CALENDAR'], self::fieldsOf($blockedWidget));
        self::assertSame('ERROR', ConnectionStatusConversationWidget::forBlockedConnection(12, 'IN_PROGRESS', 'MAIL')->reason, 'an unknown state reads as failing');
        $overviewWidget = ConnectionStatusConversationWidget::forOverview([19, 12, 19, ...range(100, 130)]);
        self::assertSame(ConnectionStatusConversationWidget::MAX_CONNECTIONS, count($overviewWidget->connectionIds));
        self::assertSame([19, 12, 100], array_slice($overviewWidget->connectionIds, 0, 3));
        self::assertSame(['connectionIds'], array_keys(self::fieldsOf($overviewWidget)));
    }

    /** @return array<string, mixed> */
    protected static function fieldsOf(ConnectionStatusConversationWidget $connectionStatusWidget): array
    {
        $fields = WidgetBlocks::fromMarkdown($connectionStatusWidget->buildWidgetBlock())->findFirstBlockOfTypes(ConnectionStatusConversationWidget::WIDGET_TYPE)?->getFieldsAsArray() ?? [];
        unset($fields['type']);
        return $fields;
    }
}
