<?php

declare(strict_types=1);

namespace DDD\Domain\AI\Entities\Conversations\Trace;

use DDD\Domain\AI\Entities\Conversations\Agent\Decisions\AgentDecisionRecords;
use DDD\Domain\Base\Entities\ValueObject;

/**
 * The decision events of a turn paired with the records of the decision log: the record of each event that has one,
 * and the records without an event.
 */
class AgentTraceDecisionRecordMatch extends ValueObject
{
    /** @var AgentTraceDecisionEventMatches The record of each event that has one */
    public AgentTraceDecisionEventMatches $eventMatches;

    /** @var AgentDecisionRecords The records no event tells, in the order of the log */
    public AgentDecisionRecords $recordsWithoutEvent;

    public function __construct()
    {
        parent::__construct();
        $this->eventMatches = new AgentTraceDecisionEventMatches();
        $this->recordsWithoutEvent = new AgentDecisionRecords();
    }
}
