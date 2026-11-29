<?php

declare(strict_types=1);

namespace DDD\Domain\AI\Entities\Conversations\Messages;

use DDD\Domain\Base\Entities\ValueObject;

/**
 * The records ONE tool call created, changed or deleted, each with its fields before and after the call
 * ({@see ToolCallRecordChange}). Stored on {@see ToolCall::$recordChanges} (inside the message's `toolCall` JSON
 * column) and shown on the trace step of the call, where the changes pane renders it as before → after.
 *
 * Captured only while a WRITE or DELETE tool runs ({@see
 * \DDD\Domain\AI\Repo\DB\Conversations\RecordChanges\AgentToolCallRecordChangeCapture}). Capped: at most
 * {@see MAX_RECORDS} records, the rest count in {@see $omittedRecordCount}.
 *
 * @phpstan-consistent-constructor
 */
class ToolCallRecordChanges extends ValueObject
{
    /** The most records kept per call. */
    public const int MAX_RECORDS = 10;

    /** @var ToolCallRecordChange[] The changed records in the order the call first wrote them, at most {@see MAX_RECORDS} */
    public array $recordChanges = [];

    /** How many changed records were left out beyond {@see MAX_RECORDS}. */
    public int $omittedRecordCount = 0;

    /**
     * The change already kept for the record of $tableName and $recordId; null when the call did not write it yet.
     *
     * @param string $tableName
     * @param int|null $recordId
     * @return ToolCallRecordChange|null
     */
    public function findRecordChange(string $tableName, ?int $recordId): ?ToolCallRecordChange
    {
        if ($recordId === null) {
            return null;
        }
        foreach ($this->recordChanges as $toolCallRecordChange) {
            if ($toolCallRecordChange->tableName === $tableName && $toolCallRecordChange->recordId === $recordId) {
                return $toolCallRecordChange;
            }
        }
        return null;
    }

    /**
     * Keeps a new record change; false when the cap is reached (counted as omitted).
     *
     * @param ToolCallRecordChange $toolCallRecordChange
     * @return bool
     */
    public function addRecordChange(ToolCallRecordChange $toolCallRecordChange): bool
    {
        if (count($this->recordChanges) >= self::MAX_RECORDS) {
            $this->omittedRecordCount++;
            return false;
        }
        $this->recordChanges[] = $toolCallRecordChange;
        return true;
    }

    /** True when the cap was reached: a further record is only counted. */
    public function isFull(): bool
    {
        return count($this->recordChanges) >= self::MAX_RECORDS;
    }

    /**
     * The changes without records that kept no field (an upsert that wrote the stored values again).
     *
     * @return static|null Null when nothing changed
     */
    public function withoutUnchangedRecords(): ?static
    {
        $changedRecords = array_values(array_filter(
            $this->recordChanges,
            static fn (ToolCallRecordChange $toolCallRecordChange): bool => $toolCallRecordChange->fieldChanges !== []
                || $toolCallRecordChange->omittedFieldCount > 0
                || $toolCallRecordChange->operation !== ToolCallRecordChange::OPERATION_CHANGED
        ));
        if ($changedRecords === [] && $this->omittedRecordCount === 0) {
            return null;
        }
        $toolCallRecordChanges = new static();
        $toolCallRecordChanges->recordChanges = $changedRecords;
        $toolCallRecordChanges->omittedRecordCount = $this->omittedRecordCount;
        return $toolCallRecordChanges;
    }
}
