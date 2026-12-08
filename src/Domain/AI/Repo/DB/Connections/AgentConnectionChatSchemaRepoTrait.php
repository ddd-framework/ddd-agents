<?php

declare(strict_types=1);

namespace DDD\Domain\AI\Repo\DB\Connections;

use DDD\Domain\AI\Services\Connections\AgentConnectionAddedColumnsSchemaService;
use DDD\Domain\AI\Services\Connections\AgentConnectionChatSchemaService;
use DDD\Infrastructure\Services\DDDService;

/**
 * The repository of a table that gained columns with the chat conversations of 0.33 (addresses, threads) before the
 * host ran their DDL: reads select only the columns the table has, the missing ones are not mapped (the entity keeps
 * its default, the behaviour of 0.32), writes leave them out ({@see AgentConnectionAddedColumnsRepoTrait}). Nothing
 * changes once the schema is complete ({@see AgentConnectionChatSchemaService}).
 */
trait AgentConnectionChatSchemaRepoTrait
{
    use AgentConnectionAddedColumnsRepoTrait;

    public static function getAddedColumnsSchemaService(): AgentConnectionAddedColumnsSchemaService
    {
        return static::getChatSchemaService();
    }

    public static function getChatSchemaService(): AgentConnectionChatSchemaService
    {
        /** @var AgentConnectionChatSchemaService $agentConnectionChatSchemaService */
        $agentConnectionChatSchemaService = DDDService::instance()->getService(AgentConnectionChatSchemaService::class);
        return $agentConnectionChatSchemaService;
    }
}
