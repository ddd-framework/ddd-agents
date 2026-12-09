<?php

declare(strict_types=1);

namespace DDD\Domain\AI\Entities\Connections\Permissions;

use DDD\Domain\Base\Entities\ObjectSet;

/**
 * The cells of a profile row, one per place ({@see AgentConnectionPermissionCell}). Since 0.47.0.
 *
 * @property AgentConnectionPermissionCell[] $elements
 * @method AgentConnectionPermissionCell[] getElements()
 * @method AgentConnectionPermissionCell|null first()
 */
class AgentConnectionPermissionCells extends ObjectSet
{
}
