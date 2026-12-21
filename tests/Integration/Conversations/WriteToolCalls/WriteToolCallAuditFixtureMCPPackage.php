<?php

declare(strict_types=1);

namespace DDD\Tests\Agents\Integration\Conversations\WriteToolCalls;

use DDD\Domain\AI\Entities\MCPPackages\MCPPackage;
use DDD\Domain\AI\Entities\MCPPackages\MCPTool;
use DDD\Domain\AI\Entities\MCPPackages\MCPToolEffect;

/** The tools of the audit test: one read, one write, one delete and one without a declared effect. */
class WriteToolCallAuditFixtureMCPPackage extends MCPPackage
{
    public static ?string $name = 'test.write-tool-call-audit';

    #[MCPTool]
    #[MCPToolEffect(MCPToolEffect::READ)]
    public function readOrder(): void
    {
    }

    #[MCPTool]
    #[MCPToolEffect(MCPToolEffect::WRITE)]
    public function updateOrder(): void
    {
    }

    #[MCPTool]
    #[MCPToolEffect(MCPToolEffect::DELETE)]
    public function deleteOrder(): void
    {
    }

    #[MCPTool]
    public function touchOrder(): void
    {
    }
}
