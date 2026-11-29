<?php

declare(strict_types=1);

namespace DDD\Domain\AI\Entities\Conversations\Trace;

use DDD\Domain\Base\Entities\ObjectSet;

/**
 * The mounts a conversation touched files in, each with its files.
 *
 * @property AgentInspectTouchedMount[] $elements
 * @method AgentInspectTouchedMount[] getElements()
 * @method AgentInspectTouchedMount|null first()
 * @method AgentInspectTouchedMount|null getByUniqueKey(string $uniqueKey)
 */
class AgentInspectTouchedMounts extends ObjectSet
{
}
