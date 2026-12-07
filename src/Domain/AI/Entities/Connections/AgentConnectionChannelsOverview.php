<?php

declare(strict_types=1);

namespace DDD\Domain\AI\Entities\Connections;

use DDD\Domain\Base\Entities\ValueObject;

/**
 * The channels of one chat connection in a line of the connection list: how many are released and which ones the
 * agent posts to on its own ("9 channels · #support posts reports"). From the stored addresses, no provider call.
 */
class AgentConnectionChannelsOverview extends ValueObject
{
    public int $agentConnectionId = 0;

    /** @var int The released channels (the connection's addresses) */
    public int $releasedChannelCount = 0;

    /** @var AgentConnectionAddresses The released channels with a posting use other than NONE */
    public AgentConnectionAddresses $postingChannels;

    public function __construct()
    {
        $this->postingChannels = AgentConnectionAddresses::newInstance();
        parent::__construct();
    }

    /** The overview of a connection's addresses */
    public static function ofAddresses(int $agentConnectionId, AgentConnectionAddresses $agentConnectionAddresses): static
    {
        $agentConnectionChannelsOverview = static::newInstance();
        $agentConnectionChannelsOverview->agentConnectionId = $agentConnectionId;
        foreach ($agentConnectionAddresses->getElements() as $agentConnectionAddress) {
            $agentConnectionChannelsOverview->releasedChannelCount++;
            if ($agentConnectionAddress->getEffectivePostingUse() !== AgentConnectionAddress::USE_NONE) {
                $agentConnectionChannelsOverview->postingChannels->add($agentConnectionAddress);
            }
        }
        return $agentConnectionChannelsOverview;
    }

    public function uniqueKey(): string
    {
        return static::uniqueKeyStatic((string)$this->agentConnectionId);
    }
}
