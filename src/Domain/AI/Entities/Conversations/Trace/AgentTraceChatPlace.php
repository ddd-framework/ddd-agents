<?php

declare(strict_types=1);

namespace DDD\Domain\AI\Entities\Conversations\Trace;

use DDD\Domain\Base\Entities\ValueObject;

/**
 * Where a listed conversation runs in a chat channel: the connection, its conversation there (the chat connection's
 * view of it), the provider, the channel and the kind of place (channel, thread, direct message).
 */
class AgentTraceChatPlace extends ValueObject
{
    public int $agentConnectionId = 0;

    /** @var int The conversation in the chat connection's view */
    public int $agentConnectionThreadId = 0;

    /** @var string|null The provider of the chat connection (for example `SLACK`) */
    public ?string $provider = null;

    /** @var string The channel's id */
    public string $channelId = '';

    /** @var string|null The channel's label; null for a direct conversation */
    public ?string $place = null;

    /** @var string CHANNEL, THREAD or DIRECT */
    public string $scope = '';
}
