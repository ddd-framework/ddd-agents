<?php

declare(strict_types=1);

namespace DDD\Domain\AI\Services\Drives;

use DDD\Domain\AI\Entities\Conversations\Agent\AgentToolCallProvenance;
use DDD\Domain\AI\Entities\Drives\AgentDriveMount;
use DDD\Domain\AI\Entities\Drives\AgentDriveSaveResult;
use DDD\Domain\AI\Entities\Drives\AgentFileTransferPlan;

/**
 * Optional for an {@see AgentDriveStore}: a mount the agent reads as read-only (a connected external drive) whose writes
 * a gate decides, not the mount's mode. {@see AgentFileTransfersService} hands such a store the WHOLE plan: it runs as
 * one step behind one approval (the gate names account, connection, drive and target), each file checked on its own.
 */
interface AgentDriveTransferTarget
{
    /** Whether this store takes a whole transfer into the mount through its own gate */
    public function handlesTransferInto(AgentDriveMount $agentDriveMount): bool;

    /**
     * Runs the plan into its target mount. A missing approval surfaces as the gate's exception (the consent or the
     * approval request), nothing is written then.
     */
    public function transferIntoMount(AgentToolCallProvenance $callProvenance, AgentFileTransferPlan $agentFileTransferPlan): AgentDriveSaveResult;
}
