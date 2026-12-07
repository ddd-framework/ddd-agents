<?php

declare(strict_types=1);

namespace DDD\Tests\Agents\Support\Connections;

use DDD\Domain\AI\Entities\Connections\Adapters\AgentConnectionSendResult;
use DDD\Domain\AI\Entities\Conversations\Agent\AgentToolCallProvenance;
use DDD\Domain\AI\Entities\Conversations\Widgets\ConversationWidget;
use DDD\Domain\AI\Entities\Conversations\Widgets\ShownConversationWidget;
use DDD\Domain\AI\Entities\Conversations\Widgets\WidgetBlocks;
use DDD\Domain\AI\Services\Connections\AgentConnectionOperation;
use DDD\Domain\AI\Services\Connections\AgentConnectionOperationsService;

/**
 * The gate of the contacts tool tests: a read runs its provider call as it is, an outward step is recorded instead of
 * run, and a widget written once per owner message is recorded (a second widget of the same type and matching fields
 * counts as written, as the stored rows would). Whether the call is unattended is the test's choice.
 */
class RecordingContactsAgentConnectionOperationsService extends AgentConnectionOperationsService
{
    public bool $isUnattended = false;

    /** @var AgentConnectionOperation[] The outward steps the tools handed to the gate, in order */
    public array $outwardOperations = [];

    /** @var ConversationWidget[] The widgets written, in order */
    public array $writtenWidgets = [];

    public function runRead(AgentConnectionOperation $agentConnectionOperation, object $providerCall, string $target = ''): mixed
    {
        return $providerCall();
    }

    public function runOutwardStep(AgentConnectionOperation $agentConnectionOperation): AgentConnectionSendResult
    {
        $this->outwardOperations[] = $agentConnectionOperation;
        $sendResult = AgentConnectionSendResult::newInstance();
        $sendResult->externalId = 'recorded-' . count($this->outwardOperations);
        return $sendResult;
    }

    public function isCallUnattended(?AgentToolCallProvenance $callProvenance): bool
    {
        return $this->isUnattended;
    }

    public function appendWidgetOncePerOwnerMessage(?AgentToolCallProvenance $callProvenance, ConversationWidget $conversationWidget, array $matchingFields = []): bool
    {
        foreach ($this->writtenWidgets as $writtenWidget) {
            if ($writtenWidget::WIDGET_TYPE !== $conversationWidget::WIDGET_TYPE) {
                continue;
            }
            $shownConversationWidget = new ShownConversationWidget();
            $shownConversationWidget->widgetType = $writtenWidget::WIDGET_TYPE;
            $shownConversationWidget->widgetBlock = WidgetBlocks::fromMarkdown($writtenWidget->buildWidgetBlock())->findFirstBlockOfTypes($writtenWidget::WIDGET_TYPE);
            if (static::shownWidgetMatches($shownConversationWidget, $matchingFields)) {
                return true;
            }
        }
        $this->writtenWidgets[] = $conversationWidget;
        return true;
    }

    public function lastOutwardOperation(): ?AgentConnectionOperation
    {
        return $this->outwardOperations[count($this->outwardOperations) - 1] ?? null;
    }
}
