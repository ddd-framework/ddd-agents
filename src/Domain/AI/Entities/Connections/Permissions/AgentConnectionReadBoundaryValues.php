<?php

declare(strict_types=1);

namespace DDD\Domain\AI\Entities\Connections\Permissions;

use DDD\Domain\Base\Entities\ObjectSet;

/**
 * The values of a read boundary or its choices ({@see AgentConnectionReadBoundaryValue}). Since 0.47.0.
 *
 * @property AgentConnectionReadBoundaryValue[] $elements
 * @method AgentConnectionReadBoundaryValue[] getElements()
 * @method AgentConnectionReadBoundaryValue|null first()
 */
class AgentConnectionReadBoundaryValues extends ObjectSet
{
}
