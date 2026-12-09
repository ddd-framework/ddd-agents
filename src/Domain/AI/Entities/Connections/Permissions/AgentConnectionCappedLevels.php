<?php

declare(strict_types=1);

namespace DDD\Domain\AI\Entities\Connections\Permissions;

use DDD\Domain\Base\Entities\ObjectSet;

/**
 * The connections whose set level an application ceiling caps ({@see AgentConnectionCappedLevel}). Since 0.47.0.
 *
 * @property AgentConnectionCappedLevel[] $elements
 * @method AgentConnectionCappedLevel[] getElements()
 * @method AgentConnectionCappedLevel|null first()
 */
class AgentConnectionCappedLevels extends ObjectSet
{
}
