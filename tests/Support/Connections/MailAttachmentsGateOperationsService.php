<?php

declare(strict_types=1);

namespace DDD\Tests\Agents\Support\Connections;

use DDD\Domain\AI\Entities\Conversations\Widgets\ConversationWidget;
use DDD\Domain\AI\Services\Connections\AgentConnectionActionsService;
use DDD\Domain\AI\Services\Connections\AgentConnectionOperation;
use DDD\Domain\AI\Services\Connections\AgentConnectionOperationsService;
use DDD\Domain\AI\Services\Connections\AgentConnectionsService;

/**
 * The real connection gate of the mail attachment tests (usable, audience, level, audit) on the board's in-memory
 * connections and a recording audit; the owner buttons the gate would write are not written (no conversation rows).
 */
class MailAttachmentsGateOperationsService extends AgentConnectionOperationsService
{
    public BoardAgentConnectionsService $boardConnectionsService;

    public RecordingAgentConnectionActionsService $recordingActionsService;

    public function __construct()
    {
        $this->boardConnectionsService = new BoardAgentConnectionsService();
        $this->recordingActionsService = new RecordingAgentConnectionActionsService();
    }

    protected function getAgentConnectionsService(): AgentConnectionsService
    {
        return $this->boardConnectionsService;
    }

    protected function getActionsService(): AgentConnectionActionsService
    {
        return $this->recordingActionsService;
    }

    protected function offerToExtendPermission(AgentConnectionOperation $agentConnectionOperation, string $neededLevel): bool
    {
        return false;
    }

    protected function offerToContinueInPersonalSpace(AgentConnectionOperation $agentConnectionOperation, string $connectionLabel, string $audienceDescription): bool
    {
        return false;
    }

    protected function showConnectionStatus(AgentConnectionOperation $agentConnectionOperation, string $reason): bool
    {
        return false;
    }

    protected function appendOwnerWidgetOnce(AgentConnectionOperation $agentConnectionOperation, ConversationWidget $conversationWidget, array $matchingFields = []): bool
    {
        return false;
    }
}
