<?php

declare(strict_types=1);

namespace DDD\Domain\AI\Entities\Connections\Permissions;

use DDD\Domain\AI\Entities\Connections\AgentConnectionPermission;
use DDD\Domain\Base\Entities\ValueObject;

/**
 * One capability of a permission profile (or a drive root with a release of its own as a sub-row): the connection's
 * level, the level that holds for the connection itself, and one cell per place. Since 0.47.0.
 */
class AgentConnectionPermissionRow extends ValueObject
{
    public string $capability = AgentConnectionPermission::CAPABILITY_MAIL;

    /** @var string The level set on the connection */
    public string $connectionLevel = AgentConnectionPermission::LEVEL_OFF;

    /** @var string The connection's level after the application's ceiling and the provider's consent */
    public string $ownLevel = AgentConnectionPermission::LEVEL_OFF;

    /** @var string Why the own level is lower than the set one ({@see AgentConnectionPermissionCell} limit kinds) */
    public string $ownLimitKind = AgentConnectionPermissionCell::LIMIT_SAME;

    /** @var string[] The provider scopes the set level still misses */
    public array $missingScopes = [];

    /** @var string[] The levels the viewer may set (the application's ceiling) */
    public array $allowedLevels = [];

    /**
     * @var string[] The steps a picker offers for this capability, lowest first: one level per distinct meaning
     * ({@see AgentConnectionPermission::stepsOfCapability()}); a step not in `allowedLevels` shows locked
     */
    public array $steps = [];

    /** @var int|null A sub-row: the drive root (folder) with a release of its own */
    public ?int $driveRootId = null;

    public ?string $driveRootLabel = null;

    /** @var AgentConnectionPermissionCells One per place, in the order of the profile's places */
    public AgentConnectionPermissionCells $cells;

    public function __construct()
    {
        parent::__construct();
        $this->cells = AgentConnectionPermissionCells::newInstance();
    }
}
