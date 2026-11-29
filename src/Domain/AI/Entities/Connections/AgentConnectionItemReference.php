<?php

declare(strict_types=1);

namespace DDD\Domain\AI\Entities\Connections;

use DDD\Domain\Base\Entities\ValueObject;

/** An item of a connected drive as a tool names it: a reference or provider id, and the connection it belongs to */
class AgentConnectionItemReference extends ValueObject
{
    /** @var string A reference as findFiles answers it (`external/<id>`), a drive path or a provider id */
    public string $itemId = '';

    /** @var string|null The connection; a reference names its own */
    public ?string $connection = null;

    public static function of(string $itemId, ?string $connection): static
    {
        $agentConnectionItemReference = new static();
        $agentConnectionItemReference->itemId = $itemId;
        $agentConnectionItemReference->connection = $connection;
        return $agentConnectionItemReference;
    }
}
