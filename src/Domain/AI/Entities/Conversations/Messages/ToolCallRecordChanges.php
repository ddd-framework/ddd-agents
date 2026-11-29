<?php

declare(strict_types=1);

namespace DDD\Domain\AI\Entities\Conversations\Messages;

use DDD\Domain\Base\Entities\ObjectSet;

/**
 * The records ONE tool call created, changed or deleted, each with its fields before and after the call
 * ({@see ToolCallRecordChange}). Stored on {@see ToolCall::$recordChanges} (inside the message's `toolCall` JSON
 * column) and shown on the trace step of the call, where the changes pane renders it as before → after.
 *
 * Captured only while a WRITE or DELETE tool runs ({@see
 * \DDD\Domain\AI\Repo\DB\Conversations\RecordChanges\AgentToolCallRecordChangeCapture}). Capped: at most
 * {@see MAX_RECORDS} records, the rest count in {@see $omittedRecordCount}. The elements are the changed records in
 * the order the call first wrote them.
 *
 * @property ToolCallRecordChange[] $elements
 * @method ToolCallRecordChange[] getElements()
 * @method ToolCallRecordChange|null first()
 * @method ToolCallRecordChange|null getByUniqueKey(string $uniqueKey)
 *
 * @phpstan-consistent-constructor
 */
class ToolCallRecordChanges extends ObjectSet
{
    /** The most records kept per call. */
    public const int MAX_RECORDS = 10;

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
        foreach ($this->getElements() as $toolCallRecordChange) {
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
        if ($this->count() >= self::MAX_RECORDS) {
            $this->omittedRecordCount++;
            return false;
        }
        $this->add($toolCallRecordChange);
        return true;
    }

    /** True when the cap was reached: a further record is only counted. */
    public function isFull(): bool
    {
        return $this->count() >= self::MAX_RECORDS;
    }

    /**
     * The changes without records that kept no field (an upsert that wrote the stored values again).
     *
     * @return static|null Null when nothing changed
     */
    public function withoutUnchangedRecords(): ?static
    {
        $toolCallRecordChanges = new static();
        $toolCallRecordChanges->omittedRecordCount = $this->omittedRecordCount;
        foreach ($this->getElements() as $toolCallRecordChange) {
            if (
                $toolCallRecordChange->hasFieldChanges()
                || $toolCallRecordChange->omittedFieldCount > 0
                || $toolCallRecordChange->operation !== ToolCallRecordChange::OPERATION_CHANGED
            ) {
                $toolCallRecordChanges->add($toolCallRecordChange);
            }
        }
        if ($toolCallRecordChanges->isEmpty() && $this->omittedRecordCount === 0) {
            return null;
        }
        return $toolCallRecordChanges;
    }
}
