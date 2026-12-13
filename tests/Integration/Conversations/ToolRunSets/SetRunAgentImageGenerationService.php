<?php

declare(strict_types=1);

namespace DDD\Tests\Agents\Integration\Conversations\ToolRunSets;

use DDD\Domain\AI\Entities\Conversations\Agent\AgentToolCallProvenance;
use DDD\Domain\AI\Entities\Files\AgentFileSinkContext;
use DDD\Domain\AI\Entities\ImageGeneration\AIImageGenerationRequest;
use DDD\Domain\AI\Entities\ImageGeneration\AIImageGenerationResult;
use DDD\Domain\AI\Services\Files\AgentImageGenerationService;
use DDD\Domain\AI\Services\ImageGeneration\AIImageGenerationService;

/**
 * The agent's image service on the fake provider: no drive (a fixed sink context); `runToolRunTurnCall()` is what an
 * item's turn does with its call (the call started ahead, else a provider call)
 */
class SetRunAgentImageGenerationService extends AgentImageGenerationService
{
    public FakeProviderImageGenerationService $fakeProviderImageGenerationService;

    public function __construct()
    {
        $this->fakeProviderImageGenerationService = new FakeProviderImageGenerationService();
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

    /** The provider result a tool run's turn gets for its `generateImages` arguments */
    public function runToolRunTurnCall(int $conversationId, array $toolArguments): AIImageGenerationResult
    {
        $aiImageGenerationRequest = $this->buildRequestOfGenerateImagesArguments($toolArguments);
        $callProvenance = new AgentToolCallProvenance(null, null, $conversationId);
        $aiImageGenerationRequest->safetyIdentifier ??= $this->buildSafetyIdentifier($this->buildSinkContext($callProvenance));
        return $this->runProviderCallOfRequest($aiImageGenerationRequest, $callProvenance);
    }
}
