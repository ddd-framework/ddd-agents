<?php

declare(strict_types=1);

namespace DDD\Domain\AI\Entities\Drives;

use DDD\Domain\Base\Entities\ValueObject;

/** A drive reference (`external/<id>`) resolved to the connection and the provider's item id it names */
class AgentConnectionItemReference extends ValueObject
{
    public int $agentConnectionId = 0;

    public string $providerItemId = '';
}
