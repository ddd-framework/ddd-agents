<?php

declare(strict_types=1);

namespace DDD\Domain\AI\Entities\Conversations\Trace;

use DDD\Domain\Base\Entities\ObjectSet;

/**
 * Recorded file changes as the trace shows them, oldest first.
 *
 * @property AgentTraceFileChange[] $elements
 * @method AgentTraceFileChange[] getElements()
 * @method AgentTraceFileChange|null first()
 * @method AgentTraceFileChange|null getByUniqueKey(string $uniqueKey)
 */
class AgentTraceFileChanges extends ObjectSet
{
}
