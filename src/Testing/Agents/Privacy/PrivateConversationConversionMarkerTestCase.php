<?php

declare(strict_types=1);

namespace DDD\Testing\Agents\Privacy;

use DDD\Domain\AI\Entities\Conversations\AIConversation;
use DDD\Domain\AI\Entities\Conversations\Privacy\AIConversationContentField;
use DDD\Domain\AI\Entities\Conversations\Privacy\AIConversationContentFields;
use DDD\Domain\AI\Repo\DB\Conversations\DBAIConversationModel;
use DDD\Domain\AI\Repo\DB\Conversations\Messages\DBAIConversationMessageModel;
use DDD\Domain\AI\Repo\DB\Conversations\Messages\Embeddings\DBAIConversationMessageEmbeddingModel;
use DDD\Domain\AI\Repo\DB\Conversations\TraceEvents\DBAIConversationTraceEventModel;
use DDD\Domain\AI\Services\Conversations\Privacy\AIConversationContentPrivacyChangeService;
use DDD\Domain\Base\Repo\DB\Doctrine\EntityManagerFactory;
use DDD\Infrastructure\Services\DDDService;
use Doctrine\DBAL\Connection;
use PHPUnit\Framework\TestCase;
use Throwable;

/**
 * The marker test of a conversion to private content
 * ({@see AIConversationContentPrivacyChangeService::changeContentPrivacyOfConversation()}), for an application's
 * suite: a unique marker text is seeded into EVERY content column of the package
 * ({@see AIConversationContentFields::getContentFieldDefinitions()}) and into the application's own rows of the
 * conversation, the conversation is made private inside a transaction, and after the commit no row of the searched
 * tables may still hold the marker in plain text. A table of conversation content the conversion forgets fails here.
 *
 *   class PrivateConversationConversionMarkerTest extends \DDD\Testing\Agents\Privacy\PrivateConversationConversionMarkerTestCase
 *   {
 *       protected function createOpenRootConversation(): AIConversation { … a stored, idle, open root conversation … }
 *       protected function seedApplicationRowsOfConversation(AIConversation $conversation, string $markerText): void { … }
 *       protected function getApplicationTableNamesHoldingConversationContent(): array { return ['MyConversationNotes']; }
 *   }
 *
 * The application's test bootstrap boots its kernel, points the database at a throwaway database and puts its codec
 * in place (with a key for the conversation): this class boots nothing and empties nothing. Every seeded row of the
 * package gets an id from {@see SEEDED_ROW_ID_BASE} up and a value for each NOT NULL column without default.
 */
abstract class PrivateConversationConversionMarkerTestCase extends TestCase
{
    /** @var string The marker text (plain ASCII: it reads the same in a JSON document and in a column) */
    public const string MARKER_TEXT = 'PrivacyMarker7Q3xZebraLantern';

    /** @var int The first id of a row the test seeds (one row per table, the table's place above it) */
    public const int SEEDED_ROW_ID_BASE = 7700000;

    /**
     * A stored, open root conversation at rest (IDLE) whose content the test seeds; with a space, its memories are
     * kept (made private), without one they are deleted.
     */
    abstract protected function createOpenRootConversation(): AIConversation;

    /** Seeds the application's own rows of conversation content with `$markerText` (default: none) */
    protected function seedApplicationRowsOfConversation(AIConversation $conversation, string $markerText): void
    {
    }

    /**
     * @return string[] The application's tables that hold content of a conversation: searched for the marker as well
     */
    protected function getApplicationTableNamesHoldingConversationContent(): array
    {
        return [];
    }

    /** @return string The marker seeded and searched for */
    protected function getMarkerText(): string
    {
        return static::MARKER_TEXT;
    }

    public function testNoTableHoldsTheMarkerAfterTheConversationWasMadePrivate(): void
    {
        $conversation = $this->createOpenRootConversation();
        $markerText = $this->getMarkerText();
        $this->seedMarkerIntoEveryContentField($conversation, $markerText);
        $this->seedApplicationRowsOfConversation($conversation, $markerText);
        $columnsHoldingTheMarkerBefore = $this->findColumnsHoldingText($markerText);
        foreach (AIConversationContentFields::getContentFieldDefinitions()->getElements() as $aiConversationContentField) {
            if ($this->doesTableExist($aiConversationContentField->getTableName())) {
                self::assertContains(
                    $aiConversationContentField->getTableName() . '.' . $aiConversationContentField->columnName,
                    $columnsHoldingTheMarkerBefore,
                    'the marker was seeded into ' . $aiConversationContentField->name
                );
            }
        }

        $this->makeConversationPrivateInATransaction($conversation);

        self::assertSame([], $this->findColumnsHoldingText($markerText), 'no table holds the marker in plain text after the conversion to private');
    }

