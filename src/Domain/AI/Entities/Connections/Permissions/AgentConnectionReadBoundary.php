<?php

declare(strict_types=1);

namespace DDD\Domain\AI\Entities\Connections\Permissions;

use DDD\Domain\AI\Entities\Connections\AgentConnectionPermission;
use DDD\Domain\AI\Entities\Connections\AgentConnectionScopeBoundary;
use DDD\Domain\Base\Entities\ValueObject;

/**
 * What the agent may read of one capability in one place ("narrow the reading"): the boundary kind of the
 * capability ({@see KIND_BY_CAPABILITY}, the one typed place of that mapping) and its values, "all" when none is set.
 * In the place "only me" it is the connection's own boundary; in a space the boundary of the connection's release to
 * that space (the connection's own boundary holds there too, {@see $isNarrowedByConnection}). Enforced by
 * {@see \DDD\Domain\AI\Services\Connections\AgentConnectionAccess::getAllowedBoundaryValues()}. Since the permissions
 * release.
 */
class AgentConnectionReadBoundary extends ValueObject
{
    /**
     * @var array<string, string> The boundary kind that narrows what the agent reads of a capability; a capability
     *     without an entry (MESSAGING) has no read boundary
     */
    public const array KIND_BY_CAPABILITY = [
        AgentConnectionPermission::CAPABILITY_MAIL => AgentConnectionScopeBoundary::KIND_LABEL,
        AgentConnectionPermission::CAPABILITY_CALENDAR => AgentConnectionScopeBoundary::KIND_CALENDAR,
        AgentConnectionPermission::CAPABILITY_CONTACTS => AgentConnectionScopeBoundary::KIND_CONTACT_LABEL,
        AgentConnectionPermission::CAPABILITY_FILES => AgentConnectionScopeBoundary::KIND_FOLDER,
        AgentConnectionPermission::CAPABILITY_CHAT => AgentConnectionScopeBoundary::KIND_CHANNEL,
    ];

    /** @var int The values one boundary holds at most */
    public const int MAXIMUM_VALUES = 25;

    /** The boundary kind of a capability; null when the capability has no read boundary */
    public function __construct()
    {
        parent::__construct();
        $this->values = AgentConnectionReadBoundaryValues::newInstance();
    }

    public static function kindOfCapability(string $capability): ?string
    {
        return self::KIND_BY_CAPABILITY[$capability] ?? null;
    }

    public string $capability = AgentConnectionPermission::CAPABILITY_MAIL;

    /** @var string LABEL, CALENDAR, CONTACT_LABEL, FOLDER or CHANNEL */
    public string $kind = AgentConnectionScopeBoundary::KIND_LABEL;

    /** @var AgentConnectionReadBoundaryValues The values of the boundary; empty = all */
    public AgentConnectionReadBoundaryValues $values;

    /** @var bool No value set: the agent reads everything of the capability the level allows */
    public bool $isAll = true;

    /** @var bool A space: the connection's own boundary of the same kind holds there too */
    public bool $isNarrowedByConnection = false;

    /** @var bool The viewer may change this boundary here */
    public bool $mayChange = false;

    /** @var bool The connection's own folders are its drive roots: changed with the drives, not here */
    public bool $isManagedByDriveRoots = false;
}
