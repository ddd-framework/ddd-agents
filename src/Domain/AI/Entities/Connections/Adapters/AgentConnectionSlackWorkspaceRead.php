<?php

declare(strict_types=1);

namespace DDD\Domain\AI\Entities\Connections\Adapters;

use DDD\Domain\Base\Entities\ValueObject;
use DDD\Infrastructure\Base\DateTime\DateTime;
use DDD\Infrastructure\Validation\Constraints\Choice;

/**
 * How a read of the bot's Slack workspace went for the admin screens: read (fresh or from the cache), or why the screen
 * shows only what the connection itself stores (the released channels, the linked accounts).
 */
class AgentConnectionSlackWorkspaceRead extends ValueObject
{
    /** @var string Read from Slack or from the cache of a recent read */
    public const string STATUS_READ = 'READ';
    /** @var string The app lacks a scope (`missingScopes`): install it again with them; not counted against the connection */
    public const string STATUS_MISSING_SCOPE = 'MISSING_SCOPE';
    /** @var string Slack asked to wait (`retryAfterSeconds`); a recent result is shown when there is one (`isStale`) */
    public const string STATUS_RATE_LIMITED = 'RATE_LIMITED';
    /** @var string Slack failed or the connection cannot call it (not connected, paused, no token): `note` says what */
    public const string STATUS_UNAVAILABLE = 'UNAVAILABLE';

    public const array STATUSES = [self::STATUS_READ, self::STATUS_MISSING_SCOPE, self::STATUS_RATE_LIMITED, self::STATUS_UNAVAILABLE];

    #[Choice(choices: self::STATUSES)]
    public string $status = self::STATUS_READ;

    /** @var string[] The scopes the app needs and lacks (`channels:read`, `groups:read`, `users:read`, …) */
    public array $missingScopes = [];

    /** @var int|null With RATE_LIMITED: the seconds until the next read asks Slack again */
    public ?int $retryAfterSeconds = null;

    /** @var bool The rows come from an earlier read than now (the cache of a recent read while Slack asks to wait) */
    public bool $isStale = false;

    /** @var DateTime|null When the shown rows were read from Slack; null = never */
    public ?DateTime $readAt = null;

    /** @var string|null What went wrong, for the admin (English, short); null when read */
    public ?string $note = null;

    public function isRead(): bool
    {
        return $this->status === static::STATUS_READ;
    }
}
