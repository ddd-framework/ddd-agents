<?php

declare(strict_types=1);

namespace DDD\Domain\AI\Entities\MCPPackages;

use Attribute;

/**
 * Declares that every call of an #[MCPTool] writes only rows of its OWN — new rows each call creates (a new drive file,
 * its usage row), never a row another call of the SAME tool may write. With it, two or more calls of the tool in one
 * model response run side by side (the fork-join, {@see \DDD\Domain\AI\Services\Conversations\AgentToolCallForkJoinService::selectForkableToolCalls()});
 * without it the loop never forks two calls of one WRITE tool (two partial writes of one facet would revert each
 * other). A READ needs no declaration. The tool must be admitted at all ({@see MCPToolParallelSafe}).
 *
 *   #[MCPTool, MCPToolParallelSafe('new drive files, own usage row'), MCPToolCallsWriteOwnRows('each call writes new files')]
 *   public function generateImages(...): ... {}
 */
#[Attribute(Attribute::TARGET_CLASS | Attribute::TARGET_METHOD)]
readonly class MCPToolCallsWriteOwnRows
{
    public function __construct(public string $reason = '')
    {
    }
}
