<?php

declare(strict_types=1);

namespace DDD\Domain\AI\Entities\Conversations\SignalSources;

/**
 * The signal sources of a chat connection (Slack): what the agent reads in a channel without a turn. Found through the
 * folder convention of {@see ConversationSignalSources}.
 */
enum ChatConnectionConversationSignalSource: string implements ConversationSignalSource
{
    use ConversationSignalSourceDefaultAnswers;

    /**
     * A message of the external conversation the agent read silently: not meant for it, or written by somebody whose
     * turn does not run here (another person of the thread, an unlinked author), or the agent's own answer in another
     * person's conversation of the same thread. The text names the author and the channel; the agent knows it later
     * when it is addressed. NON-turn-owing: it never starts a turn and every owed-work walk sees through it.
     */
    case CHAT_MESSAGE_READ = 'CHAT_MESSAGE_READ';

    /**
     * The messages of a channel before a new top-level conversation started that people of the application wrote (a
     * linked chat account, {@see \DDD\Domain\AI\Services\Connections\AgentConnectionInboundService::isTrustedChannelContextAuthor()}):
     * plain text, not screened, NO untrusted read. The other messages of that context arrive as `CHAT_MESSAGE_READ`.
     * NON-turn-owing like it.
     */
    case CHAT_CONTEXT_READ_TRUSTED = 'CHAT_CONTEXT_READ_TRUSTED';

    public function owesWork(): bool
    {
        return false;
    }

    /** The analysis shows the line as what was read in the channel. */
    public function getAnalysisTranscriptLabel(): ?string
    {
        return $this === self::CHAT_CONTEXT_READ_TRUSTED ? 'CHAT CONTEXT READ (TRUSTED)' : 'CHAT MESSAGE READ';
    }
}
