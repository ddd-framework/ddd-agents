<?php

declare(strict_types=1);

namespace DDD\Tests\Agents\Domain\AI\Services\Conversations\Agent;

use DDD\Domain\AI\Services\ClientTools\AgentUIStateNotesService;
use DDD\Domain\AI\Services\Conversations\Agent\AgentDecisionFactsService;

/** The module's decision facts over a given ui notes service */
class AgentDecisionFactsServiceDouble extends AgentDecisionFactsService
{
    public AgentUIStateNotesService $agentUIStateNotesServiceDouble;

    public function __construct(AgentUIStateNotesService $agentUIStateNotesServiceDouble)
    {
        $this->agentUIStateNotesServiceDouble = $agentUIStateNotesServiceDouble;
    }

    protected function getAgentUIStateNotesService(): AgentUIStateNotesService
    {
        return $this->agentUIStateNotesServiceDouble;
    }
}
