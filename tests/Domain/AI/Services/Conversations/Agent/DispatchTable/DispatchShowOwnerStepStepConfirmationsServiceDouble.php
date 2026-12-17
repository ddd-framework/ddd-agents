<?php

declare(strict_types=1);

namespace DDD\Tests\Agents\Domain\AI\Services\Conversations\Agent\DispatchTable;

use DDD\Domain\AI\Entities\Conversations\Agent\AgentToolCallProvenance;
use DDD\Domain\AI\Entities\Conversations\AIConversation;
use DDD\Domain\AI\Entities\Conversations\StepConfirmations\AgentStepShowAgainOutcome;
use DDD\Domain\AI\Services\Conversations\Agent\AgentStepConfirmationsService;

/** The step service of the `show_owner_step` branch: records each request and answers the outcome the test sets. */
class DispatchShowOwnerStepStepConfirmationsServiceDouble extends AgentStepConfirmationsService
{
    /** @var array<int, array{0: int, 1: AgentToolCallProvenance}> The step numbers asked for, with the call's provenance */
    public array $requests = [];

    public string $outcome = AgentStepShowAgainOutcome::OUTCOME_SHOWN;

    public function showWaitingStepOfConversationAgain(AIConversation $conversation, int $stepConfirmationId, AgentToolCallProvenance $callProvenance): AgentStepShowAgainOutcome
    {
        $this->requests[] = [$stepConfirmationId, $callProvenance];
        return AgentStepShowAgainOutcome::forOutcome($this->outcome, $stepConfirmationId);
    }
}
