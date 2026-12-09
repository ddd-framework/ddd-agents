<?php

declare(strict_types=1);

namespace DDD\Domain\AI\Entities\Connections\Permissions;

use DDD\Domain\AI\Entities\Connections\AgentConnectionCapabilityCeilings;
use DDD\Domain\Base\Entities\ValueObject;

/**
 * The application's highest level of one capability: for all providers and per provider, and the connections it caps
 * now. Read-only (configuration). Since 0.47.0.
 */
class AgentConnectionApplicationCeiling extends ValueObject
{
    public string $capability = 'MAIL';

    public string $allProvidersLevel = 'SEND_BY_RULE';

    /** @var AgentConnectionCapabilityCeilings Per enabled provider: capability = the provider's key, level = its ceiling */
    public AgentConnectionCapabilityCeilings $providerLevels;

    /** @var AgentConnectionCappedLevels The connections whose set level is above the ceiling now */
    public AgentConnectionCappedLevels $cappedConnections;

    public function __construct()
    {
        parent::__construct();
        $this->providerLevels = AgentConnectionCapabilityCeilings::newInstance();
        $this->cappedConnections = AgentConnectionCappedLevels::newInstance();
    }
}
