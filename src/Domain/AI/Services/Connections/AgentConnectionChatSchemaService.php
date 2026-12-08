<?php

declare(strict_types=1);

namespace DDD\Domain\AI\Services\Connections;

use DDD\Domain\AI\Repo\DB\Connections\DBAgentConnectionAddressModel;
use DDD\Domain\AI\Repo\DB\Connections\DBAgentConnectionThreadMessageModel;
use DDD\Domain\AI\Repo\DB\Connections\DBAgentConnectionThreadModel;

/**
 * Whether the database holds what the chat conversations (the colleague mode of 0.33) read: the new columns of
 * `AgentConnectionAddresses` and `AgentConnectionThreads` and the table `AgentConnectionThreadMessages`. The code may
 * run before its DDL (a deploy before the schema). Then:
 * - the repositories of addresses and threads read and write only the columns the table has
 *   ({@see narrowSelectToStoredColumns()}, {@see removeMissingColumnsFromModel()}, {@see isMissingColumnOfModel()}):
 *   every reader of a connection (approval requests, the connections list and detail, the chat tools) works on the
 *   behaviour of 0.32, the new properties keep their entity defaults;
 * - the inbound handling of a chat connection handles no event ({@see AgentConnectionInboundService::handle()}), the
 *   chat conversations screens answer an empty list with a note.
 *
 * The probe, its cache and the narrowing are those of {@see AgentConnectionAddedColumnsSchemaService}.
 */
class AgentConnectionChatSchemaService extends AgentConnectionAddedColumnsSchemaService
{
    /** @var string The prefix of the cache key of a table's complete verdict */
    public const string COMPLETE_VERDICT_CACHE_KEY_PREFIX = 'ddd-agents.chatSchema.complete.';

    /** @var string[] The columns of the addresses the chat conversations read */
    public const array ADDRESS_COLUMNS = ['watchCooldownMinutes', 'answersWithoutMention', 'agentSpaceId'];

    /** @var string[] The columns of the conversation rows the chat conversations read */
    public const array THREAD_COLUMNS = ['scope', 'agentSpaceId', 'agentSpaceKey', 'lastAgentActivityAt', 'endedAt', 'openKey', 'messagesRead', 'answersPosted', 'filesTaken', 'corrections'];

    /** @var string[] The columns of the chat messages probed (the table must exist) */
    public const array THREAD_MESSAGE_COLUMNS = ['id', 'agentConnectionThreadId', 'marker', 'triggersTurn', 'turnClaimedAt'];

    protected function getProbedColumnsByTableName(): array
    {
        return [
            (string)DBAgentConnectionAddressModel::getTableName() => static::ADDRESS_COLUMNS,
            (string)DBAgentConnectionThreadModel::getTableName() => static::THREAD_COLUMNS,
            (string)DBAgentConnectionThreadMessageModel::getTableName() => static::THREAD_MESSAGE_COLUMNS,
        ];
    }

    /** Null when the chat schema is complete; else what is missing (table and column names, for the event's state line) */
    public function findChatSchemaMissingReason(): ?string
    {
        return $this->findMissingSchemaReason();
    }

    /** Whether the database holds every column and table of the chat conversations */
    public function isChatSchemaComplete(): bool
    {
        return $this->isAddedSchemaComplete();
    }
}
