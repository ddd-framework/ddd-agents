<?php

declare(strict_types=1);

namespace DDD\Domain\AI\Entities\Conversations\Messages\Outcomes;

use DDD\Domain\Base\Entities\ObjectSet;

/**
 * The readable order of one tool call ({@see ToolCallOutcome::$order}), at most {@see ToolCallOutcome::MAX_ORDER_FACTS}.
 *
 * @property ToolCallOutcomeFact[] $elements
 * @method ToolCallOutcomeFact[] getElements()
 * @method ToolCallOutcomeFact|null first()
 * @method ToolCallOutcomeFact|null getByUniqueKey(string $uniqueKey)
 */
class ToolCallOutcomeFacts extends ObjectSet
{
}
