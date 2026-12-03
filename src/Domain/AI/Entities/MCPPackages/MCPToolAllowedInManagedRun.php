<?php

declare(strict_types=1);

namespace DDD\Domain\AI\Entities\MCPPackages;

use Attribute;

/**
 * Marks a WRITE or DELETE #[MCPTool] that may run in an owner-absent run of a managed schedule (a run under an
 * approved order) although no permission of the order covers it: an internal write the run needs to do its work and
 * that reaches no one outside (its task plan, its own notes on a record, its goals), named with the reason.
 *
 * Without it such a run refuses every WRITE or DELETE that has no gate of its own
 * ({@see \DDD\Presentation\Mcp\Services\MCPToolExecutorService::refuseUngatedWriteInManagedRun()}): a tool with
 * {@see MCPToolRequiresMandate} or {@see MCPToolRequiresOwnerConfirmation} is decided by the order through its gate,
 * a write of a connected service by the order's connection rows; a write that only changes the agent's memory
 * ({@see MCPToolWritesAgentMemoryOnly}) or its workspace ({@see MCPToolEffect::WORKSPACE}) passes as well. A legacy
 * schedule, a run a person wrote into and every call outside a schedule keep the rules they had.
 *
 * Put it only on a write whose effect the approved order already implies: a write that changes customer data, sends,
 * publishes or removes something needs a gate, not this attribute. An application that binds the tool on its own
 * package class repeats the attribute there.
 *
 *   #[MCPTool, MCPToolEffect(MCPToolEffect::WRITE), MCPToolAllowedInManagedRun('the run updates its own task plan')]
 *   public function updateTaskPlan(...): ... {}
 */
#[Attribute(Attribute::TARGET_METHOD)]
readonly class MCPToolAllowedInManagedRun
{
    /**
     * @param string $reason Why the run needs this write and why it reaches no one outside (shown in reviews and tests)
     */
    public function __construct(public string $reason)
    {
    }
}
