<?php

declare(strict_types=1);

namespace DDD\Tests\Agents\Support\Connections;

use DDD\Domain\AI\Entities\Conversations\StepConfirmations\AgentStepConfirmation;
use DDD\Domain\AI\Services\Conversations\Agent\AgentStepConfirmationsService;

/**
 * The step confirmations without their database: no open step to reuse, nothing superseded, the stored step kept in
 * memory with a fixed id (the gate's held step as the owner's screen reads it).
 */
class InMemoryAgentStepConfirmationsService extends AgentStepConfirmationsService
{
    public const int STORED_STEP_ID = 41;

    public ?AgentStepConfirmation $storedStep = null;

    protected function findOpenOfConversation(int $aiConversationId, string $contentHash): ?AgentStepConfirmation
    {
        return null;
    }

    protected function supersedeOpenOfTarget(int $aiConversationId, string $toolName, string $targetKey): void
    {
    }

    protected function persist(AgentStepConfirmation $agentStepConfirmation): void
    {
        $agentStepConfirmation->id = static::STORED_STEP_ID;
        $this->storedStep = $agentStepConfirmation;
    }
}
