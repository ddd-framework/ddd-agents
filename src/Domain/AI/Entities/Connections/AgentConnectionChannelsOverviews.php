<?php

declare(strict_types=1);

namespace DDD\Domain\AI\Entities\Connections;

use DDD\Domain\Base\Entities\ObjectSet;

/**
 * The channel overviews of the chat connections of a list, each connection once
 *
 * @property AgentConnectionChannelsOverview[] $elements
 * @method AgentConnectionChannelsOverview[] getElements()
 * @method AgentConnectionChannelsOverview|null first()
 */
class AgentConnectionChannelsOverviews extends ObjectSet
{
}
