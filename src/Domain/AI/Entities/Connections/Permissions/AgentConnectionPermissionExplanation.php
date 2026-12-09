<?php

declare(strict_types=1);

namespace DDD\Domain\AI\Entities\Connections\Permissions;

use DDD\Domain\AI\Entities\Connections\AgentConnectionPermissionChange;
use DDD\Domain\Base\Entities\ValueObject;

/**
 * "Why may the agent not do this here?" as data: one connection, capability and place; the three limits with their
 * values, the one that stops, who may change it, the ways out (a connection marked "for the agent" that may act there
 * first; the per-request path only for the owner) and the last change that had no effect there. Since 0.47.0.
 */
class AgentConnectionPermissionExplanation extends ValueObject
{
    public int $agentConnectionId = 0;

    public string $connectionLabel = '';

    public string $capability = 'MAIL';

    public string $placeKey = 'owner';

    public ?int $agentSpaceId = null;

    public ?string $placeLabel = null;

    /** @var string|null The level the step needed (null = no step named) */
    public ?string $neededLevel = null;

    public string $effectiveLevel = 'OFF';

    /** @var AgentConnectionPermissionLimits The three limits in the gate's order */
    public AgentConnectionPermissionLimits $limits;

    /** @var string|null The limit that stops (a kind of {@see AgentConnectionPermissionLimit}); null = nothing stops */
    public ?string $stoppingLimitKind = null;

    /** @var int|null Who may change the stopping limit (the owner of a personal connection) */
    public ?int $changeableByAccountId = null;

    public ?string $changeableByLabel = null;

    /** @var bool Nobody changes it here (the application's ceiling: a release of the application) */
    public bool $isChangeableByNobody = false;

    public bool $isViewerAbleToChange = false;

    /** @var AgentConnectionPermissionWayOuts*/
    public AgentConnectionPermissionWayOuts $waysOut;

    /** @var AgentConnectionPermissionChange|null The last change of the connection's level that made no difference here */
    public ?AgentConnectionPermissionChange $changeWithoutEffect = null;

    public function __construct()
    {
        parent::__construct();
        $this->limits = AgentConnectionPermissionLimits::newInstance();
        $this->waysOut = AgentConnectionPermissionWayOuts::newInstance();
    }
}
