<?php

declare(strict_types=1);

namespace DDD\Domain\AI\Entities\Connections\Permissions;

use DDD\Domain\AI\Entities\Connections\AgentConnectionPermission;
use DDD\Domain\Base\Entities\ValueObject;

/**
 * One capability of the table "which connection does the agent take": the main connection of the space, the
 * others that may act there too, and the ones that may not. Since the permissions release.
 */
class AgentConnectionChoiceRow extends ValueObject
{
    public string $capability = AgentConnectionPermission::CAPABILITY_MAIL;

    /** @var AgentConnectionChoiceEntry|null The connection the agent takes first; null = none is main (the agent asks, or takes the only one) */
    public ?AgentConnectionChoiceEntry $mainConnection = null;

    /** @var AgentConnectionChoiceEntries The others that may act there */
    public AgentConnectionChoiceEntries $allowedConnections;

    /** @var AgentConnectionChoiceEntries The ones that may not act there */
    public AgentConnectionChoiceEntries $notAllowedConnections;

    public function __construct()
    {
        parent::__construct();
        $this->allowedConnections = AgentConnectionChoiceEntries::newInstance();
        $this->notAllowedConnections = AgentConnectionChoiceEntries::newInstance();
    }
}
