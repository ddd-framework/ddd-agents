<?php

declare(strict_types=1);

namespace DDD\Tests\Agents\Domain\AI\Services\ClientTools;

use DDD\Domain\AI\Entities\ClientTools\AgentClientPresences;
use DDD\Domain\AI\Services\ClientTools\AgentClientPresenceService;

/** The given presences for every conversation */
class FixedPresencesServiceDouble extends AgentClientPresenceService
{
    public AgentClientPresences $fixedPresences;

    public function __construct(AgentClientPresences $fixedPresences)
    {
        $this->fixedPresences = $fixedPresences;
    }

    public function findPresencesOfConversation(int $conversationId): AgentClientPresences
    {
        return $this->fixedPresences;
    }
}
