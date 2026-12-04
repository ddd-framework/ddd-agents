<?php

declare(strict_types=1);

namespace DDD\Tests\Agents\Presentation\Services\Probes;

use DDD\Domain\AI\Entities\MCPPackages\MCPServerProvidedInput;
use DDD\Presentation\Mcp\Dtos\MCPToolResponse;
use DDD\Presentation\Mcp\Services\MCPToolExecutorService;

/** The executor of a split call (gates, then body) with the admin answer set and every admin audit row observable. */
class SplitCallAuditRecordingToolExecutor extends MCPToolExecutorService
{
    public bool $callerIsAdminWithAccessToAllResources = true;

    /** @var array<int, array{toolName: string, text: string|null, exceptionClass: string|null}> */
    public array $auditRows = [];

    protected function isCallerAdminWithAccessToAllResources(): bool
    {
        return $this->callerIsAdminWithAccessToAllResources;
    }

    protected function recordAdminAudienceToolCallWithCallContext(
        string $toolName,
        array $arguments,
        array $candidatePackageClasses,
        int $durationMs,
        ?MCPToolResponse $mcpToolResponse,
        ?string $exceptionClass,
        ?MCPServerProvidedInput $serverProvidedInput
    ): void {
        $this->auditRows[] = ['toolName' => $toolName, 'text' => $mcpToolResponse?->content[0]['text'] ?? null, 'exceptionClass' => $exceptionClass];
    }
}
