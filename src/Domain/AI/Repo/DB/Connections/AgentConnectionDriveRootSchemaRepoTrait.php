<?php

declare(strict_types=1);

namespace DDD\Domain\AI\Repo\DB\Connections;

use DDD\Domain\AI\Services\Connections\AgentConnectionAddedColumnsSchemaService;
use DDD\Domain\AI\Services\Connections\AgentConnectionDriveRootSchemaService;
use DDD\Infrastructure\Services\DDDService;

/**
 * The repository of the drive roots before the host ran the DDL of the place levels (`filesLevel`): reads select only
 * the columns the table has, the place's level stays null (it inherits its connection's), writes leave the column out
 * ({@see AgentConnectionAddedColumnsRepoTrait}, {@see AgentConnectionDriveRootSchemaService}).
 */
trait AgentConnectionDriveRootSchemaRepoTrait
{
    use AgentConnectionAddedColumnsRepoTrait;

    public static function getAddedColumnsSchemaService(): AgentConnectionAddedColumnsSchemaService
    {
        /** @var AgentConnectionDriveRootSchemaService $agentConnectionDriveRootSchemaService */
        $agentConnectionDriveRootSchemaService = DDDService::instance()->getService(AgentConnectionDriveRootSchemaService::class);
        return $agentConnectionDriveRootSchemaService;
    }
}
