<?php

declare(strict_types=1);

namespace DDD\Domain\AI\Repo\DB\Connections;

/**
 * The set repository beside {@see AgentConnectionChatSchemaRepoTrait}: a list reads only the columns the table has
 * while the DDL of 0.33 is missing ({@see AgentConnectionAddedColumnsRepoSetTrait}).
 */
trait AgentConnectionChatSchemaRepoSetTrait
{
    use AgentConnectionAddedColumnsRepoSetTrait;
}
