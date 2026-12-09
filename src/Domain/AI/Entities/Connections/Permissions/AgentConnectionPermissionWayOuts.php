<?php

declare(strict_types=1);

namespace DDD\Domain\AI\Entities\Connections\Permissions;

use DDD\Domain\Base\Entities\ObjectSet;

/**
 * The ways out the explainer offers ({@see AgentConnectionPermissionWayOut}). Since 0.47.0.
 *
 * @property AgentConnectionPermissionWayOut[] $elements
 * @method AgentConnectionPermissionWayOut[] getElements()
 * @method AgentConnectionPermissionWayOut|null first()
 */
class AgentConnectionPermissionWayOuts extends ObjectSet
{
}
