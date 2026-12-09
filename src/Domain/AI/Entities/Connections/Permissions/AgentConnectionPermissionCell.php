<?php

declare(strict_types=1);

namespace DDD\Domain\AI\Entities\Connections\Permissions;

use DDD\Domain\AI\Entities\Connections\AgentConnectionPermission;
use DDD\Domain\Base\Entities\ValueObject;

/**
 * What one capability of a connection allows in one place: the effective level, the limit that caps it (in the order
 * the gate checks: the connection's level, the release, the application's ceiling), whether the release follows the
 * connection, and the mark of the owner's per-request path. Since 0.47.0.
 */
class AgentConnectionPermissionCell extends ValueObject
{
    /** @var string The connection's level holds here */
    public const string LIMIT_SAME = 'SAME';
    /** @var string The release to this place caps it */
    public const string LIMIT_RELEASE = 'RELEASE';
    /** @var string Not released to this place (OFF) */
    public const string LIMIT_NOT_RELEASED = 'NOT_RELEASED';
    /** @var string The application's ceiling caps it */
    public const string LIMIT_APPLICATION_CEILING = 'APPLICATION_CEILING';
    /** @var string "Only for me": a conversation of this place is read by others */
    public const string LIMIT_OWNER_ONLY = 'OWNER_ONLY';
    /** @var string The provider has not granted the level */
    public const string LIMIT_PROVIDER_CONSENT = 'PROVIDER_CONSENT';
    /** @var string The connection rests (paused, access revoked, not connected) */
    public const string LIMIT_RESTING = 'RESTING';
    /** @var string A drive root with a release of its own */
    public const string LIMIT_OWN_FOLDER_RELEASE = 'OWN_FOLDER_RELEASE';
    /** @var string "Allein" is never offered for a personal account in a space */
    public const string LIMIT_PERSONAL_IN_SPACE = 'PERSONAL_IN_SPACE';
    /** @var string The place does not apply to the connection */
    public const string LIMIT_NOT_APPLICABLE = 'NOT_APPLICABLE';
    /** @var string The whole drive stays with its owner */
    public const string LIMIT_STAYS_WITH_OWNER = 'STAYS_WITH_OWNER';

    public string $placeKey = 'owner';

    public ?int $agentSpaceId = null;

    /** @var string|null The level that holds here; null = the place does not apply */
    public ?string $effectiveLevel = null;

    public string $limitKind = self::LIMIT_SAME;

    /** @var bool The release stores no cap for this capability: it follows the connection up and down */
    public bool $isFollowing = false;

    /** @var string|null The release's own ceiling of the capability (null = none, or "follows") */
    public ?string $releaseCeiling = null;

    /** @var string The highest level a person may give this place (connection level, ceiling, personal-in-space rule) */
    public string $highestSelectableLevel = AgentConnectionPermission::LEVEL_OFF;

    /** @var string[] The operations the owner may still ask for here on request (DRAFT, SEND, CREATE); empty = none */
    public array $ownerRequestOperations = [];

    /** @var bool The connection is the main one of the capability in this space */
    public bool $isMain = false;

    public bool $mayChange = false;

    /** @var AgentConnectionReadBoundary|null What the agent may read here ("narrow the reading"); null = the place gets nothing or the capability has no boundary */
    public ?AgentConnectionReadBoundary $readBoundary = null;
}
