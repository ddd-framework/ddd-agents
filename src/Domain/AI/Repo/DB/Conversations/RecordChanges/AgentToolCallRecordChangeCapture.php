<?php

declare(strict_types=1);

namespace DDD\Domain\AI\Repo\DB\Conversations\RecordChanges;

use DDD\Domain\AI\Repo\DB\Conversations\WriteToolCalls\DBAgentWriteToolCallModel;
use DateTimeInterface;
use DDD\Domain\AI\Entities\Conversations\Messages\ToolCallFieldChange;
use DDD\Domain\AI\Entities\Conversations\Messages\ToolCallRecordChange;
use DDD\Domain\AI\Entities\Conversations\Messages\ToolCallRecordChanges;
use DDD\Domain\AI\Repo\DB\Conversations\DBAIConversationModel;
use DDD\Domain\AI\Repo\DB\Conversations\Messages\DBAIConversationMessageModel;
use DDD\Domain\AI\Repo\DB\Conversations\Messages\Embeddings\DBAIConversationMessageEmbeddingModel;
use DDD\Domain\AI\Repo\DB\Conversations\TraceEvents\DBAIConversationTraceEventModel;
use DDD\Domain\AI\Repo\DB\Conversations\TurnEvents\DBAIConversationTurnEventModel;
use DDD\Domain\AI\Repo\DB\Conversations\TurnEvents\DBAIConversationTurnEventSnapshotModel;
use DDD\Domain\AI\Repo\DB\UsageLogs\DBAIUsageLogModel;
use DDD\Domain\Base\Repo\DB\Dialect\SqlDialect;
use DDD\Domain\Base\Repo\DB\Doctrine\Audit\DatabaseConditionValue;
use DDD\Domain\Base\Repo\DB\Doctrine\Audit\DatabaseWriteStatement;
use DDD\Domain\Base\Repo\DB\Doctrine\Audit\DatabaseWriteStatementShape;
use DDD\Domain\Base\Repo\DB\Doctrine\Audit\DatabaseWrittenRow;
use DDD\Domain\Base\Repo\DB\Doctrine\EntityManagerFactory;
use DDD\Domain\Common\Repo\DB\CacheScopes\Invalidations\DBCacheScopeInvalidationModel;
use DDD\Infrastructure\Libs\Config;
use DDD\Infrastructure\Services\DDDService;
use Doctrine\DBAL\Configuration;
use Doctrine\DBAL\Connection;
use Doctrine\DBAL\Logging\LoggerChain;
use Doctrine\DBAL\Logging\SQLLogger;
use Throwable;

/**
 * Captures the records ONE tool call creates, changes or deletes, with each field's value before and after the call,
 * where the values arise: at the call's own write statements. Installed as an SQL logger on the default connection
 * while a WRITE or DELETE tool runs ({@see \DDD\Domain\AI\Services\Conversations\Agent\AgentToolCallExecutionService}),
 * chained after a logger already configured (the statement audit of a recorded run keeps working), removed right
 * after the call.
 *
 * For every INSERT / UPDATE / DELETE of one row by id it reads the stored row once, right before the statement runs
 * (`SELECT <written columns> FROM <table> WHERE id = ?`, on the same connection and transaction), and keeps the fields
 * whose value changes ({@see ToolCallRecordChanges}). Not captured: statements that write rows without naming the id
 * (a bulk UPDATE by another column), values computed by an SQL expression, the agent's own bookkeeping tables
 * ({@see BOOKKEEPING_MODEL_CLASSES}), the application's tables written alongside every call
 * (`AI.toolCallRecordChanges.bookkeepingTables`, {@see findConfiguredBookkeepingTableNames()}) and the change-history
 * columns ({@see SKIPPED_COLUMN_NAMES}).
 *
 * Fail-safe: a statement it cannot read never reaches the write — the failure is logged once and counted in
 * {@see $captureFailureCount}. Pair it in try/finally: `$capture = AgentToolCallRecordChangeCapture::start(); try { … }
 * finally { $recordChanges = $capture->stop(); }`.
 */
class AgentToolCallRecordChangeCapture implements SQLLogger
{
    /** @var string[] The DB models whose rows are the agent's own bookkeeping of a call, never a change the call made */
    public const array BOOKKEEPING_MODEL_CLASSES = [
        DBAIConversationModel::class,
        DBAIConversationMessageModel::class,
        DBAIConversationMessageEmbeddingModel::class,
        DBAIConversationTurnEventModel::class,
        DBAIConversationTurnEventSnapshotModel::class,
        DBAIConversationTraceEventModel::class,
        DBAIUsageLogModel::class,
        DBCacheScopeInvalidationModel::class,
        DBAgentWriteToolCallModel::class,
    ];

