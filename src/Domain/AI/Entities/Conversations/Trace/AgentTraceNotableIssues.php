<?php

declare(strict_types=1);

namespace DDD\Domain\AI\Entities\Conversations\Trace;

use DDD\Domain\Base\Entities\ObjectSet;

/**
 * The notable issues of a round or, on {@see AgentTurnTraces::$notableIssues}, of every round of the window.
 *
 * @property AgentTraceNotableIssue[] $elements
 * @method AgentTraceNotableIssue[] getElements()
 * @method AgentTraceNotableIssue|null first()
 * @method AgentTraceNotableIssue|null getByUniqueKey(string $uniqueKey)
 */
class AgentTraceNotableIssues extends ObjectSet
{
}
