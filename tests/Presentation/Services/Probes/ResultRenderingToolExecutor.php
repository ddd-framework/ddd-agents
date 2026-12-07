<?php

declare(strict_types=1);

namespace DDD\Tests\Agents\Presentation\Services\Probes;

use DDD\Domain\AI\Entities\MCPPackages\ToolResult;
use DDD\Presentation\Mcp\Dtos\MCPToolResponse;
use DDD\Presentation\Mcp\Services\MCPToolExecutorService;

/** The executor with the rendering of a tool's result for the model, and the result built of it, callable directly. */
class ResultRenderingToolExecutor extends MCPToolExecutorService
{
    public function callRenderToolResultForModel(mixed $result, string $toolName, bool $explicitStructured): MCPToolResponse
    {
        return $this->renderToolResultForModel($result, $toolName, $explicitStructured);
    }

    /** @param array<int, class-string> $packageClasses */
    public function callBuildToolResultOfResponse(string $toolName, MCPToolResponse $response, array $packageClasses): ToolResult
    {
        return $this->buildToolResultOfResponse($toolName, $response, [], $packageClasses, null);
    }
}
