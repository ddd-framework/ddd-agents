<?php

declare(strict_types=1);

namespace DDD\Domain\AI\Entities\Connections\Chat;

use DDD\Domain\Base\Entities\ValueObject;
use DDD\Infrastructure\Base\DateTime\DateTime;

/** The filters of the admin list of chat conversations; every field optional */
class AgentConnectionChatConversationFilter extends ValueObject
{
    public const string STATE_RUNNING = 'RUNNING';
    public const string STATE_ENDED = 'ENDED';
    /** @var string Runs without a cooldown: a conversation of an ALWAYS channel */
    public const string STATE_LASTING = 'LASTING';

    public ?string $channelId = null;

    /** @var string|null Only the conversations of this thread (its first message's id); several people share a thread, each with a conversation of their own */
    public ?string $externalThreadId = null;

    /** @var string|null CHANNEL, THREAD or DIRECT */
    public ?string $scope = null;

    /** @var string|null RUNNING, ENDED or LASTING */
    public ?string $state = null;

    /** @var int|null The writing person's account */
    public ?int $accountId = null;

    /** @var string|null The model the conversation answered with */
    public ?string $aiModelName = null;

    public ?DateTime $from = null;

    public ?DateTime $to = null;

    public int $limit = 100;
}
