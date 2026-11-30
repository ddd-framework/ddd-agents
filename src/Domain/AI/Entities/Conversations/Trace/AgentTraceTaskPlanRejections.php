<?php

declare(strict_types=1);

namespace DDD\Domain\AI\Entities\Conversations\Trace;

use DDD\Domain\AI\Entities\Conversations\Agent\TaskPlanUpdateRejections;
use DDD\Domain\Base\Entities\ObjectSet;

/**
 * The rejection lines of a refused plan call (`update_task_plan`, `set_task_status`) in the order the agent read them.
 *
 * @property AgentTraceTaskPlanRejection[] $elements
 * @method AgentTraceTaskPlanRejection[] getElements()
 * @method AgentTraceTaskPlanRejection|null first()
 * @method AgentTraceTaskPlanRejection|null getByUniqueKey(string $uniqueKey)
 */
class AgentTraceTaskPlanRejections extends ObjectSet
{
    /**
     * @param string $resultText the result text of the plan call, secrets shortened
     * @return static|null null when the result carries no rejection block
     */
    public static function fromResultText(string $resultText): ?static
    {
        $agentTraceTaskPlanRejections = new static();
        foreach (TaskPlanUpdateRejections::readLinesOfRenderedBlock($resultText) as $rejectionLine) {
            $agentTraceTaskPlanRejection = AgentTraceTaskPlanRejection::ofLine($rejectionLine);
            $agentTraceTaskPlanRejections->add($agentTraceTaskPlanRejection);
        }
        return !$agentTraceTaskPlanRejections->isEmpty() ? $agentTraceTaskPlanRejections : null;
    }
}
