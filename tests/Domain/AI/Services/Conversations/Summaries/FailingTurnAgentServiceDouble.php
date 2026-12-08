<?php

declare(strict_types=1);

namespace DDD\Tests\Agents\Domain\AI\Services\Conversations\Summaries;

use DDD\Domain\AI\Entities\Conversations\Agent\AgentReply;
use DDD\Domain\AI\Entities\Conversations\Agent\AgentRun;
use DDD\Domain\AI\Entities\Conversations\Agent\Turns\AgentTransientMessageIds;
use DDD\Domain\AI\Entities\Conversations\AIConversation;
use DDD\Domain\AI\Services\Conversations\AIConversationAgentService;
use DDD\Presentation\Mcp\Agents\AgentConsoleStream;
use RuntimeException;

/**
 * The agent service whose loop fails at once ({@see LOOP_FAILURE_MESSAGE}) and whose display-summary refresh is
 * recorded (the async flag of each call) instead of run.
 */
class FailingTurnAgentServiceDouble extends AIConversationAgentService
{
    public const string LOOP_FAILURE_MESSAGE = 'the provider refused the turn';

    /** @var bool[] The async flag of each summary refresh, in order */
    public array $summaryRefreshes = [];

    public function __construct()
    {
        // The parent service is container-managed and holds no constructor state.
    }

    protected function runConversationLoop(
        AgentRun $agentRun,
        AIConversation $conversation,
        bool $allowThreads,
        AgentTransientMessageIds $transientMessageIds,
        ?string $modelNameOverride,
        ?AgentConsoleStream $consoleStream,
        bool $emitRealtimeSignal = false,
        bool $asyncDelegations = false,
        ?string $runToken = null
    ): AgentReply {
        throw new RuntimeException(self::LOOP_FAILURE_MESSAGE);
    }

    protected function refreshDisplaySummaryWhenStale(AIConversation $conversation, bool $async): void
    {
        $this->summaryRefreshes[] = $async;
    }
}