    /** @var string[] Columns that change on every write (the row key and the change history) and are never listed */
    public const array SKIPPED_COLUMN_NAMES = ['id', 'created', 'updated', 'createdById', 'updatedById', 'changedById'];

    /** The captured changes so far. */
    public ToolCallRecordChanges $toolCallRecordChanges;

    /** How many statements could not be read (never thrown into the write). */
    public int $captureFailureCount = 0;

    /** True while the capture reads a stored row: its own SELECT is not captured again. */
    protected bool $isReadingStoredRow = false;

    /** @var array<string, true> Lower-case table names of {@see BOOKKEEPING_MODEL_CLASSES} */
    protected array $bookkeepingTableNames = [];

    protected ?Configuration $configuration = null;

    protected ?SQLLogger $previousLogger = null;

    public function __construct(
        protected Connection $connection,
        protected SqlDialect $sqlDialect
    ) {
        $this->toolCallRecordChanges = new ToolCallRecordChanges();
        $this->collectBookkeepingTableNames();
    }

    /**
     * Fills {@see $bookkeepingTableNames} from {@see BOOKKEEPING_MODEL_CLASSES} and the application's configured tables.
     * A model class that does not exist (a dependency installed without its generated models) is skipped: its table is
     * then captured like any other, the tool call itself is never refused.
     */
    protected function collectBookkeepingTableNames(): void
    {
        foreach (static::BOOKKEEPING_MODEL_CLASSES as $bookkeepingModelClass) {
            if (!class_exists($bookkeepingModelClass)) {
                continue;
            }
            $tableName = $bookkeepingModelClass::getTableName();
            if ($tableName !== null && $tableName !== '') {
                $this->bookkeepingTableNames[strtolower($tableName)] = true;
            }
        }
        foreach (static::findConfiguredBookkeepingTableNames() as $tableName) {
            $this->bookkeepingTableNames[strtolower($tableName)] = true;
        }
    }

    /**
     * The application's tables written alongside every tool call (`AI.toolCallRecordChanges.bookkeepingTables`, an
     * audit log of the calls): never a change the call made.
     *
     * @return string[]
     */
    public static function findConfiguredBookkeepingTableNames(): array
    {
        $recordChangesConfiguration = Config::get('AI.toolCallRecordChanges');
        $bookkeepingTables = is_array($recordChangesConfiguration) ? ($recordChangesConfiguration['bookkeepingTables'] ?? []) : [];
        return array_values(array_filter(is_array($bookkeepingTables) ? $bookkeepingTables : [], static fn (mixed $tableName): bool => is_string($tableName) && $tableName !== ''));
    }

    /**
     * Installs a capture on the default connection.
     *
     * @return static
     */
    public static function start(): static
    {
        $connection = EntityManagerFactory::getInstance()->getConnection();
        $agentToolCallRecordChangeCapture = new static($connection, EntityManagerFactory::getDialect());
        $agentToolCallRecordChangeCapture->install();
        return $agentToolCallRecordChangeCapture;
    }

    protected function install(): void
    {
        $this->configuration = $this->connection->getConfiguration();
        $this->previousLogger = $this->configuration->getSQLLogger();
        $this->configuration->setSQLLogger($this->previousLogger !== null ? new LoggerChain([$this->previousLogger, $this]) : $this);
    }

    /**
     * Removes the capture and puts the previous logger back.
     *
     * @return ToolCallRecordChanges|null The changes the call made; null when it changed nothing the capture could read
     */
    public function stop(): ?ToolCallRecordChanges
    {
        $this->configuration?->setSQLLogger($this->previousLogger);
        $this->configuration = null;
        return $this->toolCallRecordChanges->withoutUnchangedRecords();
    }

    /**
     * @param string $sql
     * @param array<int|string, mixed>|null $params
     * @param array<int|string, mixed>|null $types
     * @return void
     */
    public function startQuery($sql, ?array $params = null, ?array $types = null): void
    {
        if ($this->isReadingStoredRow) {
            return;
        }
        try {
            $this->captureStatement((string)$sql, $params ?? []);
        } catch (Throwable $captureFailure) {
            $this->captureFailureCount++;
            if ($this->captureFailureCount === 1) {
                // the capture is an addition to the trace, never a reason to lose the write
                DDDService::instance()->getLogger()->warning('[AgentToolCallRecordChangeCapture] a write statement could not be read', [
                    'reason' => $captureFailure::class . ': ' . mb_substr($captureFailure->getMessage(), 0, 200),
                ]);
            }
        }
    }

