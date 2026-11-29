<?php

declare(strict_types=1);

namespace DDD\Domain\AI\Entities\Conversations\Schedules;

use DDD\Domain\Base\Entities\ObjectSet;

/**
 * The newest run of each of several schedules ({@see AIConversationScheduleNewestRun}); a schedule without a run has
 * no element.
 *
 * @property AIConversationScheduleNewestRun[] $elements
 * @method AIConversationScheduleNewestRun[] getElements()
 * @method AIConversationScheduleNewestRun|null first()
 * @method AIConversationScheduleNewestRun|null getByUniqueKey(string $uniqueKey)
 */
class AIConversationScheduleNewestRuns extends ObjectSet
{
    /**
     * @param int|null $scheduleId
     * @return AIConversationScheduleNewestRun|null the newest run of that schedule; null when it has none
     */
    public function getByScheduleId(?int $scheduleId): ?AIConversationScheduleNewestRun
    {
        if ($scheduleId === null) {
            return null;
        }
        foreach ($this->getElements() as $newestRun) {
            if ($newestRun->scheduleId === $scheduleId) {
                return $newestRun;
            }
        }
        return null;
    }
}
