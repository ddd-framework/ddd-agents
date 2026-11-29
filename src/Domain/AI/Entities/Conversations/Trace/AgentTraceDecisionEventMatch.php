<?php

declare(strict_types=1);

namespace DDD\Domain\AI\Entities\Conversations\Trace;

use DDD\Domain\AI\Entities\Conversations\Agent\Decisions\AgentDecisionRecord;
use DDD\Domain\Base\Entities\ValueObject;

/**
 * A decision event of a turn paired with the record of the same call in the decision log.
 */
class AgentTraceDecisionEventMatch extends ValueObject
{
    /** @var int The position of the event among the decision events of the turn, from 0 */
    public int $eventPosition = 0;

    /** @var AgentDecisionRecord The record of the same call */
    public AgentDecisionRecord $decisionRecord;

    /**
     * @param int $eventPosition
     * @return string
     */
    public static function buildUniqueKeyOfEventPosition(int $eventPosition): string
    {
        return static::uniqueKeyStatic('event' . $eventPosition);
    }

    /** @return string The position of the event: one record per event */
    public function uniqueKey(): string
    {
        return static::buildUniqueKeyOfEventPosition($this->eventPosition);
    }
}
