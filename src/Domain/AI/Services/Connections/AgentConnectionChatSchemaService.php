<?php

declare(strict_types=1);

namespace DDD\Domain\AI\Services\Connections;

use DDD\Domain\AI\Repo\DB\Connections\DBAgentConnectionAddressModel;
use DDD\Domain\AI\Repo\DB\Connections\DBAgentConnectionThreadMessageModel;
use DDD\Domain\AI\Repo\DB\Connections\DBAgentConnectionThreadModel;
use DDD\Domain\Base\Repo\DB\Doctrine\EntityManagerFactory;
use DDD\Infrastructure\Services\Service;
use Doctrine\DBAL\Exception\InvalidFieldNameException;
use Doctrine\DBAL\Exception\TableNotFoundException;

/**
 * Whether the database holds what the chat conversations (plan 06, the colleague mode of 0.33) read on every inbound
 * event: the new columns of `AgentConnectionAddresses` and `AgentConnectionThreads` and the table
 * `AgentConnectionThreadMessages`. The code may run before its DDL (a deploy before the schema): then every entity read
 * of an address or a thread fails with an unknown column, so the inbound handling asks first
 * ({@see AgentConnectionInboundService::handle()}) and handles nothing until the DDL ran.
 *
 * One probe statement per table (`SELECT <columns> FROM <table> WHERE 1 = 0`, no row read); a complete schema is kept
 * for the process, a missing one is probed again after {@see MISSING_SCHEMA_RECHECK_SECONDS}.
 */
class AgentConnectionChatSchemaService extends Service
{
    /** @var int Seconds after which a schema found incomplete is probed again (the DDL may have run meanwhile) */
    public const int MISSING_SCHEMA_RECHECK_SECONDS = 60;

    /** @var string[] The columns of the addresses the chat conversations read */
    public const array ADDRESS_COLUMNS = ['watchCooldownMinutes', 'answersWithoutMention', 'agentSpaceId'];

    /** @var string[] The columns of the conversation rows the chat conversations read */
    public const array THREAD_COLUMNS = ['scope', 'agentSpaceId', 'agentSpaceKey', 'lastAgentActivityAt', 'endedAt', 'openKey', 'messagesRead', 'answersPosted', 'filesTaken', 'corrections'];

    /** @var string[] The columns of the chat messages probed (the table must exist) */
    public const array THREAD_MESSAGE_COLUMNS = ['id', 'agentConnectionThreadId', 'marker', 'triggersTurn', 'turnClaimedAt'];

    protected bool $isChatSchemaComplete = false;

    protected ?string $missingSchemaReason = null;

    protected ?int $missingSchemaProbedAt = null;

    /** Null when the chat schema is complete; else what is missing (table and column names, for the event's state line) */
    public function findChatSchemaMissingReason(): ?string
    {
        if ($this->isChatSchemaComplete) {
            return null;
        }
        if ($this->missingSchemaProbedAt !== null && time() - $this->missingSchemaProbedAt < static::MISSING_SCHEMA_RECHECK_SECONDS) {
            return $this->missingSchemaReason;
        }
        $missingSchemaReason = $this->probeTable(DBAgentConnectionAddressModel::getTableName(), static::ADDRESS_COLUMNS)
            ?? $this->probeTable(DBAgentConnectionThreadModel::getTableName(), static::THREAD_COLUMNS)
            ?? $this->probeTable(DBAgentConnectionThreadMessageModel::getTableName(), static::THREAD_MESSAGE_COLUMNS);
        if ($missingSchemaReason === null) {
            $this->isChatSchemaComplete = true;
            return null;
        }
        $this->missingSchemaReason = $missingSchemaReason;
        $this->missingSchemaProbedAt = time();
        return $missingSchemaReason;
    }

    /**
     * Null when the table holds every column; else what is missing. Only a missing table or column is an answer: every
     * other failure (no connection, no right) is thrown.
     *
     * @param string[] $columnNames
     */
    protected function probeTable(string $tableName, array $columnNames): ?string
    {
        $columnList = '`' . implode('`, `', $columnNames) . '`';
        try {
            EntityManagerFactory::getInstance()->getConnection()->fetchAllAssociative("SELECT $columnList FROM `$tableName` WHERE 1 = 0");
        } catch (TableNotFoundException) {
            return "table $tableName is missing";
        } catch (InvalidFieldNameException $missingColumn) {
            return "a column of $tableName is missing (" . implode(', ', $columnNames) . '): ' . mb_substr($missingColumn->getMessage(), 0, 160);
        }
        return null;
    }
}
