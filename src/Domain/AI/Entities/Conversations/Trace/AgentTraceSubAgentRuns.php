<?php

declare(strict_types=1);

namespace DDD\Domain\AI\Entities\Conversations\Trace;

use DDD\Domain\Base\Entities\ObjectSet;

/**
 * The runs of one sub-agent, oldest first.
 *
 * @property AgentTraceSubAgentRun[] $elements
 * @method AgentTraceSubAgentRun[] getElements()
 * @method AgentTraceSubAgentRun|null first()
 * @method AgentTraceSubAgentRun|null getByUniqueKey(string $uniqueKey)
 */
class AgentTraceSubAgentRuns extends ObjectSet
{
}
