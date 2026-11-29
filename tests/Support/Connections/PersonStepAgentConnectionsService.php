<?php

declare(strict_types=1);

namespace DDD\Tests\Agents\Support\Connections;

/** The in-memory connections service of a gate run: the atomic connection updates of a provider call are only counted */
class PersonStepAgentConnectionsService extends InMemoryAgentConnectionsService
{
    public int $connectionUpdates = 0;

    protected function executeConnectionUpdate(string $setAndWhereClause, array $parameters): int
    {
        $this->connectionUpdates++;
        return 0;
    }
}
