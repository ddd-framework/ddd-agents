<?php

declare(strict_types=1);

namespace DDD\Domain\AI\Entities\Connections\Permissions;

use DDD\Domain\AI\Entities\Connections\AgentConnectionPermission;
use DDD\Domain\Base\Entities\ValueObject;

/**
 * One connection in the table "which connection does the agent take": what it may do in the space and why,
 * and whether only its owner's explicit request reaches it there. Since the permissions release.
 */
class AgentConnectionChoiceEntry extends ValueObject
{
    public int $agentConnectionId = 0;

    public string $label = '';

    public ?string $provider = null;

    public ?string $externalAddress = null;

    /** @var string|null PERSONAL, AGENT, TEAM; null = not chosen yet */
    public ?string $purpose = null;

    /** @var string The level that holds in the space (OFF = it may not) */
    public string $effectiveLevel = AgentConnectionPermission::LEVEL_OFF;

    /** @var string The limit of the cell ({@see AgentConnectionPermissionCell} limit kinds) */
    public string $limitKind = AgentConnectionPermissionCell::LIMIT_SAME;

    /** @var bool It is the main connection of the capability in the space */
    public bool $isMain = false;

    /** @var bool Not released there, but its owner may ask for one creating or sending step ("only on <owner>'s request") */
    public bool $isOwnerRequestOnly = false;

    public ?string $ownerLabel = null;

    /** @var bool The viewer may change the connection's permissions */
    public bool $mayChange = false;
}
