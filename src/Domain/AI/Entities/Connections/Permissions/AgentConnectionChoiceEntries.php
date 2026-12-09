<?php

declare(strict_types=1);

namespace DDD\Domain\AI\Entities\Connections\Permissions;

use DDD\Domain\Base\Entities\ObjectSet;

/**
 * The connections of one row of the choice table ({@see AgentConnectionChoiceEntry}). Since 0.47.0.
 *
 * @property AgentConnectionChoiceEntry[] $elements
 * @method AgentConnectionChoiceEntry[] getElements()
 * @method AgentConnectionChoiceEntry|null first()
 */
class AgentConnectionChoiceEntries extends ObjectSet
{
}
