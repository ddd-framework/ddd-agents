<?php

declare(strict_types=1);

namespace DDD\Domain\AI\Entities\Connections\Adapters;

use DDD\Domain\Base\Entities\ValueObject;
use DDD\Infrastructure\Base\DateTime\DateTime;

/**
 * One channel of the bot's Slack workspace for the admin screens (Slack `conversations.list`), with whether the bot is a
 * member (`users.conversations`) and, once released, the connection's address and its last activity. The name comes from
 * Slack and is foreign text: shown as plain text, escaped where it reaches a consent card.
 */
class AgentConnectionSlackChannel extends ValueObject
{
    /** @var string The channel id (`C…`, `G…`): the `externalAddress` of its release */
    public string $channelId = '';

    /** @var string The channel name without `#` */
    public string $name = '';

    /** @var bool A private channel (the bot sees it only as a member) */
    public bool $isPrivate = false;

    /** @var bool Shared with another organisation (Slack Connect): a release there is usually EXTERNAL */
    public bool $isExternallyShared = false;

    /** @var int|null The members Slack counts; null when not known (a channel known only from its release) */
    public ?int $memberCount = null;

    /** @var bool|null Whether the bot is a member; null when not known (the workspace could not be read) */
    public ?bool $botIsMember = null;

    /** @var bool Archived in the workspace (an event said so): no longer pickable; a released one is shown marked */
    public bool $isArchived = false;

    /** @var DateTime|null When the bot was invited into the channel (`member_joined_channel`), while it is a member; null = not known */
    public ?DateTime $botJoinedAt = null;

    /** @var int|null The connection's address (`AgentConnectionAddress`) when the channel is released; null = not released */
    public ?int $addressId = null;

    /** @var DateTime|null The last message the agent received or posted there; null = none known */
    public ?DateTime $lastActiveAt = null;

    public function uniqueKey(): string
    {
        return static::uniqueKeyStatic($this->channelId);
    }
}
