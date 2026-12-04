<?php

declare(strict_types=1);

namespace DDD\Domain\AI\MessageHandlers\BackgroundJobs;

use DDD\Domain\AI\Interfaces\AIConversationOverheadCostsMessageInterface;
use DDD\Domain\AI\MessageHandlers\AgentMessengerTransports;
use DDD\Domain\Base\Entities\MessageHandlers\AppMessage;

/**
 * Runs ONE tool call as a background job (`tool.call`) in a worker of its own
 * ({@see \DDD\Domain\AI\Services\Conversations\BackgroundJobs\ToolCalls\AgentToolCallBackgroundJobsService::runJobInWorker()}).
 * Dispatched by the turn after the job and its row exist, so a stop inside the detach window reaches it. `max_retries: 1`:
 * the handler never throws, so a call that failed is never run again; the one retry carries a redelivery to the handler
 * (Symfony rejects an AMQP redelivery before any handler). The redelivery finds the execution claimed and writes no
 * substitute outcome (it may come while the call still runs); only the end of a detached call whose outcome is already
 * stored is written by it. A PHP fatal in the body reports itself through a shutdown function, a hard-killed worker
 * ends at the job's deadline. A message the application does not route runs at once in the turn's process.
 *
 * Ids on the wire only: the handler reloads the job and its row. The conversation of the call rides along so the
 * host's overhead-cost middleware files what the body books (a model call of the tool) under it, as in the turn
 * ({@see AIConversationOverheadCostsMessageInterface}).
 */
class AgentToolCallBackgroundJobMessage extends AppMessage implements AIConversationOverheadCostsMessageInterface
{
    /** @var string The transport the handler consumes */
    public const string TRANSPORT = AgentMessengerTransports::TOOL_CALL_JOBS;

    public static string $messageHandler = AgentToolCallBackgroundJobHandler::class;

    public int $agentBackgroundJobId;

    /** @var int|null The conversation the call belongs to; null on a message serialized before the field existed */
    public ?int $aiConversationId = null;

    public function __construct(int $agentBackgroundJobId, ?int $aiConversationId = null)
    {
        parent::__construct();
        $this->agentBackgroundJobId = $agentBackgroundJobId;
        $this->aiConversationId = $aiConversationId;
    }

    public function getAIConversationIdForOverheadCosts(): ?int
    {
        return $this->aiConversationId ?? null;
    }
}
