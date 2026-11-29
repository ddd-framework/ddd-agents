<?php

declare(strict_types=1);

namespace DDD\Domain\AI\Entities\Conversations\Trace;

use DDD\Domain\Base\Entities\ValueObject;

/**
 * How many conversations one segment of the list of inspected conversations holds under the list's other filters
 * (period, scope, search, …).
 */
class AgentInspectSegmentCount extends ValueObject
{
    /** @var string The segment: one of the AgentInspectFilters::SEGMENT_* constants */
    public string $segment = AgentInspectFilters::SEGMENT_ALL;

    /** @var int The conversations the segment lists */
    public int $conversationCount = 0;

    /**
     * @param string $segment
     * @param int $conversationCount
     * @return static
     */
    public static function of(string $segment, int $conversationCount): static
    {
        $agentInspectSegmentCount = new static();
        $agentInspectSegmentCount->segment = $segment;
        $agentInspectSegmentCount->conversationCount = $conversationCount;
        return $agentInspectSegmentCount;
    }
}
