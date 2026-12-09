<?php

declare(strict_types=1);

namespace DDD\Tests\Agents\Support\Connections;

use DDD\Domain\AI\Entities\Connections\Adapters\AgentConnectionInbound;
use DDD\Domain\AI\Entities\Connections\AgentConnection;
use DDD\Domain\AI\Entities\Connections\AgentConnectionStepApprovalSettings;
use DDD\Domain\AI\Entities\Connections\AgentConnectionThread;
use DDD\Domain\AI\Entities\Conversations\StepConfirmations\AgentStepConfirmation;
use DDD\Domain\AI\Services\Connections\AgentConnectionChatStepCardsService;
use DDD\Domain\AI\Services\Connections\AgentConnectionThreadMessagesService;

/** The cards service with the chat schema present and the rows it persists recorded; reads and writes nothing else. */
class AnswerRowRecordingCardsService extends AgentConnectionChatStepCardsService
{
    public AnswerRowRecordingThreadMessagesService $threadMessagesService;

    public function __construct()
    {
        $this->threadMessagesService = new AnswerRowRecordingThreadMessagesService();
    }

    public function recordAnswer(
        AgentConnection $agentConnection,
        AgentConnectionThread $agentConnectionThread,
        AgentStepConfirmation $agentStepConfirmation,
        bool $approves,
        string $decidedBy,
        AgentConnectionInbound $inbound,
        int $accountId
    ): void {
        $this->recordAnswerMessage($agentConnection, $agentConnectionThread, $agentStepConfirmation, $approves, $decidedBy, $inbound, $accountId, new AgentConnectionStepApprovalSettings());
    }

    protected function isChatSchemaComplete(): bool
    {
        return true;
    }

    protected function getThreadMessagesService(): AgentConnectionThreadMessagesService
    {
        return $this->threadMessagesService;
    }
}
