<?php

declare(strict_types=1);

namespace DDD\Domain\AI\Entities\Conversations\Trace;

use DDD\Domain\Base\Entities\ObjectSet;

/**
 * Messages of a turn as the trace carries them, in order.
 *
 * @property AgentTraceMessage[] $elements
 * @method AgentTraceMessage[] getElements()
 * @method AgentTraceMessage|null first()
 * @method AgentTraceMessage|null getByUniqueKey(string $uniqueKey)
 */
class AgentTraceMessages extends ObjectSet
{
}
