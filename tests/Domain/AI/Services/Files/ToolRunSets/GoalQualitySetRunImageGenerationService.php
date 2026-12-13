<?php

declare(strict_types=1);

namespace DDD\Tests\Agents\Domain\AI\Services\Files\ToolRunSets;

use DDD\Domain\AI\Entities\Conversations\AIConversation;
use DDD\Domain\AI\Entities\Files\AgentFileSinkContext;
use DDD\Tests\Agents\Integration\Conversations\ToolRunSets\SetRunAgentImageGenerationService;

/** The set run's image service on the fake provider with a fixed picture quality of the conversation's goals */
class GoalQualitySetRunImageGenerationService extends SetRunAgentImageGenerationService
{
    /** @var string|null The quality the goals pick; null = no goals */
    public ?string $pictureQualityOfGoals = null;

    protected function findPictureQualityOfGoals(AIConversation $conversation): ?string
    {
        return $this->pictureQualityOfGoals;
    }

    /** The safety identifier a call of the conversation carries */
    public function buildSafetyIdentifierOfConversation(int $conversationId): ?string
    {
        $agentFileSinkContext = new AgentFileSinkContext();
        $agentFileSinkContext->conversationId = $conversationId;
        return $this->buildSafetyIdentifier($agentFileSinkContext);
    }
}
