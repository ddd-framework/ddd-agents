<?php

declare(strict_types=1);

namespace DDD\Domain\AI\Entities\Conversations\Trace;

use DDD\Domain\Base\Entities\ObjectSet;

/**
 * The attempt groups of one round ({@see AgentTurnSummary::$attemptGroups}), groups of two or more calls only.
 *
 * @property AgentTraceAttemptGroup[] $elements
 * @method AgentTraceAttemptGroup[] getElements()
 * @method AgentTraceAttemptGroup|null first()
 * @method AgentTraceAttemptGroup|null getByUniqueKey(string $uniqueKey)
 */
class AgentTraceAttemptGroups extends ObjectSet
{
}
