<?php

declare(strict_types=1);

namespace DDD\Domain\AI\Entities\Conversations\Messages;

use DDD\Domain\Base\Entities\ValueObject;
use DDD\Infrastructure\Validation\Constraints\Choice;

/**
 * One record a tool call created, changed or deleted, with the fields it changed ({@see ToolCallFieldChange}). Part
 * of {@see ToolCallRecordChanges} on {@see ToolCall::$recordChanges}.
 *
 * A record is named by its table and id. A record the call created has no id when the database assigned it (the
 * write statement does not carry it).
 *
 * @phpstan-consistent-constructor
 */
class ToolCallRecordChange extends ValueObject
{
    public const string OPERATION_CREATED = 'CREATED';
    public const string OPERATION_CHANGED = 'CHANGED';
    public const string OPERATION_DELETED = 'DELETED';

    /** The most fields kept per record; the rest count in {@see $omittedFieldCount}. */
    public const int MAX_FIELDS = 12;

    /** What the call did to the record. */
    #[Choice(choices: [self::OPERATION_CREATED, self::OPERATION_CHANGED, self::OPERATION_DELETED])]
    public string $operation = self::OPERATION_CHANGED;

    /** The table of the record (e.g. `SupportDirectives`). */
    public string $tableName = '';

    /** The id of the record; null for a created record whose id the database assigned. */
    public ?int $recordId = null;

    /** The changed fields in the order the statement wrote them, at most {@see MAX_FIELDS} */
    public ToolCallFieldChanges $fieldChanges;

    /** How many changed fields were left out beyond {@see MAX_FIELDS}. */
    public int $omittedFieldCount = 0;

    /**
     * @param string $operation
     * @param string $tableName
     * @param int|null $recordId
     * @return static
     */
    public static function forRecord(string $operation, string $tableName, ?int $recordId): static
    {
        $toolCallRecordChange = new static();
        $toolCallRecordChange->operation = $operation;
        $toolCallRecordChange->tableName = $tableName;
        $toolCallRecordChange->recordId = $recordId;
        $toolCallRecordChange->fieldChanges = new ToolCallFieldChanges();
        return $toolCallRecordChange;
    }

    /**
     * Adds or updates the change of one field. A field changed again keeps its first stored value and takes the new
     * written value; a field that ends where it started is dropped.
     *
     * @param ToolCallFieldChange $toolCallFieldChange
     * @return void
     */
    public function addFieldChange(ToolCallFieldChange $toolCallFieldChange): void
    {
        if (!isset($this->fieldChanges)) {
            $this->fieldChanges = new ToolCallFieldChanges();
        }
        $existingFieldChange = $this->fieldChanges->findByFieldName($toolCallFieldChange->fieldName);
        if ($existingFieldChange !== null) {
            $existingFieldChange->after = $toolCallFieldChange->after;
            $existingFieldChange->isCut = $existingFieldChange->isCut || $toolCallFieldChange->isCut;
            if ($existingFieldChange->before === $existingFieldChange->after && $this->operation === self::OPERATION_CHANGED) {
                $this->fieldChanges->remove($existingFieldChange);
            }
            return;
        }
        if ($this->fieldChanges->count() >= self::MAX_FIELDS) {
            $this->omittedFieldCount++;
            return;
        }
        $this->fieldChanges->add($toolCallFieldChange);
    }

    /** True when the record kept at least one changed field. */
    public function hasFieldChanges(): bool
    {
        return isset($this->fieldChanges) && $this->fieldChanges->count() > 0;
    }

    /** The key one record is merged under: table and id (a created record without id never merges). */
    public function buildRecordKey(): ?string
    {
        return $this->recordId !== null ? $this->tableName . '#' . $this->recordId : null;
    }
}
