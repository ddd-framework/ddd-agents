<?php

declare(strict_types=1);

namespace DDD\Domain\AI\MessageHandlers\Connections;

use DDD\Domain\AI\MessageHandlers\AIDomainMessageHandler;
use DDD\Domain\AI\Services\Connections\AgentConnectionInboundService;
use DDD\Infrastructure\Services\DDDService;
use Symfony\Component\Messenger\Attribute\AsMessageHandler;
use Throwable;

/**
 * Runs the due turn of one person's chat conversation. The turn itself runs under the person's account
 * ({@see AgentConnectionInboundService::runDueTurn()}).
 */
#[AsMessageHandler(fromTransport: AgentConnectionThreadTurnMessage::TRANSPORT)]
class AgentConnectionThreadTurnHandler extends AIDomainMessageHandler
{
    public function __invoke(AgentConnectionThreadTurnMessage $message): void
    {
        try {
            /** @var AgentConnectionInboundService $agentConnectionInboundService */
            $agentConnectionInboundService = DDDService::instance()->getService(AgentConnectionInboundService::class);
            $outcome = $agentConnectionInboundService->runDueTurn($message->agentConnectionThreadId, $message->authorAccountId);
            $this->getLogger()->info("Chat turn of connection thread {$message->agentConnectionThreadId}: {$outcome}");
        } catch (Throwable $turnFailure) {
            // one turn never blocks the queue: logged, the messages stay unclaimed only when the claim did not happen
            $this->logShortException($this->getLogger(), "Chat turn of connection thread {$message->agentConnectionThreadId}", $turnFailure);
        }
    }
}
