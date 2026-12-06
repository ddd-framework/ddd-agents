<?php

declare(strict_types=1);

namespace DDD\Tests\Agents\Domain\AI\Connections;

use DDD\Domain\AI\Entities\Connections\AgentConnection;
use DDD\Domain\AI\Entities\Connections\AgentConnectionLevelRequests;
use DDD\Domain\AI\Entities\Connections\AgentConnectionPermission;
use DDD\Domain\AI\Entities\Connections\AgentConnectionShareTarget;
use DDD\Infrastructure\Exceptions\ConflictException;
use DDD\Tests\Agents\Support\Connections\InMemoryAgentConnectionsService;
use DDD\Tests\Agents\Support\Connections\InMemoryPermissionsAgentConnectionConnectsService;
use DDD\Tests\Agents\Support\UnitTestCase;

/** A reconsent refuses a disconnected connection and, without named levels, asks again for the current ones */
class AgentConnectionReconsentStartTest extends UnitTestCase
{
    public function testADisconnectedConnectionIsRefusedWithAConflict(): void
    {
        $agentConnection = $this->buildConnection(AgentConnection::STATUS_REVOKED);
        $connectsService = new InMemoryPermissionsAgentConnectionConnectsService(new InMemoryAgentConnectionsService());

        $this->expectException(ConflictException::class);
        $this->expectExceptionMessage('connection_revoked');
        $connectsService->startOAuthReconsent($agentConnection, 4, AgentConnectionLevelRequests::newInstance());
    }

    public function testWithoutNamedLevelsTheCurrentLevelsAboveOffAreAskedAgain(): void
    {
        $agentConnection = $this->buildConnection(AgentConnection::STATUS_EXPIRED);
        $agentConnectionsService = new InMemoryAgentConnectionsService();
        foreach ([AgentConnectionPermission::CAPABILITY_FILES => AgentConnectionPermission::LEVEL_READ, AgentConnectionPermission::CAPABILITY_MAIL => AgentConnectionPermission::LEVEL_OFF, AgentConnectionPermission::CAPABILITY_CALENDAR => AgentConnectionPermission::LEVEL_DRAFT] as $capability => $level) {
            $agentConnectionPermission = AgentConnectionPermission::newInstance();
            $agentConnectionPermission->id = count($agentConnectionsService->permissions->getElements()) + 1;
            $agentConnectionPermission->agentConnectionId = (int)$agentConnection->id;
            $agentConnectionPermission->capability = $capability;
            $agentConnectionPermission->level = $level;
            $agentConnectionsService->permissions->add($agentConnectionPermission);
        }
        $connectsService = new InMemoryPermissionsAgentConnectionConnectsService($agentConnectionsService);

        self::assertSame(['FILES' => 'READ', 'CALENDAR' => 'DRAFT'], $connectsService->buildCurrentLevelRequestsForTest($agentConnection)->toLevelsByCapability());

        // a level stored above today's application limit is asked at the limit; a capability limited to OFF is left out
        $agentConnectionsService->capabilityLevelCeilings = [AgentConnectionPermission::CAPABILITY_CALENDAR => AgentConnectionPermission::LEVEL_READ, AgentConnectionPermission::CAPABILITY_FILES => AgentConnectionPermission::LEVEL_OFF];
        self::assertSame(['CALENDAR' => 'READ'], $connectsService->buildCurrentLevelRequestsForTest($agentConnection)->toLevelsByCapability());
    }

    public function testTheShareTargetCarriesVisibilityAndSpace(): void
    {
        $agentConnectionShareTarget = AgentConnectionShareTarget::of('AGENT_SPACE', 13);

        self::assertSame('AGENT_SPACE', $agentConnectionShareTarget->visibility);
        self::assertSame(13, $agentConnectionShareTarget->targetAgentSpaceId);
    }

    protected function buildConnection(string $status): AgentConnection
    {
        $agentConnection = AgentConnection::newInstance();
        $agentConnection->id = 51;
        $agentConnection->provider = AgentConnection::PROVIDER_FAKE;
        $agentConnection->status = $status;
        return $agentConnection;
    }
}