    /** Converts the conversation to private inside a transaction of its own, committed */
    protected function makeConversationPrivateInATransaction(AIConversation $conversation): void
    {
        $connection = $this->getConnection();
        $connection->beginTransaction();
        try {
            /** @var AIConversationContentPrivacyChangeService $aiConversationContentPrivacyChangeService */
            $aiConversationContentPrivacyChangeService = DDDService::instance()->getService(AIConversationContentPrivacyChangeService::class);
            $aiConversationContentPrivacyChangeService->changeContentPrivacyOfConversation($conversation, true);
            $connection->commit();
        } catch (Throwable $conversionFailure) {
            $connection->rollBack();
            throw $conversionFailure;
        }
    }

    /**
     * Seeds the marker into every content column of the package: one row per table (the conversation's own row for
     * its columns), every content column of it set to the marker (a JSON column: a document holding it).
     */
    protected function seedMarkerIntoEveryContentField(AIConversation $conversation, string $markerText): void
    {
        $contentFieldsByTableName = [];
        foreach (AIConversationContentFields::getContentFieldDefinitions()->getElements() as $aiConversationContentField) {
            $contentFieldsByTableName[$aiConversationContentField->getTableName()][] = $aiConversationContentField;
        }
        foreach ($contentFieldsByTableName as $tableName => $contentFieldsOfTable) {
            if (!$this->doesTableExist($tableName)) {
                continue;
            }
            $rowId = $tableName === DBAIConversationModel::getTableName()
                ? (int)$conversation->id
                : $this->ensureSeededRowOfTable($tableName, $conversation);
            $assignments = [];
            $parameters = ['rowId' => $rowId];
            foreach ($contentFieldsOfTable as $aiConversationContentField) {
                $assignments[] = $this->quote($aiConversationContentField->columnName) . ' = :' . $aiConversationContentField->columnName;
                $parameters[$aiConversationContentField->columnName] = $this->buildMarkerValueOfContentField($aiConversationContentField, $markerText);
            }
            $this->getConnection()->executeStatement(
                'UPDATE ' . $this->quote($tableName) . ' SET ' . implode(', ', $assignments) . ' WHERE ' . $this->quote('id') . ' = :rowId',
                $parameters
            );
        }
    }

    /** The marker as the column holds it: the text, or a JSON document with the marker as content at several depths */
    protected function buildMarkerValueOfContentField(AIConversationContentField $aiConversationContentField, string $markerText): string
    {
        if (!$aiConversationContentField->isJsonDocument) {
            return $markerText;
        }
        return (string)json_encode([
            'text' => $markerText,
            'arguments' => ['query' => $markerText, 'items' => [$markerText]],
            'result' => $markerText,
        ]);
    }

