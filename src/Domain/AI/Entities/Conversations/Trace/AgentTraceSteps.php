<?php

declare(strict_types=1);

namespace DDD\Domain\AI\Entities\Conversations\Trace;

use DDD\Domain\Base\Entities\ObjectSet;

/**
 * The steps of a turn (or of a window of turns), in order.
 *
 * @property AgentTraceStep[] $elements
 * @method AgentTraceStep[] getElements()
 * @method AgentTraceStep|null first()
 * @method AgentTraceStep|null getByUniqueKey(string $uniqueKey)
 */
class AgentTraceSteps extends ObjectSet
{
}
