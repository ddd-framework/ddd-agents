<?php

declare(strict_types=1);

namespace DDD\Tests\Agents\Presentation\Mcp\AI;

use DDD\Domain\AI\Entities\Mandates\AgentMandate;
use DDD\Domain\AI\Services\Mandates\AgentScheduleApprovalsService;

/**
 * The approvals of a store without order rows: a draft waits for an approval no row describes, so no approval widget
 * is shown. For the tool tests that edit a draft without a database.
 */
class ScheduleApprovalsServiceWithoutOrderRowsDouble extends AgentScheduleApprovalsService
{
    public function findActiveOrderOfSchedule(int $scheduleId): ?AgentMandate
    {
        return null;
    }

    public function findProposedOrderOfSchedule(int $scheduleId): ?AgentMandate
    {
        return null;
    }
}
