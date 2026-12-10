<?php

declare(strict_types=1);

namespace DDD\Presentation\Mcp\Client\Agents;

use DDD\Domain\AI\Entities\Conversations\Agent\AgentToolCallProvenance;
use DDD\Domain\AI\Entities\MCPPackages\MCPPackage;
use DDD\Domain\AI\Entities\MCPPackages\MCPTool;
use DDD\Domain\AI\Entities\MCPPackages\MCPToolEffect;
use DDD\Domain\AI\Entities\MCPPackages\MCPToolParallelSafe;
use DDD\Domain\AI\Entities\MCPPackages\MCPToolReturnsTrustedContent;
use DDD\Domain\AI\Entities\MCPPackages\MCPToolSummary;
use DDD\Domain\AI\Services\Storage\AgentStorageFactsService;
use DDD\Infrastructure\Services\DDDService;
use DDD\Presentation\Mcp\Dtos\MCPToolResponse;

/**
 * The agent's knowledge of its own storage (`describeStorage`): where each of its tools keeps files (sandbox zones, the
 * own drive and its system folders, the web download folder, connected drives, the trash, versions), how long each
 * lives, what is malware-scanned and who cleans up, read from the LIVE configuration of every package through
 * {@see AgentStorageFactsService} (providers: {@see \DDD\Domain\AI\Services\Storage\AgentStorageFactsProvider}). The
 * agent tells the owner from it and plans bulk work by it, never from numbers it remembers. Available while at least
 * one package states its storage; a read without rights of its own (it names folders and lifetimes, no content).
 *
 * Its result is the platform's own text (the package's rules, the places the installed packages and the host state
 * from their configuration, with placeholders such as `<name>` instead of any drive's or file's name): it declares
 * {@see MCPToolReturnsTrustedContent}, so the tool-result screen never reads its imperative rules ("keep …", "never …")
 * as an injection. A provider must keep it so: no file, folder or drive name, no text of a third party in a place.
 */
class AgentStorageMCPPackage extends MCPPackage
{
    public static ?string $name = 'agent.storage';

    public static ?string $description = 'Tell where your tools keep files, how long they live, what is scanned and who cleans up.';

    public static function isAvailable(): bool
    {
        /** @var AgentStorageFactsService $agentStorageFactsService */
        $agentStorageFactsService = DDDService::instance()->getService(AgentStorageFactsService::class);
        return $agentStorageFactsService->hasProviders();
    }

    /**
     * Lists every place your tools keep files: the sandbox workspace's zones, the own drive (normal folders, hidden
     * system folders, trash, older versions), the web download folder, connected drives; per place what it holds, how
     * long a file lives there, whether it is malware-scanned, whether people see it, who cleans it up. Then the rules for
     * work over many files. Call it when someone asks where you keep something or how long it stays, and before a task
     * that fetches or makes many files (a list of 40 companies with logos). Answer with exactly these places and
     * numbers, never with remembered ones.
     *
     * @example {}
     */
    #[MCPTool]
    #[MCPToolEffect(MCPToolEffect::READ)]
    #[MCPToolParallelSafe('reads configuration only')]
    #[MCPToolReturnsTrustedContent('the platform\'s and the host\'s own storage facts and rules; no file names, no third-party text')]
    #[MCPToolSummary('Tell where your tools keep files, how long each lives, what is scanned and who cleans up (live configuration).')]
    public function describeStorage(AgentToolCallProvenance $callProvenance): MCPToolResponse
    {
        /** @var AgentStorageFactsService $agentStorageFactsService */
        $agentStorageFactsService = DDDService::instance()->getService(AgentStorageFactsService::class);
        $mcpToolResponse = new MCPToolResponse([]);
        $mcpToolResponse->addTextContent($agentStorageFactsService->buildStorageDescription($callProvenance));
        return $mcpToolResponse;
    }
}
