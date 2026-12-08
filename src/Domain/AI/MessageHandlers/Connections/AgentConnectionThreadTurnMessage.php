<?php

declare(strict_types=1);

namespace DDD\Domain\AI\MessageHandlers\Connections;

use DDD\Domain\Base\Entities\MessageHandlers\AppMessage;

/**
 * The debounced turn of one person's chat conversation: dispatched with a delay after each message that starts a
 * turn, so a burst of messages becomes one turn ({@see \DDD\Domain\AI\Services\Connections\AgentConnectionInboundService::runDueTurn()}).
 */
class AgentConnectionThreadTurnMessage extends AppMessage
{
    public const string TRANSPORT = AgentConnectionsMessengerTransports::INBOUND;

    public static string $messageHandler = AgentConnectionThreadTurnHandler::class;

    public int $agentConnectionThreadId;

    public int $authorAccountId;

    public function __construct(int $agentConnectionThreadId, int $authorAccountId)
    {
        parent::__construct();
        $this->agentConnectionThreadId = $agentConnectionThreadId;
        $this->authorAccountId = $authorAccountId;
    }
}
