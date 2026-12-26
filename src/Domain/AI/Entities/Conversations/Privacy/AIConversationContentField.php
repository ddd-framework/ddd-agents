<?php

declare(strict_types=1);

namespace DDD\Domain\AI\Entities\Conversations\Privacy;

use DDD\Domain\Base\Entities\ValueObject;

/**
 * One column that holds content of a conversation ({@see AIConversationContentFields}): where it is (the model's table,
 * the column, the id column, the column naming the conversation) and how it is encoded for a private conversation —
 * a text column as one encoded text, a JSON column value by value, fail-closed, with only its control keys plain.
 */
class AIConversationContentField extends ValueObject
{
    /** @var string The stable name of the field (`<Entity>.<property>`), the additional data of the ciphertext */
    public string $name = '';

    /** @var string The Doctrine model of the table (its table name: `getTableName()`) */
    public string $modelClassName = '';

    /** @var string The column */
    public string $columnName = '';

    /** @var string The id column of the row */
    public string $idColumnName = 'id';

    /** @var string|null The column naming the conversation of the row; null = none (reached through another row) */
    public ?string $conversationIdColumnName = null;

    /** @var bool Whether the column is a JSON document (encoded value by value) rather than one text */
    public bool $isJsonDocument = false;

    /** @var string[] The keys of a JSON document that stay plain beside {@see AIConversationContentFields::GLOBAL_CONTROL_KEYS} */
    public array $controlKeys = [];

    /**
     * @param string[] $controlKeys
     */
    public static function create(
        string $name,
        string $modelClassName,
        string $columnName,
        ?string $conversationIdColumnName,
        bool $isJsonDocument = false,
        array $controlKeys = []
    ): static {
        $aiConversationContentField = new static();
        $aiConversationContentField->name = $name;
        $aiConversationContentField->modelClassName = $modelClassName;
        $aiConversationContentField->columnName = $columnName;
        $aiConversationContentField->conversationIdColumnName = $conversationIdColumnName;
        $aiConversationContentField->isJsonDocument = $isJsonDocument;
        $aiConversationContentField->controlKeys = $controlKeys;
        return $aiConversationContentField;
    }

    /** The table of the column */
    public function getTableName(): string
    {
        return ($this->modelClassName)::getTableName();
    }

    public function uniqueKey(): string
    {
        return static::uniqueKeyStatic($this->name);
    }
}
