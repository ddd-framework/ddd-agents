<?php

declare(strict_types=1);

namespace DDD\Domain\AI\Entities\Connections\Permissions;

use DDD\Domain\Base\Entities\ValueObject;

/**
 * One place of a permission profile: "only me" (the owner's own conversations) or an agent space (its Slack channels
 * inherit). Since 0.47.0.
 */
class AgentConnectionPermissionPlace extends ValueObject
{
    public const string KIND_OWNER_ONLY = 'OWNER_ONLY';
    public const string KIND_AGENT_SPACE = 'AGENT_SPACE';

    /** @var string The place reaches the connection always (its owner) */
    public const string MODE_ALWAYS = 'ALWAYS';
    /** @var string Released, every capability as the connection */
    public const string MODE_FOLLOWS = 'FOLLOWS';
    /** @var string Released with own ceilings below the connection */
    public const string MODE_LIMITED = 'LIMITED';
    public const string MODE_NOT_RELEASED = 'NOT_RELEASED';
    /** @var string The place does not apply (a system connection has no owner's own conversations) */
    public const string MODE_NOT_APPLICABLE = 'NOT_APPLICABLE';

    /** @var string "owner" or "space-<id>" */
    public string $placeKey = 'owner';

    public string $kind = self::KIND_OWNER_ONLY;

    public ?int $agentSpaceId = null;

    /** @var string The place's name as the application gives it */
    public string $label = '';

    /** @var string|null Who works there (the application's words: members, chat channels that inherit) */
    public ?string $description = null;

    public string $mode = self::MODE_NOT_RELEASED;

    /** @var bool Whether the viewer may change what this place gets */
    public bool $mayChange = false;

    /** @var bool The space holds only drive roots of the connection (a folder release), not the connection itself */
    public bool $hasOnlyFolderReleases = false;
}
