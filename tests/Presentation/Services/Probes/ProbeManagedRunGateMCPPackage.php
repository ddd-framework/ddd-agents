<?php

declare(strict_types=1);

namespace DDD\Tests\Agents\Presentation\Services\Probes;

use DDD\Domain\AI\Entities\Mandates\AgentMandate;
use DDD\Domain\AI\Entities\MCPPackages\MCPPackage;
use DDD\Domain\AI\Entities\MCPPackages\MCPTool;
use DDD\Domain\AI\Entities\MCPPackages\MCPToolAllowedInManagedRun;
use DDD\Domain\AI\Entities\MCPPackages\MCPToolEffect;
use DDD\Domain\AI\Entities\MCPPackages\MCPToolRequiresMandate;
use DDD\Domain\AI\Entities\MCPPackages\MCPToolRequiresOwnerConfirmation;
use DDD\Domain\AI\Entities\MCPPackages\MCPToolWritesAgentMemoryOnly;

/** Tools of every kind the gate of a managed schedule's run tells apart. */
class ProbeManagedRunGateMCPPackage extends MCPPackage
{
    /** Reads a record. */
    #[MCPTool]
    #[MCPToolEffect(MCPToolEffect::READ)]
    public function probeReadRecord(): string
    {
        return 'record';
    }

    /** Runs a command in the workspace. */
    #[MCPTool]
    #[MCPToolEffect(MCPToolEffect::WORKSPACE)]
    public function probeRunWorkspaceCommand(): string
    {
        return 'ran';
    }

    /** Changes customer data without a gate of its own. */
    #[MCPTool]
    #[MCPToolEffect(MCPToolEffect::WRITE)]
    public function probeChangeCustomerData(): string
    {
        return 'changed';
    }

    /** Removes a record without a gate of its own. */
    #[MCPTool]
    #[MCPToolEffect(MCPToolEffect::DELETE)]
    public function probeRemoveRecord(): string
    {
        return 'removed';
    }

    /** Declares no effect. */
    #[MCPTool]
    public function probeWithoutEffect(): string
    {
        return 'unknown';
    }

    /** Writes an internal note the run needs. */
    #[MCPTool]
    #[MCPToolEffect(MCPToolEffect::WRITE)]
    #[MCPToolAllowedInManagedRun('an internal note for the team, nobody outside reads it')]
    public function probeWriteInternalNote(): string
    {
        return 'noted';
    }

    /** Stores a memory. */
    #[MCPTool]
    #[MCPToolEffect(MCPToolEffect::WRITE)]
    #[MCPToolWritesAgentMemoryOnly('stores one memory row')]
    public function probeRemember(): string
    {
        return 'remembered';
    }

    /** Sends after its own consent step. */
    #[MCPTool]
    #[MCPToolEffect(MCPToolEffect::WRITE)]
    #[MCPToolRequiresOwnerConfirmation]
    public function probeSendAfterConsent(): string
    {
        return 'sent';
    }

    /** Acts under a mandate. */
    #[MCPTool]
    #[MCPToolEffect(MCPToolEffect::WRITE)]
    #[MCPToolRequiresMandate(AgentMandate::ACTION_STANDING_AUTOMATION)]
    public function probeActUnderMandate(): string
    {
        return 'acted';
    }
}
