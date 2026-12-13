<?php

declare(strict_types=1);

namespace DDD\Tests\Agents\Domain\AI\Services\Conversations\Agent;

use DDD\Domain\AI\Entities\Conversations\Agent\AgentToolCallProvenance;
use DDD\Domain\AI\Entities\MCPPackages\MCPServerProvidedInput;
use DDD\Domain\AI\Entities\MCPPackages\ToolResult;
use DDD\Presentation\Mcp\Services\MCPToolExecutorService;
use RuntimeException;

/** @internal a tool that reports a metric, then times out */
class MetricsThenThrowingToolExecutor extends MCPToolExecutorService
{
    public function __construct()
    {
    }

    public function execute(string $toolName, ?array $arguments, array $packageClasses, ?array $logContext = null, ?MCPServerProvidedInput $serverProvidedInput = null): ToolResult
    {
        if ($serverProvidedInput instanceof AgentToolCallProvenance) {
            $serverProvidedInput->reportMetric('demo.claimMs', 640);
        }
        throw new RuntimeException('timeout while the tool ran');
    }
}
