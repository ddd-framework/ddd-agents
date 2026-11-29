<?php

declare(strict_types=1);

namespace DDD\Domain\AI\Entities\Conversations\Trace;

use DDD\Domain\Base\Entities\ObjectSet;

/**
 * The conversations of each segment of the list, in the order of {@see AgentInspectFilters::SEGMENTS}.
 *
 * @property AgentInspectSegmentCount[] $elements
 * @method AgentInspectSegmentCount[] getElements()
 * @method AgentInspectSegmentCount|null first()
 * @method AgentInspectSegmentCount|null getByUniqueKey(string $uniqueKey)
 */
class AgentInspectSegmentCounts extends ObjectSet
{
}
