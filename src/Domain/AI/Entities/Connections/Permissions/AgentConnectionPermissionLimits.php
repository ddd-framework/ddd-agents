<?php

declare(strict_types=1);

namespace DDD\Domain\AI\Entities\Connections\Permissions;

use DDD\Domain\Base\Entities\ObjectSet;

/**
 * The limits of one cell in the gate's order ({@see AgentConnectionPermissionLimit}). Since 0.47.0.
 *
 * @property AgentConnectionPermissionLimit[] $elements
 * @method AgentConnectionPermissionLimit[] getElements()
 * @method AgentConnectionPermissionLimit|null first()
 */
class AgentConnectionPermissionLimits extends ObjectSet
{
}
