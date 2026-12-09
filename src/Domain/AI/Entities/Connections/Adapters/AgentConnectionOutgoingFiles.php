<?php

declare(strict_types=1);

namespace DDD\Domain\AI\Entities\Connections\Adapters;

use DDD\Domain\Base\Entities\ObjectSet;

/**
 * The resolved files of one outward step, in the order the call named them ({@see AgentConnectionOutgoingFile}).
 * Since 0.43.0.
 *
 * @property AgentConnectionOutgoingFile[] $elements
 * @method AgentConnectionOutgoingFile[] getElements()
 */
class AgentConnectionOutgoingFiles extends ObjectSet
{
}
