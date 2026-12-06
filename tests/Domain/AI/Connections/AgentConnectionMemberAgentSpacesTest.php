<?php

declare(strict_types=1);

namespace DDD\Tests\Agents\Domain\AI\Connections;

use DDD\Tests\Agents\Support\Connections\InMemoryAgentConnectionsService;
use DDD\Tests\Agents\Support\UnitTestCase;

/** The bulk membership hook answers like the single check, in the given order */
class AgentConnectionMemberAgentSpacesTest extends UnitTestCase
{
    public function testTheBulkHookKeepsTheSpacesTheAccountIsAMemberOfInOrder(): void
    {
        $agentConnectionsService = new InMemoryAgentConnectionsService();
        $agentConnectionsService->memberAgentSpaceIdsByAccountId[5] = [13, 11];

        self::assertSame([11, 13], $agentConnectionsService->findMemberAgentSpaceIds(5, [11, 12, 13]));
        self::assertSame([], $agentConnectionsService->findMemberAgentSpaceIds(6, [11, 13]), 'no membership, fail closed');
        self::assertSame([], $agentConnectionsService->findMemberAgentSpaceIds(5, []));
    }
}
