<?php

declare(strict_types=1);

namespace DDD\Domain\AI\Services\AgentSpaces;

use DDD\Domain\AI\Entities\Conversations\AIConversation;
use DDD\Domain\AI\Repo\DB\Conversations\DBAIConversationModel;
use DDD\Domain\AI\Services\Connections\AgentConnectionAddedColumnsSchemaService;
use DDD\Domain\Base\Repo\DB\Dialect\SqlDialect;
use DDD\Domain\Base\Repo\DB\Doctrine\EntityManagerFactory;

/**
 * Whether `AIConversations` holds the column of the working context (`workingContextAgentSpaceId`,
 * {@see AIConversation::$workingContextAgentSpaceId}). The code runs before its DDL: until the column exists the
 * repositories of the conversation read and write the other columns only (the property stays null on every loaded
 * row: no conversation has a working context), a start or a route that sets one answers 409, and nothing else
 * changes. The probe and its cache are those of {@see AgentConnectionAddedColumnsSchemaService}; the table is the one of
 * the conversation's model as the application generated it (its table prefix included).
 */
class AgentWorkingContextSchemaService extends AgentConnectionAddedColumnsSchemaService
{
    /** @var string The prefix of the cache key of the table's complete verdict */
    public const string COMPLETE_VERDICT_CACHE_KEY_PREFIX = 'ddd-agents.workingContextSchema.complete.';

    /** @var string[] The column of the conversations added for the working context */
    public const array WORKING_CONTEXT_COLUMNS = ['workingContextAgentSpaceId'];

    protected function getProbedColumnsByTableName(): array
    {
        return [(string)static::findConversationModelClass()::getTableName() => static::WORKING_CONTEXT_COLUMNS];
    }

    /**
     * The probe reads `information_schema` instead of selecting the column: the conversation table is read inside
     * transactions, and on PostgreSQL a failed statement would abort the caller's transaction before the DDL ran.
     *
     * @param string[] $columnNames
     */
    protected function probeTable(string $tableName, array $columnNames): ?string
    {
        $schemaFunction = EntityManagerFactory::getDialect()->name() === SqlDialect::POSTGRES ? 'current_schema()' : 'DATABASE()';
        $storedColumnNames = EntityManagerFactory::getInstance()->getConnection()->fetchFirstColumn(
            "SELECT column_name FROM information_schema.columns WHERE table_schema = {$schemaFunction} AND table_name = :tableName",
            ['tableName' => $tableName]
        );
        if ($storedColumnNames === []) {
            return "table $tableName is missing";
        }
        $storedColumnNamesInLowerCase = array_map('strtolower', array_map('strval', $storedColumnNames));
        $missingColumnNames = [];
        foreach ($columnNames as $columnName) {
            if (!in_array(strtolower($columnName), $storedColumnNamesInLowerCase, true)) {
                $missingColumnNames[] = $columnName;
            }
        }
        return $missingColumnNames === [] ? null : "a column of $tableName is missing (" . implode(', ', $missingColumnNames) . ')';
    }

    /** Whether a conversation may carry a working context (the column exists) */
    public function isWorkingContextColumnAvailable(): bool
    {
        return $this->isAddedSchemaComplete();
    }

    /**
     * The model class of the conversation table: the application's, when it derived the conversation's repository.
     *
     * @return class-string<DBAIConversationModel>
     */
    public static function findConversationModelClass(): string
    {
        /** @var class-string<DBAIConversationModel> $conversationModelClass */
        $conversationModelClass = AIConversation::getRepoClassInstance()::BASE_ORM_MODEL;
        return $conversationModelClass;
    }
}
