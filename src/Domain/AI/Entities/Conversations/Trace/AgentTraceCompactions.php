<?php

declare(strict_types=1);

namespace DDD\Domain\AI\Entities\Conversations\Trace;

use DDD\Domain\Base\Entities\ObjectSet;

/**
 * Compaction nodes of a conversation as the trace shows them, in order.
 *
 * @property AgentTraceCompaction[] $elements
 * @method AgentTraceCompaction[] getElements()
 * @method AgentTraceCompaction|null first()
 * @method AgentTraceCompaction|null getByUniqueKey(string $uniqueKey)
 */
class AgentTraceCompactions extends ObjectSet
{
}
