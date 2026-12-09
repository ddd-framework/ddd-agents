<?php

declare(strict_types=1);

namespace DDD\Tests\Agents\Support\StepConfirmations;

use DDD\Domain\AI\Entities\Conversations\StepConfirmations\AgentStepConfirmation;
use DDD\Domain\AI\Entities\Conversations\StepConfirmations\AgentStepConfirmations;
use DDD\Domain\AI\Services\Conversations\Agent\AgentStepConfirmationsService;

/** The steps service answering the one scripted step of its conversation; reads nothing. */
class TranscriptStepConfirmationsServiceDouble extends AgentStepConfirmationsService
{
    public ?AgentStepConfirmation $step = null;

    /** @var array<int, array{0: int, 1: int}> conversation id and step id of each read */
    public array $stepCalls = [];

    public function __construct()
    {
    }

    public function findStepOfConversation(int $aiConversationId, int $stepConfirmationId): ?AgentStepConfirmation
    {
        $this->stepCalls[] = [$aiConversationId, $stepConfirmationId];
        if ($this->step === null || (int)$this->step->id !== $stepConfirmationId || (int)($this->step->aiConversationId ?? 0) !== $aiConversationId) {
            return null;
        }
        return $this->step;
    }

    public function findStepsOfBundle(AgentStepConfirmation $agentStepConfirmation): AgentStepConfirmations
    {
        $agentStepConfirmations = AgentStepConfirmations::newInstance();
        $agentStepConfirmations->add($agentStepConfirmation);
        return $agentStepConfirmations;
    }
}
