<?php

declare(strict_types=1);

namespace DDD\Tests\Agents\Fixtures\BackgroundJobs;

use DDD\Domain\AI\Entities\Conversations\Agent\AgentToolCallProvenance;
use DDD\Domain\AI\Entities\Conversations\BackgroundJobs\ToolCalls\AgentBackgroundToolCall;
use DDD\Domain\AI\Entities\Conversations\Messages\ToolCall;
use DDD\Domain\AI\Entities\MCPPackages\MCPToolGatePass;
use DDD\Presentation\Mcp\Services\MCPToolExecutorService;
use DDD\Domain\AI\Services\Conversations\BackgroundJobs\AgentBackgroundJobsService;
use DDD\Domain\AI\Services\Conversations\BackgroundJobs\ToolCalls\AgentToolCallBackgroundJobsService;

/**
 * {@see AgentToolCallBackgroundJobsService} on the real database for the database test: the jobs service is the given
 * one (recorded check messages, recorded resume), the window does not sleep, and the body of a call in the worker is a
 * prepared outcome instead of a tool run (counted).
 */
class AgentToolCallBackgroundJobsServiceOnRecordedJobs extends AgentToolCallBackgroundJobsService
{
    public int $executionCount = 0;

    public ?ToolCall $outcomeOfExecution = null;

    /** @var string[] What closed a pass of the gates: `released:<tool>` (never ran) or `unknown:<tool>` (outcome unknown) */
    public array $closedPasses = [];

    protected ?MCPToolExecutorService $recordingToolExecutor = null;

    protected function toolExecutor(): MCPToolExecutorService
    {
        if ($this->recordingToolExecutor === null) {
            $toolCallBackgroundJobsService = $this;
            $this->recordingToolExecutor = new class ($toolCallBackgroundJobsService) extends MCPToolExecutorService {
                public function __construct(public object $toolCallBackgroundJobsService)
                {
                }

                public function releaseGatePassOfCallThatDidNotRun(MCPToolGatePass $mCPToolGatePass, string $toolName, ?AgentToolCallProvenance $agentToolCallProvenance = null): void
                {
                    $this->toolCallBackgroundJobsService->closedPasses[] = 'released:' . $toolName;
                }

                public function recordAuditOfBackgroundCallWithUnknownOutcome(MCPToolGatePass $mCPToolGatePass, string $toolName, string $outcomeText): void
                {
                    $this->toolCallBackgroundJobsService->closedPasses[] = 'unknown:' . $toolName;
                }
            };
        }
        return $this->recordingToolExecutor;
    }

    public function __construct(public AgentBackgroundJobsService $agentBackgroundJobsService)
    {
    }

    protected function jobsService(): AgentBackgroundJobsService
    {
        return $this->agentBackgroundJobsService;
    }

    /** @var array{type: int, message: string, file: string, line: int}|null The fatal the body dies of (the shutdown function then runs) */
    public ?array $fatalOfTheBody = null;

    protected function readLastError(): ?array
    {
        return $this->fatalOfTheBody;
    }

    protected function executeCallOfRow(AgentBackgroundToolCall $agentBackgroundToolCall): ToolCall
    {
        $this->executionCount++;
        if ($this->fatalOfTheBody !== null) {
            // the process dies inside the body: PHP runs the shutdown function while the body is guarded and the
            // executor's write guard is still open (its `finally` never runs)
            \DDD\Domain\AI\Entities\Conversations\BackgroundJobs\ToolCalls\AgentBackgroundToolCallWriteGuard::open((string)($agentBackgroundToolCall->toolName ?? ''));
            $this->storeOutcomeOfCrashedBody();
            throw new \RuntimeException('the body died');
        }
        $outcomeToolCall = $this->outcomeOfExecution ?? new ToolCall();
        $outcomeToolCall->backgroundJobId = (int)$agentBackgroundToolCall->agentBackgroundJobId;
        return $outcomeToolCall;
    }

    protected function pauseMilliseconds(int $milliseconds): void
    {
    }
}
