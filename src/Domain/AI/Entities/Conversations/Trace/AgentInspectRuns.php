<?php

declare(strict_types=1);

namespace DDD\Domain\AI\Entities\Conversations\Trace;

use DDD\Domain\Base\Entities\ObjectSet;

/**
 * The runs of a conversation's background-job tools, newest first.
 *
 * @property AgentInspectRun[] $elements
 * @method AgentInspectRun[] getElements()
 * @method AgentInspectRun|null first()
 * @method AgentInspectRun|null getByUniqueKey(string $uniqueKey)
 */
class AgentInspectRuns extends ObjectSet
{
}
