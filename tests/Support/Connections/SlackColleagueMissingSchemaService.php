<?php

declare(strict_types=1);

namespace DDD\Tests\Agents\Support\Connections;

use DDD\Domain\AI\Services\Connections\AgentConnectionChatSchemaService;

/** A database whose thread table lacks the new columns */
class SlackColleagueMissingSchemaService extends AgentConnectionChatSchemaService
{
    protected function probeTable(string $tableName, array $columnNames): ?string
    {
        return str_contains($tableName, 'Threads') ? 'a column of AgentConnectionThreads is missing' : null;
    }
}
