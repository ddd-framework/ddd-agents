<?php

declare(strict_types=1);

namespace DDD\Domain\AI\Entities\Connections\Adapters;

use DDD\Domain\Base\Entities\ValueObject;
use DDD\Infrastructure\Base\DateTime\DateTime;

/**
 * One person of the bot's Slack workspace for the admin screens (Slack `users.list`, without bots and deleted users),
 * with the account link of the connection when there is one. Name and e-mail come from Slack and are foreign text.
 */
class AgentConnectionSlackUser extends ValueObject
{
    /** @var string The Slack user id (`U…`): the `externalUserId` of an account link */
    public string $userId = '';

    /** @var string The name a person reads (display name, else real name, else the handle) */
    public string $name = '';

    /** @var string|null The e-mail of the profile; null without the scope `users:read.email` or when hidden */
    public ?string $email = null;

    /** @var bool A guest of the workspace (restricted or single-channel) */
    public bool $isGuest = false;

    /** @var int|null The connection's account link (`AgentConnectionAccountLink`); null = not linked */
    public ?int $accountLinkId = null;

    /** @var int|null The linked account; null = not linked */
    public ?int $accountId = null;

    /** @var string|null How the link was made (`EMAIL_MATCH`, `ADMIN`); null = not linked */
    public ?string $verificationMethod = null;

    /** @var DateTime|null The last time the linked account wrote to the bot (a thread it opened); null = never or not known */
    public ?DateTime $lastWithBotAt = null;

    public function uniqueKey(): string
    {
        return static::uniqueKeyStatic($this->userId);
    }
}
