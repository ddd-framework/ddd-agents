<?php

declare(strict_types=1);

namespace DDD\Tests\Agents\Support\Connections;

use DDD\Domain\AI\Entities\Connections\AgentConnection;
use DDD\Domain\AI\Entities\Connections\AgentConnectionCapabilityCeilings;

/**
 * A host's override of the share ceilings: with `$liftedLevelsByCapability` set, a share gives each capability the
 * level named there (a capability not named is left out); empty keeps the package default (READ). Records what the
 * hook was asked.
 */
class LiftedShareCeilingsAgentConnectionsService extends DriveRootSpacesAgentConnectionsService
{
    /** @var array<string, string> capability => the level the host gives a share; empty = the package default */
    public array $liftedLevelsByCapability = [];

    /** @var string[] one line per call of the hook: "<space>|<account>|<capabilities>" */
    public array $shareHookCalls = [];

    protected function buildShareCeilingsOfCapabilities(AgentConnection $agentConnection, array $sharedCapabilities, int $targetAgentSpaceId, int $sharedByAccountId): AgentConnectionCapabilityCeilings
    {
        $this->shareHookCalls[] = $targetAgentSpaceId . '|' . $sharedByAccountId . '|' . implode(',', $sharedCapabilities);
        if ($this->liftedLevelsByCapability === []) {
            return parent::buildShareCeilingsOfCapabilities($agentConnection, $sharedCapabilities, $targetAgentSpaceId, $sharedByAccountId);
        }
        return AgentConnectionCapabilityCeilings::fromLevelsByCapability($this->liftedLevelsByCapability);
    }
}
