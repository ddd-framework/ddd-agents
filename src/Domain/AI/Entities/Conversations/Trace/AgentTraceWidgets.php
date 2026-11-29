<?php

declare(strict_types=1);

namespace DDD\Domain\AI\Entities\Conversations\Trace;

use DDD\Domain\Base\Entities\ObjectSet;

/**
 * The widgets a text shows, in order.
 *
 * @property AgentTraceWidget[] $elements
 * @method AgentTraceWidget[] getElements()
 * @method AgentTraceWidget|null first()
 * @method AgentTraceWidget|null getByUniqueKey(string $uniqueKey)
 */
class AgentTraceWidgets extends ObjectSet
{
}
