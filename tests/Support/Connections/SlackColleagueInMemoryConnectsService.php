<?php

declare(strict_types=1);

namespace DDD\Tests\Agents\Support\Connections;

use DDD\Domain\AI\Entities\Connections\AgentConnection;
use DDD\Domain\AI\Entities\Connections\AgentConnectionAddress;
use DDD\Domain\AI\Services\Connections\AgentConnectionConnectsService;

/** Stores an address in memory and asks the in-memory membership */
class SlackColleagueInMemoryConnectsService extends AgentConnectionConnectsService
{
    public function upsertAddress(
        AgentConnection $agentConnection,
        string $externalAddress,
        ?string $displayName,
        string $behaviour,
        string $postingUse,
        string $audience,
        ?string $requiredAccountRight,
        ?string $purposeName,
        int $watchCooldownMinutes = AgentConnectionAddress::DEFAULT_WATCH_COOLDOWN_MINUTES,
        bool $answersWithoutMention = true,
        ?int $agentSpaceId = null,
        ?int $settingAccountId = null
    ): AgentConnectionAddress {
        return parent::upsertAddress($agentConnection, $externalAddress, $displayName, $behaviour, $postingUse, $audience, $requiredAccountRight, $purposeName, $watchCooldownMinutes, $answersWithoutMention, $agentSpaceId, $settingAccountId);
    }

    protected function persistAddress(AgentConnectionAddress $agentConnectionAddress): void
    {
    }
}
