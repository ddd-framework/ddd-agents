<?php

declare(strict_types=1);

namespace DDD\Domain\AI\Entities\Conversations\Messages\Outcomes;

use DDD\Domain\Base\Entities\ObjectSet;

/**
 * The issues of one tool call's outcome ({@see ToolCallOutcome::$issues}), at most {@see ToolCallOutcome::MAX_ISSUES}.
 *
 * @property ToolCallOutcomeIssue[] $elements
 * @method ToolCallOutcomeIssue[] getElements()
 * @method ToolCallOutcomeIssue|null first()
 * @method ToolCallOutcomeIssue|null getByUniqueKey(string $uniqueKey)
 */
class ToolCallOutcomeIssues extends ObjectSet
{
}
