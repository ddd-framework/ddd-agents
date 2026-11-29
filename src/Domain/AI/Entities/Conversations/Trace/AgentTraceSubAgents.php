<?php

declare(strict_types=1);

namespace DDD\Domain\AI\Entities\Conversations\Trace;

use DDD\Domain\Base\Entities\ObjectSet;

/**
 * Sub-agents of a conversation as the trace shows them, in the order of their `delegate` calls.
 *
 * @property AgentTraceSubAgent[] $elements
 * @method AgentTraceSubAgent[] getElements()
 * @method AgentTraceSubAgent|null first()
 * @method AgentTraceSubAgent|null getByUniqueKey(string $uniqueKey)
 */
class AgentTraceSubAgents extends ObjectSet
{
}