    public function stopQuery(): void
    {
    }

    /**
     * Keeps the changes of one statement that writes one or more rows by id.
     *
     * @param string $sql
     * @param array<int|string, mixed> $parameters
     * @return void
     */
    public function captureStatement(string $sql, array $parameters): void
    {
        $writeKind = DatabaseWriteStatement::detectWriteKind($sql);
        if (!in_array($writeKind, [DatabaseWriteStatement::KIND_INSERT, DatabaseWriteStatement::KIND_REPLACE, DatabaseWriteStatement::KIND_UPDATE, DatabaseWriteStatement::KIND_DELETE], true)) {
            return;
        }
        $agentToolCallWriteStatement = AgentToolCallWriteStatement::fromIssuedStatement($writeKind, $sql, $parameters, $this->sqlDialect);
        $databaseWriteStatementShape = $agentToolCallWriteStatement->buildBoundShape();
        if ($databaseWriteStatementShape === null || $databaseWriteStatementShape->table === null || isset($this->bookkeepingTableNames[strtolower($databaseWriteStatementShape->table)])) {
            return;
        }
        $tableName = $databaseWriteStatementShape->table;
        if ($databaseWriteStatementShape->layout === DatabaseWriteStatementShape::LAYOUT_ROWS) {
            /** @var DatabaseWrittenRow $databaseWrittenRow */
            foreach ($databaseWriteStatementShape->rows->getElements() as $databaseWrittenRow) {
                $writtenValues = $databaseWrittenRow->toArray();
                $recordId = static::readRecordId($writtenValues['id'] ?? null);
                $storedRow = $recordId !== null && $this->canKeepRecord($tableName, $recordId) ? $this->readStoredRow($tableName, array_keys($writtenValues), $recordId) : null;
                $operation = $storedRow === null ? ToolCallRecordChange::OPERATION_CREATED : ToolCallRecordChange::OPERATION_CHANGED;
                $this->keepRecordChange($operation, $tableName, $recordId, $storedRow, $writtenValues);
            }
            return;
        }
        $recordId = static::findRecordIdOfCondition($databaseWriteStatementShape);
        if ($recordId === null || !$this->canKeepRecord($tableName, $recordId)) {
            if ($recordId !== null) {
                $this->toolCallRecordChanges->omittedRecordCount++;
            }
            return;
        }
        if ($databaseWriteStatementShape->layout === DatabaseWriteStatementShape::LAYOUT_ASSIGNMENTS) {
            $writtenValues = (array)($databaseWriteStatementShape->toArray()['set'] ?? []);
            $storedRow = $this->readStoredRow($tableName, array_keys($writtenValues), $recordId);
            if ($storedRow !== null) {
                $this->keepRecordChange(ToolCallRecordChange::OPERATION_CHANGED, $tableName, $recordId, $storedRow, $writtenValues);
            }
            return;
        }
        if ($databaseWriteStatementShape->layout === DatabaseWriteStatementShape::LAYOUT_CONDITION) {
            $storedRow = $this->readStoredRow($tableName, null, $recordId);
            if ($storedRow !== null) {
                $this->keepRecordChange(ToolCallRecordChange::OPERATION_DELETED, $tableName, $recordId, $storedRow, []);
            }
        }
    }

    /** True when the record is kept already or there is room for one more. */
    protected function canKeepRecord(string $tableName, int $recordId): bool
    {
        return $this->toolCallRecordChanges->findRecordChange($tableName, $recordId) !== null || !$this->toolCallRecordChanges->isFull();
    }

