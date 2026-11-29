<?php

declare(strict_types=1);

namespace DDD\Domain\AI\Entities\Conversations\Schedules;

use DDD\Domain\Base\Entities\ObjectSet;

/**
 * Runs of a schedule ({@see AIConversationScheduleRunSummary}), newest first.
 *
 * @property AIConversationScheduleRunSummary[] $elements
 * @method AIConversationScheduleRunSummary[] getElements()
 * @method AIConversationScheduleRunSummary|null first()
 * @method AIConversationScheduleRunSummary|null getByUniqueKey(string $uniqueKey)
 */
class AIConversationScheduleRunSummaries extends ObjectSet
{
}
