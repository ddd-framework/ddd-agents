<?php

declare(strict_types=1);

namespace DDD\Tests\Agents\Domain\AI\Services\Conversations\BackgroundJobs\ToolCalls;

use DDD\Domain\AI\Entities\Conversations\AIConversation;
use DDD\Domain\AI\Entities\Conversations\BackgroundJobs\AgentBackgroundJob;
use DDD\Domain\AI\Entities\Conversations\BackgroundJobs\ToolCalls\AgentBackgroundToolCall;
use DDD\Domain\AI\Entities\Conversations\BackgroundJobs\ToolCalls\AgentBackgroundToolCallWindowState;
use DDD\Domain\AI\Entities\Conversations\Messages\ToolCall;
use DDD\Domain\AI\Entities\MCPPackages\ToolDefinition;
use DDD\Domain\AI\Services\Conversations\BackgroundJobs\AgentBackgroundJobsService;
use DDD\Domain\AI\Services\Conversations\BackgroundJobs\ToolCalls\AgentToolCallBackgroundJobsService;
use DDD\Infrastructure\Base\DateTime\DateTime;

/**
 * {@see AgentToolCallBackgroundJobsService} without a database: the row of the call is in memory, the window closes at
 * once (0 s), the detaching UPDATE answers {@see $detachSucceeds}, the turn's end of the job is recorded.
 */
class InMemoryToolCallBackgroundJobsService extends AgentToolCallBackgroundJobsService
{
    public ?AgentBackgroundToolCall $storedToolCall = null;

    public bool $detachSucceeds = true;

    public ?string $windowStopStamp = null;

    /** @var string[] The end states the turn stamped */
    public array $turnEndStates = [];

    public ?ToolDefinition $declaredToolDefinition = null;

    public function __construct()
    {
    }

    protected function jobsService(): AgentBackgroundJobsService
    {
        return new class extends AgentBackgroundJobsService {
            public function __construct()
            {
            }

            public function getDetachWindowSeconds(): int
            {
                return 0;
            }

            public function createNow(): DateTime
            {
                return DateTime::fromTimestamp(1_800_000_000);
            }
        };
    }

    public function findToolDefinitionRunningAsBackgroundJob(ToolCall $toolCall, AIConversation $conversation): ?ToolDefinition
    {
        return $this->declaredToolDefinition;
    }

    /**
     * The call runs; a stop stamp set by the test reads as a stop.
     *
     * @param AgentBackgroundToolCall $agentBackgroundToolCall
     * @return AgentBackgroundToolCallWindowState
     */
    protected function readWindowState(AgentBackgroundToolCall $agentBackgroundToolCall): ?AgentBackgroundToolCallWindowState
    {
        return AgentBackgroundToolCallWindowState::fromStoredStamps(null, $this->windowStopStamp);
    }

    public function updateDetached(AgentBackgroundToolCall $agentBackgroundToolCall, DateTime $now): bool
    {
        return $this->detachSucceeds;
    }

    public function findToolCallOfJobWithoutCache(int $agentBackgroundJobId): ?AgentBackgroundToolCall
    {
        return $this->storedToolCall;
    }

    public function endJobAsReportedByTheTurn(AgentBackgroundJob $agentBackgroundJob, string $endState): bool
    {
        $this->turnEndStates[] = $endState;
        return true;
    }

    protected function pauseMilliseconds(int $milliseconds): void
    {
    }
}
