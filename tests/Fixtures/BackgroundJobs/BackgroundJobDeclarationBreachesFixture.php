<?php

declare(strict_types=1);

namespace DDD\Tests\Agents\Fixtures\BackgroundJobs;

use DDD\Domain\AI\Entities\MCPPackages\MCPTool;
use DDD\Domain\AI\Entities\MCPPackages\MCPToolEffect;
use DDD\Domain\AI\Entities\MCPPackages\MCPToolImageBudget;
use DDD\Domain\AI\Entities\MCPPackages\MCPToolRequiresOwnerConfirmation;
use DDD\Domain\AI\Entities\MCPPackages\MCPToolRunsAsBackgroundJob;

/**
 * Declarations of #[MCPToolRunsAsBackgroundJob] that break its rules, one per method, for the contract test of the
 * declaration check ({@see MCPToolRunsAsBackgroundJob::findDeclarationViolations()}). Not a package: never bound.
 */
class BackgroundJobDeclarationBreachesFixture
{
    #[MCPTool, MCPToolEffect(MCPToolEffect::READ), MCPToolRunsAsBackgroundJob('reads only')]
    public function readsOnly(): void
    {
    }

    #[MCPTool, MCPToolEffect(MCPToolEffect::WORKSPACE), MCPToolRunsAsBackgroundJob('the sandbox')]
    public function changesTheWorkspace(): void
    {
    }

    #[MCPTool, MCPToolRunsAsBackgroundJob('no effect named')]
    public function namesNoEffect(): void
    {
    }

    #[MCPTool, MCPToolEffect(MCPToolEffect::WRITE), MCPToolRequiresOwnerConfirmation, MCPToolRunsAsBackgroundJob('asks the owner')]
    public function asksTheOwner(): void
    {
    }

    #[MCPTool, MCPToolEffect(MCPToolEffect::READ), MCPToolImageBudget(4, 'pages'), MCPToolRunsAsBackgroundJob('returns images')]
    public function returnsImages(): void
    {
    }

    #[MCPTool, MCPToolEffect(MCPToolEffect::READ), MCPToolRunsAsBackgroundJob('a meta tool')]
    public function load_skills(): void
    {
    }
}
