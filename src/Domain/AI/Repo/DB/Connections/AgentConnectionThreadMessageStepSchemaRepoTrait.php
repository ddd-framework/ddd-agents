<?php

declare(strict_types=1);

namespace DDD\Domain\AI\Repo\DB\Connections;

use DDD\Domain\AI\Services\Connections\AgentConnectionAddedColumnsSchemaService;
use DDD\Domain\AI\Services\Connections\AgentConnectionThreadMessageStepSchemaService;
use DDD\Infrastructure\Services\DDDService;

/**
 * The repository of the chat messages before the host ran the DDL of the answered step (`stepConfirmationId`): reads
 * select only the columns the table has, the step stays null, writes leave the column out
 * ({@see AgentConnectionAddedColumnsRepoTrait}, {@see AgentConnectionThreadMessageStepSchemaService}).
 */
trait AgentConnectionThreadMessageStepSchemaRepoTrait
{
    use AgentConnectionAddedColumnsRepoTrait;

    public static function getAddedColumnsSchemaService(): AgentConnectionAddedColumnsSchemaService
    {
        /** @var AgentConnectionThreadMessageStepSchemaService $agentConnectionThreadMessageStepSchemaService */
        $agentConnectionThreadMessageStepSchemaService = DDDService::instance()->getService(AgentConnectionThreadMessageStepSchemaService::class);
        return $agentConnectionThreadMessageStepSchemaService;
    }
}
