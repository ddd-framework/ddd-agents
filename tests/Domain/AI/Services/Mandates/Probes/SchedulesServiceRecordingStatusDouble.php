<?php

declare(strict_types=1);

namespace DDD\Tests\Agents\Domain\AI\Services\Mandates\Probes;

use DDD\Domain\AI\Entities\Conversations\Schedules\AIConversationSchedule;
use DDD\Domain\AI\Services\Conversations\AIConversationSchedulesService;

/** The schedules service whose status write only sets the status in memory. */
class SchedulesServiceRecordingStatusDouble extends AIConversationSchedulesService
{
    public function transitionStatus(AIConversationSchedule $schedule, string $status): void
    {
        $schedule->status = $status;
    }
}