    /**
     * The seeded row of a table: inserted once with the conversation in every column naming a conversation, a source
     * message of the conversation for a memory, and a value for each NOT NULL column without default (a NOT NULL
     * foreign key gets a seeded row of its table first).
     */
    protected function ensureSeededRowOfTable(string $tableName, AIConversation $conversation): int
    {
        $rowId = static::SEEDED_ROW_ID_BASE + (int)(crc32($tableName) % 100000);
        if ($this->getConnection()->fetchOne('SELECT 1 FROM ' . $this->quote($tableName) . ' WHERE ' . $this->quote('id') . ' = ?', [$rowId]) !== false) {
            return $rowId;
        }
        $schemaManager = $this->getConnection()->createSchemaManager();
        $foreignTableNamesByColumn = [];
        foreach ($schemaManager->listTableForeignKeys($tableName) as $foreignKey) {
            foreach ($foreignKey->getLocalColumns() as $localColumnName) {
                $foreignTableNamesByColumn[strtolower(trim($localColumnName, '"`'))] = trim($foreignKey->getForeignTableName(), '"`');
            }
        }
        $columnValues = ['id' => $rowId];
        foreach ($schemaManager->listTableColumns($tableName) as $column) {
            $columnName = trim($column->getName(), '"`');
            if ($columnName === 'id') {
                continue;
            }
            if (str_ends_with(strtolower($columnName), 'conversationid') && $columnName !== 'supervisedConversationId') {
                $columnValues[$columnName] = (int)$conversation->id;
                continue;
            }
            if ($columnName === 'sourceMessageId' || $columnName === 'toolCallMessageId') {
                $columnValues[$columnName] = $this->ensureSeededRowOfTable(DBAIConversationMessageModel::getTableName(), $conversation);
                continue;
            }
            if ($columnName === 'accountId' && isset($conversation->accountId)) {
                $columnValues[$columnName] = (int)$conversation->accountId;
                continue;
            }
            if ($columnName === 'agentSpaceId' && isset($conversation->agentSpaceId)) {
                $columnValues[$columnName] = (int)$conversation->agentSpaceId;
                continue;
            }
            if (!$column->getNotnull() || $column->getDefault() !== null || $column->getAutoincrement()) {
                continue;
            }
            $foreignTableName = $foreignTableNamesByColumn[strtolower($columnName)] ?? null;
            if ($foreignTableName !== null && $foreignTableName !== $tableName) {
                $columnValues[$columnName] = $this->ensureSeededRowOfTable($foreignTableName, $conversation);
                continue;
            }
            $columnValues[$columnName] = $this->buildRequiredColumnValue($columnName, $column->getType()::class);
        }
        $quotedColumnNames = [];
        foreach (array_keys($columnValues) as $columnName) {
            $quotedColumnNames[] = $this->quote((string)$columnName);
        }
        $this->getConnection()->executeStatement(
            'INSERT INTO ' . $this->quote($tableName) . ' (' . implode(', ', $quotedColumnNames) . ') VALUES ('
            . implode(', ', array_fill(0, count($columnValues), '?')) . ')',
            array_values($columnValues)
        );
        return $rowId;
    }

    /** A value of a NOT NULL column without default, by its type */
    protected function buildRequiredColumnValue(string $columnName, string $columnTypeClassName): mixed
    {
        return match (true) {
            str_contains($columnTypeClassName, 'Integer'), str_contains($columnTypeClassName, 'BigInt'), str_contains($columnTypeClassName, 'SmallInt') => 0,
            str_contains($columnTypeClassName, 'Boolean') => 0,
            str_contains($columnTypeClassName, 'Float'), str_contains($columnTypeClassName, 'Decimal') => 0,
            str_contains($columnTypeClassName, 'Json') => '{}',
            str_contains($columnTypeClassName, 'Date') => '2026-12-27 10:00:00',
            default => 'x',
        };
    }

    /**
     * @return string[] The tables searched for the marker: every table of a content column, the trace events, the
     *      message embeddings and the application's tables
     */
    protected function getSearchedTableNames(): array
    {
        $tableNames = [DBAIConversationTraceEventModel::getTableName(), DBAIConversationMessageEmbeddingModel::getTableName()];
        foreach (AIConversationContentFields::getContentFieldDefinitions()->getElements() as $aiConversationContentField) {
            $tableNames[] = $aiConversationContentField->getTableName();
        }
        return array_values(array_unique([...$tableNames, ...$this->getApplicationTableNamesHoldingConversationContent()]));
    }

    /**
     * @return string[] `<table>.<column>` of every value that holds `$searchedText` in the searched tables
     */
    protected function findColumnsHoldingText(string $searchedText): array
    {
        $holdingColumns = [];
        foreach ($this->getSearchedTableNames() as $tableName) {
            if (!$this->doesTableExist($tableName)) {
                continue;
            }
            foreach ($this->getConnection()->fetchAllAssociative('SELECT * FROM ' . $this->quote($tableName)) as $storedRow) {
                foreach ($storedRow as $columnName => $storedValue) {
                    if (is_string($storedValue) && str_contains($storedValue, $searchedText)) {
                        $holdingColumns[] = $tableName . '.' . $columnName;
                    }
                }
            }
        }
        return array_values(array_unique($holdingColumns));
    }

    /** Whether the table exists (compared without quotes and case: PostgreSQL keeps mixed-case names quoted) */
    protected function doesTableExist(string $tableName): bool
    {
        foreach ($this->getConnection()->createSchemaManager()->listTableNames() as $existingTableName) {
            if (strtolower(trim((string)$existingTableName, '"`')) === strtolower($tableName)) {
                return true;
            }
        }
        return false;
    }

    protected function quote(string $identifier): string
    {
        return EntityManagerFactory::getDialect()->quote($identifier);
    }

    protected function getConnection(): Connection
    {
        return EntityManagerFactory::getInstance()->getConnection();
    }
}
