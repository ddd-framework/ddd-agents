<?php

declare(strict_types=1);

namespace DDD\Tests\Agents\Domain\AI\Services\Conversations;

use DDD\Domain\AI\Entities\Conversations\Purposes\ScheduleRunPurpose;
use DDD\Domain\AI\Entities\Conversations\Schedules\AIConversationSchedule;
use RuntimeException;

/** A run purpose whose pre-check answers as the test scripts it, or throws; the schedules it was asked for are recorded */
class ScheduleRunPurposeWithScriptedWorkDouble extends ScheduleRunPurpose
{
    public bool $scriptedHasWork = true;

    public bool $scriptedCheckThrows = false;

    /** @var int[] The ids of the schedules the pre-check was asked for */
    public array $askedScheduleIds = [];

    public function hasWorkForRun(AIConversationSchedule $schedule): bool
    {
        $this->askedScheduleIds[] = (int)$schedule->id;
        if ($this->scriptedCheckThrows) {
            throw new RuntimeException('the work check of the test failed');
        }
        return $this->scriptedHasWork;
    }
}