    /**
     * Merges the fields of one written row into its record change.
     *
     * @param string $operation
     * @param string $tableName
     * @param int|null $recordId
     * @param array<string, mixed>|null $storedRow The row before the statement; null when it did not exist
     * @param array<string, mixed> $writtenValues Column → bound value (`SQL:<expression>` for an expression)
     * @return void
     */
    protected function keepRecordChange(string $operation, string $tableName, ?int $recordId, ?array $storedRow, array $writtenValues): void
    {
        $toolCallRecordChange = $this->toolCallRecordChanges->findRecordChange($tableName, $recordId);
        if ($toolCallRecordChange === null) {
            $toolCallRecordChange = ToolCallRecordChange::forRecord($operation, $tableName, $recordId);
            if (!$this->toolCallRecordChanges->addRecordChange($toolCallRecordChange)) {
                return;
            }
        } elseif ($operation === ToolCallRecordChange::OPERATION_DELETED) {
            $toolCallRecordChange->operation = ToolCallRecordChange::OPERATION_DELETED;
        }
        if ($operation === ToolCallRecordChange::OPERATION_DELETED) {
            foreach ($storedRow ?? [] as $columnName => $storedValue) {
                if ($storedValue === null || in_array((string)$columnName, static::SKIPPED_COLUMN_NAMES, true)) {
                    continue;
                }
                $toolCallRecordChange->addFieldChange(ToolCallFieldChange::of((string)$columnName, static::renderValue($storedValue), null));
            }
            return;
        }
        foreach ($writtenValues as $columnName => $writtenValue) {
            $columnName = (string)$columnName;
            if (in_array($columnName, static::SKIPPED_COLUMN_NAMES, true) || static::isExpression($writtenValue)) {
                continue;
            }
            $storedValue = $storedRow !== null && array_key_exists($columnName, $storedRow) ? $storedRow[$columnName] : null;
            if ($storedRow !== null && static::isSameValue($storedValue, $writtenValue)) {
                continue;
            }
            if ($storedRow === null && $writtenValue === null) {
                continue;
            }
            $toolCallRecordChange->addFieldChange(ToolCallFieldChange::of(
                $columnName,
                static::renderValue($storedValue),
                is_bool($storedValue) ? static::renderValue(static::readBoolean($writtenValue)) : static::renderValue($writtenValue)
            ));
        }
    }

    /**
     * The stored row of one record, read right before a statement writes it; null when the row does not exist.
     *
     * @param string $tableName
     * @param string[]|null $columnNames The columns to read; null reads all of them
     * @param int $recordId
     * @return array<string, mixed>|null
     */
    protected function readStoredRow(string $tableName, ?array $columnNames, int $recordId): ?array
    {
        $selectedColumns = '*';
        if ($columnNames !== null) {
            $readableColumnNames = array_values(array_filter($columnNames, static fn (mixed $columnName): bool => is_string($columnName) && preg_match('/^\w+$/', $columnName) === 1));
            if ($readableColumnNames === []) {
                return null;
            }
            $selectedColumns = implode(', ', array_map(fn (string $columnName): string => $this->connection->quoteIdentifier($columnName), $readableColumnNames));
        }
        $this->isReadingStoredRow = true;
        try {
            $storedRow = $this->connection->fetchAssociative(
                'SELECT ' . $selectedColumns . ' FROM ' . $this->connection->quoteIdentifier($tableName) . ' WHERE ' . $this->connection->quoteIdentifier('id') . ' = ?',
                [$recordId]
            );
        } finally {
            $this->isReadingStoredRow = false;
        }
        return $storedRow === false ? null : $storedRow;
    }

    /**
     * The id an UPDATE or DELETE names in its condition (`id = ?`); null when it names none or a list.
     *
     * @param DatabaseWriteStatementShape $databaseWriteStatementShape
     * @return int|null
     */
    public static function findRecordIdOfCondition(DatabaseWriteStatementShape $databaseWriteStatementShape): ?int
    {
        /** @var DatabaseConditionValue $databaseConditionValue */
        foreach ($databaseWriteStatementShape->conditionValues->getElements() as $databaseConditionValue) {
            if ($databaseConditionValue->column === 'id') {
                return static::readRecordId($databaseConditionValue->value);
            }
        }
        return null;
    }

    /** A bound id as an integer; null for anything else. */
    public static function readRecordId(mixed $value): ?int
    {
        if (is_int($value)) {
            return $value;
        }
        if (is_string($value) && preg_match('/^\d+$/', $value) === 1) {
            return (int)$value;
        }
        return null;
    }

    /** True for a value the parser read as an SQL expression (`SQL:<expression>`), whose result is not known here. */
    public static function isExpression(mixed $writtenValue): bool
    {
        return is_string($writtenValue) && str_starts_with($writtenValue, 'SQL:');
    }

    /**
     * A stored or written value as text.
     *
     * @param mixed $value
     * @return string|null
     */
    public static function renderValue(mixed $value): ?string
    {
        return match (true) {
            $value === null => null,
            is_bool($value) => $value ? 'true' : 'false',
            is_int($value), is_float($value) => (string)$value,
            is_string($value) => static::renderJsonDocumentWithoutClassNames($value) ?? $value,
            $value instanceof DateTimeInterface => $value->format('Y-m-d H:i:s'),
            default => (string)json_encode($value, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_PARTIAL_OUTPUT_ON_ERROR),
        };
    }

