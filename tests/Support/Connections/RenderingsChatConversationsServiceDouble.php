<?php

declare(strict_types=1);

namespace DDD\Tests\Agents\Support\Connections;

use DDD\Domain\AI\Entities\Conversations\Messages\AIConversationMessage;
use DDD\Domain\AI\Services\Connections\AgentConnectionChatConversationsService;
use DDD\Domain\AI\Services\Conversations\Agent\AgentStepConfirmationsService;

/** The service with the conversation's assistant rows and the steps of the cards scripted; reads nothing. */
class RenderingsChatConversationsServiceDouble extends AgentConnectionChatConversationsService
{
    /** @var array<int, AIConversationMessage> */
    public array $rows = [];

    public RenderingsStepConfirmationsServiceDouble $stepConfirmationsService;

    public function __construct()
    {
        $this->stepConfirmationsService = new RenderingsStepConfirmationsServiceDouble();
    }

    protected function findAssistantTextRowsByIndex(int $aiConversationId): array
    {
        ksort($this->rows);
        return $this->rows;
    }

    protected function getStepConfirmationsService(): AgentStepConfirmationsService
    {
        return $this->stepConfirmationsService;
    }
}
