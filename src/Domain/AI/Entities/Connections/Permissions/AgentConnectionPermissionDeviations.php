<?php

declare(strict_types=1);

namespace DDD\Domain\AI\Entities\Connections\Permissions;

use DDD\Domain\Base\Entities\ObjectSet;

/**
 * Where a permission profile differs from the preset it last took ({@see AgentConnectionPermissionDeviation}). Since 0.47.0.
 *
 * @property AgentConnectionPermissionDeviation[] $elements
 * @method AgentConnectionPermissionDeviation[] getElements()
 * @method AgentConnectionPermissionDeviation|null first()
 */
class AgentConnectionPermissionDeviations extends ObjectSet
{
}
