<?php

declare(strict_types=1);

namespace DDD\Domain\AI\Entities\Connections\Permissions;

use DDD\Domain\Base\Entities\ValueObject;

/**
 * A connection whose set level of a capability is above the application's ceiling. Since 0.47.0.
 */
class AgentConnectionCappedLevel extends ValueObject
{
    public int $agentConnectionId = 0;

    public string $label = '';

    public ?string $provider = null;

    public string $capability = 'MAIL';

    public string $storedLevel = 'OFF';

    public string $effectiveLevel = 'OFF';
}
