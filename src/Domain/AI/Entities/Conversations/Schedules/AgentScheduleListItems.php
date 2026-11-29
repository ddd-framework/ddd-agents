<?php

declare(strict_types=1);

namespace DDD\Domain\AI\Entities\Conversations\Schedules;

use DDD\Domain\Base\Entities\ObjectSet;

/**
 * The schedules of an admin list ({@see AgentScheduleListItem}), newest first.
 *
 * @property AgentScheduleListItem[] $elements
 * @method AgentScheduleListItem[] getElements()
 * @method AgentScheduleListItem|null first()
 * @method AgentScheduleListItem|null getByUniqueKey(string $uniqueKey)
 */
class AgentScheduleListItems extends ObjectSet
{
    /**
     * The accounts that own the listed schedules.
     *
     * @return int[]
     */
    public function getOwnerAccountIds(): array
    {
        $ownerAccountIds = [];
        foreach ($this->getElements() as $agentScheduleListItem) {
            if ($agentScheduleListItem->ownerAccountId !== null) {
                $ownerAccountIds[$agentScheduleListItem->ownerAccountId] = $agentScheduleListItem->ownerAccountId;
            }
        }
        return array_values($ownerAccountIds);
    }
}
