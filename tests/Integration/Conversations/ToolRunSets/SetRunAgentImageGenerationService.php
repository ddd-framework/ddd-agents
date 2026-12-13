<?php

declare(strict_types=1);

namespace DDD\Tests\Agents\Integration\Conversations\ToolRunSets;

use DDD\Domain\AI\Entities\Conversations\Agent\AgentToolCallProvenance;
use DDD\Domain\AI\Entities\Files\AgentFileSinkContext;
use DDD\Domain\AI\Entities\ImageGeneration\AIImageGenerationRequest;
use DDD\Domain\AI\Entities\Files\Images\AgentGeneratedImageFiles;
use DDD\Domain\AI\Services\Files\AgentFileSinksService;
use DDD\Domain\AI\Services\Files\AgentImageGenerationService;
use DDD\Domain\AI\Services\ImageGeneration\AIImageGenerationService;

/**
 * The agent's image service on the fake provider: no drive (a fixed sink context); `runToolRunTurnCall()` is what an
 * item's turn does with its call (the call started ahead, else a provider call)
 */
class SetRunAgentImageGenerationService extends AgentImageGenerationService
{
    public FakeProviderImageGenerationService $fakeProviderImageGenerationService;

    public CountingAgentFileSinksService $countingAgentFileSinksService;

    public function __construct()
    {
        $this->fakeProviderImageGenerationService = new FakeProviderImageGenerationService();
        $this->countingAgentFileSinksService = new CountingAgentFileSinksService();
    }

    protected function getAgentFileSinksService(): AgentFileSinksService
    {
        return $this->countingAgentFileSinksService;
    }

    public function findFolderReference(string $folderName, AgentToolCallProvenance $callProvenance): ?string
    {
        return null;
    }

    protected function getAIImageGenerationService(): AIImageGenerationService
    {
        return $this->fakeProviderImageGenerationService;
    }

    public function buildSinkContext(AgentToolCallProvenance $callProvenance): AgentFileSinkContext
    {
        $agentFileSinkContext = new AgentFileSinkContext();
        $agentFileSinkContext->conversationId = $callProvenance->conversationId;
        return $agentFileSinkContext;
    }

    /** What a tool run's turn does with its `generateImages` arguments (as the tool passes them): the call (started ahead) and its files through the sink */
    public function runToolRunTurnCall(int $conversationId, array $toolArguments): AgentGeneratedImageFiles
    {
        $aiImageGenerationRequest = $this->buildRequestOfGenerateImagesArguments($toolArguments);
        $fileNameHint = isset($toolArguments['fileName']) && is_string($toolArguments['fileName']) ? $toolArguments['fileName'] : null;
        $folder = isset($toolArguments['folder']) && is_string($toolArguments['folder']) ? $toolArguments['folder'] : null;
        return $this->runImageCallIntoFolder($aiImageGenerationRequest, [], null, $fileNameHint, $folder, new AgentToolCallProvenance(null, null, $conversationId));
    }
}
