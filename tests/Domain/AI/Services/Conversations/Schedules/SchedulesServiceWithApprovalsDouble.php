<?php

declare(strict_types=1);

namespace DDD\Tests\Agents\Domain\AI\Services\Conversations\Schedules;

use DDD\Domain\AI\Services\Conversations\AIConversationSchedulesService;
use DDD\Domain\AI\Services\Mandates\AgentScheduleApprovalsService;

/** The schedules service over a given approvals service (the order rows held in memory) */
class SchedulesServiceWithApprovalsDouble extends AIConversationSchedulesService
{
    public function __construct(public AgentScheduleApprovalsService $scheduleApprovalsService)
    {
    }

    protected function getScheduleApprovalsService(): AgentScheduleApprovalsService
    {
        return $this->scheduleApprovalsService;
    }
}
