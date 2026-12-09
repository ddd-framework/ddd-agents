<?php

declare(strict_types=1);

namespace DDD\Domain\AI\Entities\Connections\Permissions;

use DDD\Domain\Base\Entities\ObjectSet;

/**
 * The rows of a permission profile, one per capability ({@see AgentConnectionPermissionRow}). Since 0.47.0.
 *
 * @property AgentConnectionPermissionRow[] $elements
 * @method AgentConnectionPermissionRow[] getElements()
 * @method AgentConnectionPermissionRow|null first()
 */
class AgentConnectionPermissionRows extends ObjectSet
{
}
