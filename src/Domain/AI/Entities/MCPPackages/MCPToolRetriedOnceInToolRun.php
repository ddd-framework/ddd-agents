<?php

declare(strict_types=1);

namespace DDD\Domain\AI\Entities\MCPPackages;

use Attribute;

/**
 * Declares that a failed call of an #[MCPTool] that runs as a tool run of a delegate wave is tried ONCE more after a
 * pause ({@see \DDD\Domain\AI\Services\Conversations\Agent\AIConversationDelegationToolRunService::runToolRunChildTurn()}):
 * by then most other runs of the wave ended, so the second try runs at a lower concurrency (a provider's rate limit or
 * a short outage hit the first). Only for a tool whose failed call made and charged nothing, and only while the tool
 * run's time limit still has room for a whole call.
 *
 *   #[MCPTool, MCPToolRetriedOnceInToolRun(pauseSeconds: 20, reason: 'a failed image call charges nothing')]
 */
#[Attribute(Attribute::TARGET_METHOD)]
readonly class MCPToolRetriedOnceInToolRun
{
    public function __construct(public int $pauseSeconds = 20, public string $reason = '')
    {
    }
}
