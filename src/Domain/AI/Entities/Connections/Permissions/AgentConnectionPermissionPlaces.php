<?php

declare(strict_types=1);

namespace DDD\Domain\AI\Entities\Connections\Permissions;

use DDD\Domain\Base\Entities\ObjectSet;

/**
 * The places of a permission profile, in the order of the columns ({@see AgentConnectionPermissionPlace}). Since 0.47.0.
 *
 * @property AgentConnectionPermissionPlace[] $elements
 * @method AgentConnectionPermissionPlace[] getElements()
 * @method AgentConnectionPermissionPlace|null first()
 */
class AgentConnectionPermissionPlaces extends ObjectSet
{
}
