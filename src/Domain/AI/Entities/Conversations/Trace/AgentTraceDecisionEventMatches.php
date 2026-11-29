<?php

declare(strict_types=1);

namespace DDD\Domain\AI\Entities\Conversations\Trace;

use DDD\Domain\AI\Entities\Conversations\Agent\Decisions\AgentDecisionRecord;
use DDD\Domain\Base\Entities\ObjectSet;

/**
 * The decision events of a turn that have a record in the decision log, by the position of the event.
 *
 * @property AgentTraceDecisionEventMatch[] $elements
 * @method AgentTraceDecisionEventMatch[] getElements()
 * @method AgentTraceDecisionEventMatch|null first()
 * @method AgentTraceDecisionEventMatch|null getByUniqueKey(string $uniqueKey)
 */
class AgentTraceDecisionEventMatches extends ObjectSet
{
    /**
     * @param int $eventPosition
     * @return AgentDecisionRecord|null The record of the event at a position, or null
     */
    public function findRecordOfEventPosition(int $eventPosition): ?AgentDecisionRecord
    {
        return $this->getByUniqueKey(AgentTraceDecisionEventMatch::buildUniqueKeyOfEventPosition($eventPosition))?->decisionRecord;
    }
}
