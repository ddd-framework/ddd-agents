<?php

declare(strict_types=1);

namespace DDD\Tests\Agents\Integration\Conversations\ToolRunSets;

use DDD\Domain\AI\Services\Conversations\Agent\AgentToolRunSetsService;
use DDD\Domain\AI\Services\Conversations\Agent\AIConversationDelegationToolRunService;
use DDD\Domain\AI\Services\Conversations\AIConversationAgentService;
use DDD\Domain\AI\Services\Files\AgentImageGenerationService;

/** The set run with the recording turn, the agent's image service on the fake provider and a retry pause of zero */
class ToolRunSetsServiceWithDoubles extends AgentToolRunSetsService
{
    public RecordingSetRunAgentService $recordingSetRunAgentService;

    public SetRunAgentImageGenerationService $setRunAgentImageGenerationService;

    public float $pausedSeconds = 0.0;

    public function __construct()
    {
        $this->setRunAgentImageGenerationService = new SetRunAgentImageGenerationService();
        $this->recordingSetRunAgentService = new RecordingSetRunAgentService();
        $this->recordingSetRunAgentService->setRunAgentImageGenerationService = $this->setRunAgentImageGenerationService;
    }

    protected function agentService(): AIConversationAgentService
    {
        return $this->recordingSetRunAgentService;
    }

    protected function imageGenerationService(): AgentImageGenerationService
    {
        return $this->setRunAgentImageGenerationService;
    }

    protected function toolRunService(): AIConversationDelegationToolRunService
    {
        return new class extends AIConversationDelegationToolRunService {
            public function findRetryPauseSecondsOfFailedToolRun(string $toolName, float $secondsSpent): ?int
            {
                return 0;
            }
        };
    }

    protected function pauseSetRun(float $seconds): void
    {
        $this->pausedSeconds += $seconds;
    }
}
