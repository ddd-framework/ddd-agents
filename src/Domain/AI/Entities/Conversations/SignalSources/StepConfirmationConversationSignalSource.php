<?php

declare(strict_types=1);

namespace DDD\Domain\AI\Entities\Conversations\SignalSources;

/**
 * The signal sources of the steps that wait for the owner's click
 * ({@see \DDD\Domain\AI\Services\Conversations\Agent\AgentStepConfirmationsService}) beyond the click itself (the
 * click's outcome is the core's `STEP_CONFIRMATION`). Found through the folder convention of
 * {@see ConversationSignalSources}.
 */
enum StepConfirmationConversationSignalSource: string implements ConversationSignalSource
{
    use ConversationSignalSourceDefaultAnswers;

    /**
     * Stored steps that ended without running while nobody clicked them (expired): written at the start of the next
     * turn of their conversation, so the model no longer reads only the step's old result ("do not call this tool
     * again") and calls the tool again when the owner still wants the step. NON-turn-owing: it never starts or wakes a
     * turn of its own and every owed-work walk sees through it.
     */
    case STEP_CONFIRMATIONS_ENDED = 'STEP_CONFIRMATIONS_ENDED';

    /**
     * The owner's typed message was NOT taken as confirming the waiting step(s)
     * (`AI.ownerConsent.stepConfirmation.typedAgreementAlsoConfirms`): written at the start of the turn of that message,
     * so the model knows nothing ran and the step still waits for its click. NON-turn-owing like the case above.
     */
    case STEP_NOT_CONFIRMED_BY_MESSAGE = 'STEP_NOT_CONFIRMED_BY_MESSAGE';

    public function owesWork(): bool
    {
        return false;
    }

    /** The analysis shows the line as a fact about waiting steps, not as an owner statement. */
    public function getAnalysisTranscriptLabel(): ?string
    {
        return match ($this) {
            self::STEP_CONFIRMATIONS_ENDED => 'WAITING STEPS ENDED',
            self::STEP_NOT_CONFIRMED_BY_MESSAGE => 'WAITING STEP NOT CONFIRMED BY MESSAGE',
        };
    }
}
