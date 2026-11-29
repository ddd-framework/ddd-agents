<?php

declare(strict_types=1);

namespace DDD\Tests\Agents\Support\Connections;

use DDD\Domain\AI\Entities\Connections\AgentConnectionAction;
use DDD\Domain\AI\Services\Connections\AgentConnectionActionsService;
use DDD\Infrastructure\Base\DateTime\DateTime;

/**
 * The audit without a database: every row the real {@see record()} builds is kept in memory, and the counts the send
 * limits read are fixed by the test.
 */
class RecordingAgentConnectionActionsService extends AgentConnectionActionsService
{
    /** @var AgentConnectionAction[] oldest first */
    public array $recordedActions = [];

    /** What the limits read as outward steps done (in the hour and in the day) */
    public int $outwardDoneCount = 0;

    public int $limitReads = 0;

    public function countOutwardDoneSince(int $agentConnectionId, DateTime $since): int
    {
        $this->limitReads++;
        return $this->outwardDoneCount;
    }

    public function countDoneToTargetSince(int $agentConnectionId, DateTime $since, string $target): int
    {
        return 0;
    }

    public function lastRecordedAction(): ?AgentConnectionAction
    {
        return $this->recordedActions === [] ? null : $this->recordedActions[count($this->recordedActions) - 1];
    }

    protected function persist(AgentConnectionAction $agentConnectionAction): AgentConnectionAction
    {
        $this->recordedActions[] = $agentConnectionAction;
        return $agentConnectionAction;
    }
}
