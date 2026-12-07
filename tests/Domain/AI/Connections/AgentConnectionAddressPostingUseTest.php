<?php

declare(strict_types=1);

namespace DDD\Tests\Agents\Domain\AI\Connections;

use DDD\Domain\AI\Entities\Connections\AgentConnectionAddress;
use DDD\Tests\Agents\Support\UnitTestCase;

/**
 * A posting use belongs to a channel the agent may post in: a write stores NONE for every other behaviour, and a
 * stored row with the explicit behaviour READ_WHEN_ASKED counts as NONE. A row of the former default ANSWER_MENTIONS
 * keeps its stored use (written before the two fields were kept together).
 */
class AgentConnectionAddressPostingUseTest extends UnitTestCase
{
    public function testAWriteKeepsThePostingUseOnlyWithMayPost(): void
    {
        $agentConnectionAddress = AgentConnectionAddress::newInstance();
        $agentConnectionAddress->setBehaviourAndPostingUse(AgentConnectionAddress::BEHAVIOUR_MAY_POST, AgentConnectionAddress::USE_APPROVALS);
        self::assertSame(AgentConnectionAddress::USE_APPROVALS, $agentConnectionAddress->postingUse);

        foreach ([AgentConnectionAddress::BEHAVIOUR_ANSWER_MENTIONS, AgentConnectionAddress::BEHAVIOUR_READ_WHEN_ASKED] as $behaviour) {
            $agentConnectionAddress->setBehaviourAndPostingUse($behaviour, AgentConnectionAddress::USE_APPROVALS);
            self::assertSame($behaviour, $agentConnectionAddress->behaviour);
            self::assertSame(AgentConnectionAddress::USE_NONE, $agentConnectionAddress->postingUse, $behaviour);
        }
    }

    public function testAStoredRowReadWhenAskedPostsNothingWhateverItStores(): void
    {
        $agentConnectionAddress = AgentConnectionAddress::newInstance();
        $agentConnectionAddress->behaviour = AgentConnectionAddress::BEHAVIOUR_READ_WHEN_ASKED;
        $agentConnectionAddress->postingUse = AgentConnectionAddress::USE_APPROVALS;
        self::assertSame(AgentConnectionAddress::USE_NONE, $agentConnectionAddress->getEffectivePostingUse());
    }

    public function testALegacyRowKeepsItsStoredPostingUse(): void
    {
        foreach ([AgentConnectionAddress::BEHAVIOUR_ANSWER_MENTIONS, AgentConnectionAddress::BEHAVIOUR_MAY_POST] as $behaviour) {
            $agentConnectionAddress = AgentConnectionAddress::newInstance();
            $agentConnectionAddress->behaviour = $behaviour;
            $agentConnectionAddress->postingUse = AgentConnectionAddress::USE_APPROVALS;
            self::assertSame(AgentConnectionAddress::USE_APPROVALS, $agentConnectionAddress->getEffectivePostingUse(), $behaviour);
        }
    }
}
