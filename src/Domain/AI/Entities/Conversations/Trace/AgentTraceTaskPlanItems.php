<?php

declare(strict_types=1);

namespace DDD\Domain\AI\Entities\Conversations\Trace;

use DDD\Domain\Base\Entities\ObjectSet;

/**
 * The items of a task plan as the trace shows them, in plan order.
 *
 * @property AgentTraceTaskPlanItem[] $elements
 * @method AgentTraceTaskPlanItem[] getElements()
 * @method AgentTraceTaskPlanItem|null first()
 * @method AgentTraceTaskPlanItem|null getByUniqueKey(string $uniqueKey)
 */
class AgentTraceTaskPlanItems extends ObjectSet
{
}
