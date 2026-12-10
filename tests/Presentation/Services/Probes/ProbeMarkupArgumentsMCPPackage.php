<?php

declare(strict_types=1);

namespace DDD\Tests\Agents\Presentation\Services\Probes;

use DDD\Domain\AI\Entities\MCPPackages\MCPPackage;
use DDD\Domain\AI\Entities\MCPPackages\MCPTool;
use DDD\Domain\AI\Entities\MCPPackages\MCPToolEffect;
use DDD\Presentation\Mcp\Dtos\MCPToolResponse;

/** Probe tools whose arguments carry markup: a file write and a shell command, each answering what it received. */
class ProbeMarkupArgumentsMCPPackage extends MCPPackage
{
    public static ?string $name = 'probe.markupArguments';

    public static ?string $description = 'Probe tools whose arguments carry markup.';

    /**
     * Writes a whole file (probe).
     *
     * @example {"path": "logo.svg", "content": "<svg/>"}
     */
    #[MCPTool]
    #[MCPToolEffect(MCPToolEffect::WORKSPACE)]
    public function writeProbeWorkspaceFile(ProbeWorkspaceFileWriteRequestDto $requestDto): MCPToolResponse
    {
        $mcpToolResponse = new MCPToolResponse([]);
        $mcpToolResponse->addTextContent((string)$requestDto->content);
        return $mcpToolResponse;
    }

    /**
     * Writes a whole file through a DTO with its own hydration step (probe).
     *
     * @example {"content": "<svg/>"}
     */
    #[MCPTool]
    #[MCPToolEffect(MCPToolEffect::WORKSPACE)]
    public function writeProbeFileThroughOwnHydration(ProbeHydrationOverridingRequestDto $requestDto): MCPToolResponse
    {
        $mcpToolResponse = new MCPToolResponse([]);
        $mcpToolResponse->addTextContent((string)$requestDto->content);
        return $mcpToolResponse;
    }

    /**
     * Runs a command line (probe).
     *
     * @example {"command": "ls", "workingFolder": "."}
     */
    #[MCPTool]
    #[MCPToolEffect(MCPToolEffect::WORKSPACE)]
    public function runProbeShellCommand(ProbeShellCommandRequestDto $requestDto): MCPToolResponse
    {
        $mcpToolResponse = new MCPToolResponse([]);
        $mcpToolResponse->addTextContent((string)$requestDto->command);
        return $mcpToolResponse;
    }
}