    /**
     * A stored JSON document (a value object column) without the serializer's class names (`objectType`), which say
     * nothing to the reader of a change; null for text that is no JSON object or list.
     *
     * @param string $text
     * @return string|null
     */
    public static function renderJsonDocumentWithoutClassNames(string $text): ?string
    {
        $trimmedText = ltrim($text);
        if ($trimmedText === '' || ($trimmedText[0] !== '{' && $trimmedText[0] !== '[') || !str_contains($trimmedText, '"objectType"')) {
            return null;
        }
        $decodedDocument = json_decode($trimmedText, true);
        if (!is_array($decodedDocument)) {
            return null;
        }
        return (string)json_encode(static::removeClassNames($decodedDocument), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_PARTIAL_OUTPUT_ON_ERROR);
    }

    /**
     * @param array<int|string, mixed> $document
     * @return array<int|string, mixed>
     */
    protected static function removeClassNames(array $document): array
    {
        unset($document['objectType']);
        foreach ($document as $documentKey => $documentValue) {
            if (is_array($documentValue)) {
                $document[$documentKey] = static::removeClassNames($documentValue);
            }
        }
        return $document;
    }

    /** A written value of a boolean column (bound as 0/1, `t`/`f` or `true`/`false`) as a boolean; null stays null. */
    public static function readBoolean(mixed $writtenValue): ?bool
    {
        if ($writtenValue === null || is_bool($writtenValue)) {
            return $writtenValue;
        }
        return in_array(strtolower((string)$writtenValue), ['1', 't', 'true', 'y', 'yes'], true);
    }

    /**
     * Whether a write leaves the stored value as it is: the same text, the same number, the same boolean, the same
     * JSON document (key order and spacing aside) or the same moment.
     *
     * @param mixed $storedValue
     * @param mixed $writtenValue
     * @return bool
     */
    public static function isSameValue(mixed $storedValue, mixed $writtenValue): bool
    {
        if ($storedValue === null || $writtenValue === null) {
            return $storedValue === null && $writtenValue === null;
        }
        if (is_bool($storedValue)) {
            return $storedValue === static::readBoolean($writtenValue);
        }
        $storedText = (string)static::renderValue($storedValue);
        $writtenText = (string)static::renderValue($writtenValue);
        if ($storedText === $writtenText) {
            return true;
        }
        if (is_numeric($storedText) && is_numeric($writtenText)) {
            return (float)$storedText === (float)$writtenText;
        }
        $storedDocument = static::decodeJsonDocument($storedText);
        $writtenDocument = static::decodeJsonDocument($writtenText);
        if ($storedDocument !== null && $writtenDocument !== null) {
            return $storedDocument === $writtenDocument;
        }
        $momentPattern = '/^\d{4}-\d{2}-\d{2}[ T]\d{2}:\d{2}/';
        if (preg_match($momentPattern, $storedText) === 1 && preg_match($momentPattern, $writtenText) === 1) {
            $storedTimestamp = strtotime($storedText);
            $writtenTimestamp = strtotime($writtenText);
            return $storedTimestamp !== false && $storedTimestamp === $writtenTimestamp;
        }
        return false;
    }

    /**
     * A JSON object or list with its object keys sorted; null for text that is no JSON object or list.
     *
     * @param string $text
     * @return array<int|string, mixed>|null
     */
    public static function decodeJsonDocument(string $text): ?array
    {
        $trimmedText = ltrim($text);
        if ($trimmedText === '' || ($trimmedText[0] !== '{' && $trimmedText[0] !== '[')) {
            return null;
        }
        $decodedDocument = json_decode($trimmedText, true);
        if (!is_array($decodedDocument)) {
            return null;
        }
        return static::sortKeysRecursively($decodedDocument);
    }

    /**
     * @param array<int|string, mixed> $document
     * @return array<int|string, mixed>
     */
    protected static function sortKeysRecursively(array $document): array
    {
        if (!array_is_list($document)) {
            ksort($document);
        }
        foreach ($document as $documentKey => $documentValue) {
            if (is_array($documentValue)) {
                $document[$documentKey] = static::sortKeysRecursively($documentValue);
            }
        }
        return $document;
    }
}
