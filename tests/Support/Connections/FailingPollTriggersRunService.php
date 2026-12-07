<?php

declare(strict_types=1);

namespace DDD\Tests\Agents\Support\Connections;

use DDD\Domain\AI\Entities\Connections\AgentConnectionTriggers;

/** The whole mail trigger sweep without a database: the active triggers and the connections in memory */
class FailingPollTriggersRunService extends RecordingTriggersRunService
{
    public BoardAgentConnectionsService $boardConnectionsService;

    public AgentConnectionTriggers $activeTriggers;

    public function __construct()
    {
        parent::__construct();
        $this->boardConnectionsService = new BoardAgentConnectionsService();
        $this->inMemoryConnectionsService = $this->boardConnectionsService;
        $this->activeTriggers = new AgentConnectionTriggers();
    }

    protected function findActiveTriggers(string $eventKind): AgentConnectionTriggers
    {
        return $this->activeTriggers;
    }
}
