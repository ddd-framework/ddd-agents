<?php

declare(strict_types=1);

namespace DDD\Domain\AI\Entities\Connections\Adapters;

use DDD\Domain\Base\Entities\ObjectSet;

/**
 * The events of one delivery that no worker gets ({@see AgentConnectionDroppedInbound}).
 *
 * @property AgentConnectionDroppedInbound[] $elements
 * @method AgentConnectionDroppedInbound[] getElements()
 * @method AgentConnectionDroppedInbound|null first()
 */
class AgentConnectionDroppedInbounds extends ObjectSet
{
}
