<?php

declare(strict_types=1);

namespace DDD\Domain\AI\Entities\Connections;

use DDD\Domain\Base\Entities\ObjectSet;

/**
 * The lines of the connections redesign's data step ({@see AgentConnectionLegacyDefaultMove}), newest connection first
 *
 * @property AgentConnectionLegacyDefaultMove[] $elements
 * @method AgentConnectionLegacyDefaultMove[] getElements()
 * @method AgentConnectionLegacyDefaultMove|null first()
 */
class AgentConnectionLegacyDefaultMoves extends ObjectSet
{
}
