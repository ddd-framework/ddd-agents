<?php

declare(strict_types=1);

namespace DDD\Domain\AI\Entities\Connections\Permissions;

use DDD\Domain\AI\Entities\Connections\AgentConnectionApprovalRequests;
use DDD\Domain\Base\Entities\ValueObject;

/**
 * What a change does before the click: the lines of a purpose change (or a reset to the preset, or one cell), the open
 * approvals that lapse at once and the schedules that stop. Since 0.47.0.
 */
class AgentConnectionPermissionChangePreview extends ValueObject
{
    public int $agentConnectionId = 0;

    public ?string $fromPurpose = null;

    public ?string $toPurpose = null;

    /** @var AgentConnectionPermissionChangeLines*/
    public AgentConnectionPermissionChangeLines $lines;

    /** @var AgentConnectionApprovalRequests The open approvals of the connection that lapse */
    public AgentConnectionApprovalRequests $lapsingApprovals;

    /** @var string[] The schedules that stop and report the reason (their titles) */
    public array $stoppingSchedules = [];

    /** @var string[] The capabilities whose main connection in a space this one stops being */
    public array $lostMainCapabilities = [];

    /** @var bool A release to a space may be kept (a narrower purpose): then every step needs the owner's yes */
    public bool $canKeepReleases = false;

    public function __construct()
    {
        parent::__construct();
        $this->lines = AgentConnectionPermissionChangeLines::newInstance();
        $this->lapsingApprovals = AgentConnectionApprovalRequests::newInstance();
    }
}
