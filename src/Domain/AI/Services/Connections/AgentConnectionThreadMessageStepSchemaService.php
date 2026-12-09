<?php

declare(strict_types=1);

namespace DDD\Domain\AI\Services\Connections;

use DDD\Domain\AI\Repo\DB\Connections\DBAgentConnectionThreadMessageModel;

/**
 * Whether `AgentConnectionThreadMessages` holds the step a chat answer answered (the column `stepConfirmationId`). The
 * code runs before its DDL: until the column exists the repository of the chat messages reads and writes the other
 * columns only, an answer row is recorded without its step and the admin's transcript finds the step of such a row
 * from the step's stored answer ({@see AgentConnectionChatConversationsService::findStepAnsweredByStoredAnswer()}). The
 * probe and its cache are those of {@see AgentConnectionAddedColumnsSchemaService}.
 */
class AgentConnectionThreadMessageStepSchemaService extends AgentConnectionAddedColumnsSchemaService
{
    /** @var string The prefix of the cache key of the table's complete verdict */
    public const string COMPLETE_VERDICT_CACHE_KEY_PREFIX = 'ddd-agents.threadMessageStepSchema.complete.';

    /** @var string[] The column of the chat messages added for the answers of a step */
    public const array THREAD_MESSAGE_STEP_COLUMNS = ['stepConfirmationId'];

    protected function getProbedColumnsByTableName(): array
    {
        return [(string)DBAgentConnectionThreadMessageModel::getTableName() => static::THREAD_MESSAGE_STEP_COLUMNS];
    }

    /** Whether an answer row can name its step here (the column exists) */
    public function canAnswerRowsNameTheirStep(): bool
    {
        return $this->isAddedSchemaComplete();
    }
}
