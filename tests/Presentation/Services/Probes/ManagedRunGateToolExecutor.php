<?php

declare(strict_types=1);

namespace DDD\Tests\Agents\Presentation\Services\Probes;

use DDD\Domain\AI\Services\Mandates\AgentMandatesService;
use DDD\Presentation\Mcp\Services\MCPToolExecutorService;

/** The executor with the mandates service of a test: the run's schedule, order and permission rows are fixtures. */
class ManagedRunGateToolExecutor extends MCPToolExecutorService
{
    public function __construct(public AgentMandatesService $givenAgentMandatesService)
    {
    }

    protected function getAgentMandatesService(): AgentMandatesService
    {
        return $this->givenAgentMandatesService;
    }
}
