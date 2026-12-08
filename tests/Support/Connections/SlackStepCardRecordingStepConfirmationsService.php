<?php

declare(strict_types=1);

namespace DDD\Tests\Agents\Support\Connections;

use DDD\Domain\AI\Entities\Conversations\StepConfirmations\AgentStepConfirmation;
use DDD\Domain\AI\Services\Conversations\Agent\AgentStepConfirmationsService;
use DDD\Infrastructure\Exceptions\ForbiddenException;

/**
 * The owner's port of the stored steps without a database: records each run and discard and moves the step as the
 * real port would (EXECUTED / DISCARDED), refusing a step that is not open or not the caller's.
 */
class SlackStepCardRecordingStepConfirmationsService extends AgentStepConfirmationsService
{
    /** @var array<int, array<string, mixed>> */
    public array $answers = [];

    /** @var array<int, AgentStepConfirmation> the steps by id */
    public array $stepsById = [];

    public function execute(int $aiConversationId, int $stepConfirmationId, string $contentHash, int $clickingAccountId, bool $resumesConversation = true, ?string $bundleHash = null): AgentStepConfirmation
    {
        $agentStepConfirmation = $this->requireOpenStepOfCaller($stepConfirmationId, $clickingAccountId);
        $this->answers[] = ['action' => 'execute', 'aiConversationId' => $aiConversationId, 'stepConfirmationId' => $stepConfirmationId, 'contentHash' => $contentHash, 'accountId' => $clickingAccountId, 'resumes' => $resumesConversation, 'bundleHash' => $bundleHash];
        $agentStepConfirmation->status = AgentStepConfirmation::STATUS_EXECUTED;
        return $agentStepConfirmation;
    }

    public function discard(int $aiConversationId, int $stepConfirmationId, int $clickingAccountId, bool $resumesConversation = true): AgentStepConfirmation
    {
        $agentStepConfirmation = $this->requireOpenStepOfCaller($stepConfirmationId, $clickingAccountId);
        $this->answers[] = ['action' => 'discard', 'aiConversationId' => $aiConversationId, 'stepConfirmationId' => $stepConfirmationId, 'accountId' => $clickingAccountId, 'resumes' => $resumesConversation];
        $agentStepConfirmation->status = AgentStepConfirmation::STATUS_DISCARDED;
        return $agentStepConfirmation;
    }

    protected function requireOpenStepOfCaller(int $stepConfirmationId, int $clickingAccountId): AgentStepConfirmation
    {
        $agentStepConfirmation = $this->stepsById[$stepConfirmationId] ?? null;
        if (!$agentStepConfirmation instanceof AgentStepConfirmation || (int)$agentStepConfirmation->accountId !== $clickingAccountId) {
            throw new ForbiddenException('Only the owner of the conversation runs its steps.');
        }
        if (!$agentStepConfirmation->isOpen()) {
            throw new ForbiddenException('This step is no longer open (' . $agentStepConfirmation->status . ').');
        }
        return $agentStepConfirmation;
    }
}
