<?php

declare(strict_types=1);

namespace DDD\Tests\Agents\Domain\AI\Connections;

use DDD\Domain\AI\Entities\Connections\AgentConnectionAddress;
use DDD\Tests\Agents\Support\UnitTestCase;

/**
 * Since the colleague mode (0.33) the posting use is independent of the behaviour: every behaviour keeps the use it is
 * given, a stored row of any behaviour counts with its stored use, and the values of older versions read as WATCH.
 */
class AgentConnectionAddressPostingUseTest extends UnitTestCase
{
    public function testAWriteKeepsThePostingUseWhateverTheBehaviour(): void
    {
        $agentConnectionAddress = AgentConnectionAddress::newInstance();
        foreach ([...AgentConnectionAddress::CURRENT_BEHAVIOURS, AgentConnectionAddress::BEHAVIOUR_ANSWER_MENTIONS, AgentConnectionAddress::BEHAVIOUR_MAY_POST] as $behaviour) {
            $agentConnectionAddress->setBehaviourAndPostingUse($behaviour, AgentConnectionAddress::USE_APPROVALS);
            self::assertSame($behaviour, $agentConnectionAddress->behaviour);
            self::assertSame(AgentConnectionAddress::USE_APPROVALS, $agentConnectionAddress->postingUse, $behaviour);
        }
    }

    public function testAStoredRowReadWhenAskedKeepsItsStoredPostingUse(): void
    {
        $agentConnectionAddress = AgentConnectionAddress::newInstance();
        $agentConnectionAddress->behaviour = AgentConnectionAddress::BEHAVIOUR_READ_WHEN_ASKED;
        $agentConnectionAddress->postingUse = AgentConnectionAddress::USE_APPROVALS;
        self::assertSame(AgentConnectionAddress::USE_APPROVALS, $agentConnectionAddress->getEffectivePostingUse());
    }

    public function testALegacyRowKeepsItsStoredPostingUseAndReadsAsWatch(): void
    {
        foreach ([AgentConnectionAddress::BEHAVIOUR_ANSWER_MENTIONS, AgentConnectionAddress::BEHAVIOUR_MAY_POST] as $behaviour) {
            $agentConnectionAddress = AgentConnectionAddress::newInstance();
            $agentConnectionAddress->behaviour = $behaviour;
            $agentConnectionAddress->postingUse = AgentConnectionAddress::USE_APPROVALS;
            self::assertSame(AgentConnectionAddress::USE_APPROVALS, $agentConnectionAddress->getEffectivePostingUse(), $behaviour);
            self::assertSame(AgentConnectionAddress::BEHAVIOUR_WATCH, $agentConnectionAddress->getEffectiveBehaviour(), $behaviour);
        }
    }
}
