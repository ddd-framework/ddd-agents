<?php

declare(strict_types=1);

namespace DDD\Tests\Agents\Domain\AI\Services\Conversations;

use DDD\Domain\AI\Entities\Conversations\Schedules\AIConversationSchedule;
use DDD\Domain\AI\Services\Conversations\AIConversationSchedulesService;

/** The schedules service with the outcome its owner notice of a finished run carries made readable. */
class SchedulesServiceExposingRunOutcomeDouble extends AIConversationSchedulesService
{
    public function readNewestRunOutcomeText(AIConversationSchedule $schedule): ?string
    {
        return $this->findNewestRunOutcomeText($schedule);
    }
}
