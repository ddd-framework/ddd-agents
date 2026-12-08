<?php

declare(strict_types=1);

namespace DDD\Domain\AI\Entities\Conversations\SignalSources;

/**
 * The signal of a model switch the owner asked for together with more work ("stell dich auf Opus und baue eine
 * Präsentation"): the switch applies from the next run, so the rest of the request continues in a run of its own on the
 * new model ({@see \DDD\Domain\AI\Services\Conversations\Agent\AgentConversationModelSwitchContinuationsService}).
 * Found through the folder convention of {@see ConversationSignalSources}.
 */
enum ModelSwitchConversationSignalSource: string implements ConversationSignalSource
{
    use ConversationSignalSourceDefaultAnswers;

    /** Continue the rest of the owner's request on the model the owner switched to. Turn-owing. */
    case MODEL_SWITCH_CONTINUE = 'MODEL_SWITCH_CONTINUE';

    public function startsATurn(): bool
    {
        return true;
    }

    public function getAnalysisTranscriptLabel(): ?string
    {
        return 'MODEL SWITCH: CONTINUE';
    }
}
