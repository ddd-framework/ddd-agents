<?php

declare(strict_types=1);

namespace DDD\Domain\AI\Entities\Connections\Permissions;

use DDD\Domain\Base\Entities\ObjectSet;

/**
 * The lines of a change preview ({@see AgentConnectionPermissionChangeLine}). Since 0.47.0.
 *
 * @property AgentConnectionPermissionChangeLine[] $elements
 * @method AgentConnectionPermissionChangeLine[] getElements()
 * @method AgentConnectionPermissionChangeLine|null first()
 */
class AgentConnectionPermissionChangeLines extends ObjectSet
{
}
