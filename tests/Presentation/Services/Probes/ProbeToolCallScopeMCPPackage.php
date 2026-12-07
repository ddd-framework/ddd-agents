<?php

declare(strict_types=1);

namespace DDD\Tests\Agents\Presentation\Services\Probes;

use DDD\Domain\AI\Entities\Conversations\Agent\AgentToolCallProvenance;
use DDD\Domain\AI\Entities\MCPPackages\MCPPackage;
use DDD\Domain\AI\Entities\MCPPackages\MCPTool;
use DDD\Domain\AI\Entities\MCPPackages\MCPToolEffect;
use DDD\Domain\AI\Services\Conversations\Agent\AgentToolCallScopeService;

/** A tool that records which call the scope service names while its body runs */
class ProbeToolCallScopeMCPPackage extends MCPPackage
{
    /** @var AgentToolCallScopeService|null the scope the test's executor uses */
    public static ?AgentToolCallScopeService $agentToolCallScopeService = null;

    /** @var bool|null whether the running call was the tool's own provenance; null = not run */
    public static ?bool $sawItsOwnCall = null;

    /** Reads the running call. */
    #[MCPTool]
    #[MCPToolEffect(MCPToolEffect::READ)]
    public function probeReadRunningToolCall(AgentToolCallProvenance $callProvenance): string
    {
        static::$sawItsOwnCall = static::$agentToolCallScopeService?->findRunningToolCallProvenance() === $callProvenance;
        return 'done';
    }
}
