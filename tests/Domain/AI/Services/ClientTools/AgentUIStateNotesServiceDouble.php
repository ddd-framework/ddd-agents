<?php

declare(strict_types=1);

namespace DDD\Tests\Agents\Domain\AI\Services\ClientTools;

use DDD\Domain\AI\Entities\Conversations\AIConversation;
use DDD\Domain\AI\Services\ClientTools\AgentClientPresenceService;
use DDD\Domain\AI\Services\ClientTools\AgentUIScreenCatalogService;
use DDD\Domain\AI\Services\ClientTools\AgentUIStateNotesService;
use RuntimeException;

/** The ui notes over given presences and a given screen catalog, with `Agent.UI` bound; optionally a failing read */
class AgentUIStateNotesServiceDouble extends AgentUIStateNotesService
{
    public AgentClientPresenceService $agentClientPresenceServiceDouble;

    public AgentUIScreenCatalogService $agentUIScreenCatalogServiceDouble;

    public bool $failsToRead = false;

    public function __construct(AgentClientPresenceService $agentClientPresenceServiceDouble, AgentUIScreenCatalogService $agentUIScreenCatalogServiceDouble)
    {
        $this->agentClientPresenceServiceDouble = $agentClientPresenceServiceDouble;
        $this->agentUIScreenCatalogServiceDouble = $agentUIScreenCatalogServiceDouble;
    }

    public function buildOpenScreenDescriptionOfConversation(AIConversation $conversation): ?string
    {
        if ($this->failsToRead) {
            throw new RuntimeException('presence store unreachable');
        }
        return parent::buildOpenScreenDescriptionOfConversation($conversation);
    }

    protected function isUISkillBound(): bool
    {
        return true;
    }

    protected function getAgentClientPresenceService(): AgentClientPresenceService
    {
        return $this->agentClientPresenceServiceDouble;
    }

    protected function getAgentUIScreenCatalogService(): AgentUIScreenCatalogService
    {
        return $this->agentUIScreenCatalogServiceDouble;
    }
}
