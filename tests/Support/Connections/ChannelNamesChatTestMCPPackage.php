<?php

declare(strict_types=1);

namespace DDD\Tests\Agents\Support\Connections;

use DDD\Domain\AI\Entities\Connections\AgentConnection;
use DDD\Domain\AI\Services\Connections\Adapters\Fake\FakeAgentConnectionAdapter;

/** The chat tools of {@see SpaceCheckFirstChatTestMCPPackage} with the FAKE adapter, for a read or post that passes the gates */
class ChannelNamesChatTestMCPPackage extends SpaceCheckFirstChatTestMCPPackage
{
    protected function getCapabilityAdapter(AgentConnection $agentConnection, string $capabilityInterface): object
    {
        return new FakeAgentConnectionAdapter();
    }
}
