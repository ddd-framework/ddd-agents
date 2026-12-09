<?php

declare(strict_types=1);

namespace DDD\Domain\AI\Entities\Conversations\Messages\Outcomes;

use DDD\Domain\Base\Entities\ObjectSet;

/**
 * The notes of one tool call's outcome ({@see ToolCallOutcome::$notes}), at most {@see ToolCallOutcome::MAX_NOTES}.
 *
 * @property ToolCallOutcomeNote[] $elements
 * @method ToolCallOutcomeNote[] getElements()
 * @method ToolCallOutcomeNote|null first()
 * @method ToolCallOutcomeNote|null getByUniqueKey(string $uniqueKey)
 */
class ToolCallOutcomeNotes extends ObjectSet
{
}
