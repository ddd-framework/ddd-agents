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

    public function owesWork(): bool
    {
        return false;
    }

    /** The analysis shows the line as the end of waiting steps, not as an owner statement. */
    public function getAnalysisTranscriptLabel(): ?string
    {
        return 'WAITING STEPS ENDED';
    }
}
