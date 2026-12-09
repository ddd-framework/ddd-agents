<?php

declare(strict_types=1);

namespace DDD\Domain\AI\Entities\Connections\Permissions;

use DDD\Domain\Base\Entities\ObjectSet;

/**
 * The rows of the choice table, one per capability ({@see AgentConnectionChoiceRow}). Since 0.47.0.
 *
 * @property AgentConnectionChoiceRow[] $elements
 * @method AgentConnectionChoiceRow[] getElements()
 * @method AgentConnectionChoiceRow|null first()
 */
class AgentConnectionChoiceRows extends ObjectSet
{
}
