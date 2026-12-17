<?php

declare(strict_types=1);

namespace DDD\Domain\AI\Entities\Conversations\StepConfirmations;

use DDD\Domain\Base\Entities\ValueObject;

/**
 * What the agent's request to show a waiting step again by its number came to
 * ({@see \DDD\Domain\AI\Services\Conversations\Agent\AgentStepConfirmationsService::showWaitingStepOfConversationAgain()},
 * the meta tool `show_owner_step`): the widget of the SAME stored step was written into the reply, or why not. Nothing
 * is stored, superseded or run in any case. Never persisted.
 *
 * @phpstan-consistent-constructor
 */
class AgentStepShowAgainOutcome extends ValueObject
{
    /** The widget of the step (for a member of a list: the card of its list) is in this reply now */
    public const string OUTCOME_SHOWN = 'SHOWN';

    /** No step of that number belongs to this conversation (or the conversation has none: a sub-agent, a transient run) */
    public const string OUTCOME_NO_SUCH_STEP = 'NO_SUCH_STEP';

    /** The step no longer waits: it ran, failed, was discarded, replaced or expired ({@see $stepStatus}) */
    public const string OUTCOME_NO_LONGER_WAITS = 'NO_LONGER_WAITS';

    /** The step's widget already stands in this owner turn (stored or shown again in it): it is not written twice */
    public const string OUTCOME_ALREADY_SHOWN_IN_THIS_TURN = 'ALREADY_SHOWN_IN_THIS_TURN';

    /** The step waits, but no widget reached the chat (the phone line, an evaluation call, no chat to write into) */
    public const string OUTCOME_NOT_SHOWN_HERE = 'NOT_SHOWN_HERE';

    /** One of the OUTCOME_* constants */
    public string $outcome = self::OUTCOME_NO_SUCH_STEP;

    /** The number the call named */
    public int $stepConfirmationId = 0;

    /** The tool of the step; null when no step was found */
    public ?string $toolName = null;

    /** The target line of the step; null when no step was found */
    public ?string $targetLine = null;

    /** The state the step is in as the owner would read it (an OPEN step past its expiry reads EXPIRED); null without a step */
    public ?string $stepStatus = null;

    /** The step whose card shows it: the head of its list for a member, its own number otherwise */
    public ?int $cardStepConfirmationId = null;

    /** How many steps the card lists (1 without a list) */
    public int $cardStepCount = 1;

    public static function forOutcome(string $outcome, int $stepConfirmationId, ?AgentStepConfirmation $agentStepConfirmation = null): static
    {
        $agentStepShowAgainOutcome = new static();
        $agentStepShowAgainOutcome->outcome = $outcome;
        $agentStepShowAgainOutcome->stepConfirmationId = $stepConfirmationId;
        if ($agentStepConfirmation !== null) {
            $agentStepShowAgainOutcome->toolName = $agentStepConfirmation->toolName ?? null;
            $agentStepShowAgainOutcome->targetLine = $agentStepConfirmation->targetLine ?? null;
            $agentStepShowAgainOutcome->stepStatus = $agentStepConfirmation->status === AgentStepConfirmation::STATUS_OPEN && $agentStepConfirmation->isExpired()
                ? AgentStepConfirmation::STATUS_EXPIRED
                : $agentStepConfirmation->status;
            $agentStepShowAgainOutcome->cardStepConfirmationId = $agentStepConfirmation->getBundleHeadStepConfirmationId();
        }
        return $agentStepShowAgainOutcome;
    }
}
