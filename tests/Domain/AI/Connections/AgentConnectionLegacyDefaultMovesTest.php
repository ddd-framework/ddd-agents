<?php

declare(strict_types=1);

namespace DDD\Tests\Agents\Domain\AI\Connections;

use DDD\Domain\AI\Entities\Connections\AgentConnectionLegacyDefaultMove;
use DDD\Domain\AI\Entities\Connections\AgentConnectionLegacyDefaultMoves;
use DDD\Domain\AI\Entities\Connections\AgentConnectionPermission;
use DDD\Tests\Agents\Support\UnitTestCase;

/**
 * The lines of the connections redesign's data step: one per connection and capability, typed instead of arrays.
 */
class AgentConnectionLegacyDefaultMovesTest extends UnitTestCase
{
    public function testOneLinePerConnectionAndCapability(): void
    {
        $agentConnectionLegacyDefaultMoves = AgentConnectionLegacyDefaultMoves::newInstance();
        $mailMove = AgentConnectionLegacyDefaultMove::create(7, 3, AgentConnectionPermission::CAPABILITY_MAIL, AgentConnectionLegacyDefaultMove::RESULT_WOULD_BECOME_STANDARD);
        $calendarMove = AgentConnectionLegacyDefaultMove::create(7, 3, AgentConnectionPermission::CAPABILITY_CALENDAR, AgentConnectionLegacyDefaultMove::buildResultSkippedForOtherStandard(9));
        $noOwnerMove = AgentConnectionLegacyDefaultMove::create(8, 0, AgentConnectionLegacyDefaultMove::CAPABILITY_WHOLE_CONNECTION, AgentConnectionLegacyDefaultMove::RESULT_SKIPPED_NO_OWNER);
        $agentConnectionLegacyDefaultMoves->add($mailMove);
        $agentConnectionLegacyDefaultMoves->add($calendarMove);
        $agentConnectionLegacyDefaultMoves->add($noOwnerMove);

        self::assertSame(3, $agentConnectionLegacyDefaultMoves->count());
        self::assertSame('skipped: connection #9 is the standard already', $calendarMove->result);
        self::assertSame(0, $noOwnerMove->ownerAccountId);
        self::assertSame('-', $noOwnerMove->capability);
        self::assertNotSame($mailMove->uniqueKey(), $calendarMove->uniqueKey());
    }
}
