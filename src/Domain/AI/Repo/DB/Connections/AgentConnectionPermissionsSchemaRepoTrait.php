<?php

declare(strict_types=1);

namespace DDD\Domain\AI\Repo\DB\Connections;

use DDD\Domain\AI\Services\Connections\AgentConnectionAddedColumnsSchemaService;
use DDD\Domain\AI\Services\Connections\AgentConnectionPermissionsSchemaService;
use DDD\Infrastructure\Services\DDDService;

/**
 * The repositories of the connections and of their audit before the DDL of the permissions management (the permissions release): they
 * read and write only the columns the tables have ({@see AgentConnectionPermissionsSchemaService}).
 */
trait AgentConnectionPermissionsSchemaRepoTrait
{
    use AgentConnectionAddedColumnsRepoTrait;

    public static function getAddedColumnsSchemaService(): AgentConnectionAddedColumnsSchemaService
    {
        /** @var AgentConnectionPermissionsSchemaService $agentConnectionPermissionsSchemaService */
        $agentConnectionPermissionsSchemaService = DDDService::instance()->getService(AgentConnectionPermissionsSchemaService::class);
        return $agentConnectionPermissionsSchemaService;
    }
}
