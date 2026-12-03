<?php

declare(strict_types=1);

namespace DDD\Tests\Agents\Domain\AI\Services\Conversations\Schedules;

use DDD\Domain\AI\Entities\Conversations\Schedules\AIConversationSchedule;

/** A schedule that records its targeted writes (the column names) instead of storing them */
class PartialWriteRecordingScheduleDouble extends AIConversationSchedule
{
    /** @var string[][] the column names of every targeted write, in order */
    public array $recordedPartialWrites = [];

    public function updatePartialIgnoringRights(string ...$propertyNames): static
    {
        $this->recordedPartialWrites[] = $propertyNames;
        return $this;
    }
}
