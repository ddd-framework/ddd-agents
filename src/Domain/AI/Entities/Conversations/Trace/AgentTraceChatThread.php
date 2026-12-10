<?php

declare(strict_types=1);

namespace DDD\Domain\AI\Entities\Conversations\Trace;

use DDD\Domain\AI\Entities\Connections\Chat\AgentConnectionChatConversationSummaries;
use DDD\Domain\Base\Entities\ValueObject;
use DDD\Infrastructure\Base\DateTime\DateTime;

/**
 * Where a conversation runs when the agent works in a chat channel, for the head of its analysis: the connection and
 * its conversation there (the chat connection's view of it), the channel, whether it still runs and until when the
 * agent watches it, what it read (rounds + read along = read), the link into the channel for a member of it, and the
 * other people's conversations in the same thread.
 */
class AgentTraceChatThread extends ValueObject
{
    public int $agentConnectionId = 0;

    /** @var int The conversation in the chat connection's view (its row of the thread) */
    public int $agentConnectionThreadId = 0;

    /** @var string|null The provider of the chat connection (for example `SLACK`) */
    public ?string $provider = null;

    /** @var string|null The channel's label; null for a direct conversation */
    public ?string $place = null;

    /** @var string CHANNEL, THREAD or DIRECT */
    public string $scope = '';

    /** @var string RUNNING, ENDED or LASTING (a conversation of a channel the agent always reads) */
    public string $state = '';

    /** @var DateTime|null Until when the agent reads the place without being mentioned; null when that does not end it */
    public ?DateTime $watchedUntil = null;

    public ?DateTime $endedAt = null;

    /** @var int The rounds people started */
    public int $roundCount = 0;

    /** @var int The messages read along without an answer */
    public int $readAlongCount = 0;

    /** @var string|null The conversation in the channel (the thread, else the channel); null for a reader who is no member of the channel */
    public ?string $link = null;

    /** @var bool The channel has the conversation, the reader is no member: the link is kept back */
    public bool $isLinkHidden = false;

    /** The other people's conversations in the same thread (each person has one of their own) */
    public ?AgentConnectionChatConversationSummaries $peerConversations = null;
}
