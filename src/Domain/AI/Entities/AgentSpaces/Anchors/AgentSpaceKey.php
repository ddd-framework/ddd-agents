<?php

declare(strict_types=1);

namespace DDD\Domain\AI\Entities\AgentSpaces\Anchors;

use DDD\Domain\Base\Entities\ValueObject;

/**
 * The key of an anchored space on the wire, the same for every account of an application:
 *
 * - `shared:<audienceKey>` — the shared space of an audience (e.g. `shared:INTERNAL_ADMINS`);
 * - `personal` — the personal space of the CALLING account (an account never names another account's space);
 * - `record:<recordKind>:<recordId>` — RESERVED for the record spaces of a later release (e.g. `record:location:57`);
 *   parsed so clients and filters can carry it, refused by this release.
 *
 * {@see self::fromString()} answers null for anything else; nothing here says whether the caller may use the space.
 */
class AgentSpaceKey extends ValueObject
{
    public const string PREFIX_SHARED = 'shared';

    public const string PREFIX_PERSONAL = 'personal';

    public const string PREFIX_RECORD = 'record';

    /** @var int The longest key accepted from a client */
    public const int MAX_LENGTH = 160;

    /** @var string The kind of the space ({@see AgentSpaceAnchor::KINDS}) */
    public string $kind;

    /** @var string|null The audience key of a shared space */
    public ?string $sharedAudienceKey = null;

    /** @var string|null RESERVED: the record kind of a record space */
    public ?string $recordKind = null;

    /** @var int|null RESERVED: the record id of a record space */
    public ?int $recordId = null;

    public static function forShared(string $sharedAudienceKey): static
    {
        $agentSpaceKey = new static();
        $agentSpaceKey->kind = AgentSpaceAnchor::KIND_SHARED;
        $agentSpaceKey->sharedAudienceKey = $sharedAudienceKey;
        return $agentSpaceKey;
    }

    public static function forPersonal(): static
    {
        $agentSpaceKey = new static();
        $agentSpaceKey->kind = AgentSpaceAnchor::KIND_PERSONAL;
        return $agentSpaceKey;
    }

    public static function forRecord(string $recordKind, int $recordId): static
    {
        $agentSpaceKey = new static();
        $agentSpaceKey->kind = AgentSpaceAnchor::KIND_RECORD;
        $agentSpaceKey->recordKind = $recordKind;
        $agentSpaceKey->recordId = $recordId;
        return $agentSpaceKey;
    }

    /** The key a client sent, or null when it is no key of an anchored space */
    public static function fromString(?string $agentSpaceKeyText): ?static
    {
        $agentSpaceKeyText = trim((string)$agentSpaceKeyText);
        if ($agentSpaceKeyText === '' || strlen($agentSpaceKeyText) > static::MAX_LENGTH) {
            return null;
        }
        if ($agentSpaceKeyText === static::PREFIX_PERSONAL) {
            return static::forPersonal();
        }
        $parts = explode(':', $agentSpaceKeyText);
        if (count($parts) === 2 && $parts[0] === static::PREFIX_SHARED && preg_match(AgentSpaceAnchorsConfiguration::SHARED_AUDIENCE_KEY_PATTERN, $parts[1]) === 1) {
            return static::forShared($parts[1]);
        }
        if (count($parts) === 3 && $parts[0] === static::PREFIX_RECORD
            && preg_match('/^[a-z0-9_.\-]{1,64}$/', $parts[1]) === 1 && preg_match('/^[1-9][0-9]{0,17}$/', $parts[2]) === 1) {
            return static::forRecord($parts[1], (int)$parts[2]);
        }
        return null;
    }

    public function toString(): string
    {
        return match ($this->kind) {
            AgentSpaceAnchor::KIND_SHARED => static::PREFIX_SHARED . ':' . $this->sharedAudienceKey,
            AgentSpaceAnchor::KIND_RECORD => static::PREFIX_RECORD . ':' . $this->recordKind . ':' . $this->recordId,
            default => static::PREFIX_PERSONAL,
        };
    }

    public function uniqueKey(): string
    {
        return static::uniqueKeyStatic($this->toString());
    }
}
