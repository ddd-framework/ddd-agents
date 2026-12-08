<?php

declare(strict_types=1);

namespace DDD\Tests\Agents\Presentation\Mcp\Agents;

use DDD\Presentation\Mcp\Client\Agents\AgentModelMCPPackage;

/** The switch package as a host that lets every account switch offers it: the same tools, no host hook to replace. */
class AgentModelMCPPackageOfferedToEveryAccount extends AgentModelMCPPackage
{
    public static function isAvailableToAuthenticatedAccount(): bool
    {
        return true;
    }
}
