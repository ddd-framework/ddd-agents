<?php

declare(strict_types=1);

namespace DDD\Domain\AI\Entities\Conversations\Messages\Outcomes;

use DDD\Domain\Base\Entities\ObjectSet;

/**
 * The counts of one tool call's outcome ({@see ToolCallOutcome::$counts}), at most {@see ToolCallOutcome::MAX_COUNTS}.
 *
 * @property ToolCallOutcomeCount[] $elements
 * @method ToolCallOutcomeCount[] getElements()
 * @method ToolCallOutcomeCount|null first()
 * @method ToolCallOutcomeCount|null getByUniqueKey(string $uniqueKey)
 */
class ToolCallOutcomeCounts extends ObjectSet
{
}
