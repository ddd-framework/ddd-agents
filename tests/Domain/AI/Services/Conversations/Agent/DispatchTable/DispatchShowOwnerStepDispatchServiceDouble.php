<?php

declare(strict_types=1);

namespace DDD\Tests\Agents\Domain\AI\Services\Conversations\Agent\DispatchTable;

use DDD\Domain\AI\Services\Conversations\Agent\AgentStepConfirmationsService;

/** The dispatch with the step service given by the test. */
class DispatchShowOwnerStepDispatchServiceDouble extends DispatchTableDispatchServiceDouble
{
    public AgentStepConfirmationsService $stepConfirmationsServiceDouble;

    protected function stepConfirmationsService(): AgentStepConfirmationsService
    {
        return $this->stepConfirmationsServiceDouble;
    }
}
