<?php

declare(strict_types=1);

namespace DDD\Tests\Agents\Domain\AI\Services\Files\ToolRunSets;

use DDD\Domain\AI\Entities\Files\AgentFileSinkContext;
use DDD\Tests\Agents\Integration\Conversations\ToolRunSets\SetRunAgentImageGenerationService;

/** The set run's image service on the fake provider, with the safety identifier of a conversation for fingerprints */
class FingerprintingSetRunImageGenerationService extends SetRunAgentImageGenerationService
{
    /** The safety identifier a call of the conversation carries */
    public function buildSafetyIdentifierOfConversation(int $conversationId): ?string
    {
        $agentFileSinkContext = new AgentFileSinkContext();
        $agentFileSinkContext->conversationId = $conversationId;
        return $this->buildSafetyIdentifier($agentFileSinkContext);
    }
}
