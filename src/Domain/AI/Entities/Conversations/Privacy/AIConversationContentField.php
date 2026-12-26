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

    /**
     * @var string[] The keys of a JSON document that stay plain (with their whole value) beside
     *      {@see AIConversationContentFields::GLOBAL_CONTROL_KEYS}; they count at the top of the document and inside
     *      {@see $structuralKeys} only, never below a content key
     */
    public array $controlKeys = [];

    /**
     * @var string[] Keys whose value is a container walked by the same rule as the top (its control keys stay plain, its
     *      other keys are content): the structure the package reads by path (e.g. a sub-agent record and its runs)
     */
    public array $structuralKeys = [];

    /**
     * @var string[] Dotted paths that stay plain below a content key (`arguments.skill_names`; `*` = any key or list
     *      position), for the few values a statement reads by path inside content
     */
    public array $controlPaths = [];

    /**
     * @param string[] $controlKeys
     * @param string[] $structuralKeys
     * @param string[] $controlPaths
     */
    public static function create(
        string $name,
        string $modelClassName,
        string $columnName,
        ?string $conversationIdColumnName,
        bool $isJsonDocument = false,
        array $controlKeys = [],
        array $structuralKeys = [],
        array $controlPaths = []
    ): static {
        $aiConversationContentField = new static();
        $aiConversationContentField->name = $name;
        $aiConversationContentField->modelClassName = $modelClassName;
        $aiConversationContentField->columnName = $columnName;
        $aiConversationContentField->conversationIdColumnName = $conversationIdColumnName;
        $aiConversationContentField->isJsonDocument = $isJsonDocument;
        $aiConversationContentField->controlKeys = $controlKeys;
        $aiConversationContentField->structuralKeys = $structuralKeys;
        $aiConversationContentField->controlPaths = $controlPaths;
        return $aiConversationContentField;
    }

    /** The table of the column */
    public function getTableName(): string
    {
        return ($this->modelClassName)::getTableName();
    }

    /** Whether a dotted path (`arguments.skill_names`, list positions as numbers) is one of {@see $controlPaths} */
    public function isControlPath(string $documentPath): bool
    {
        foreach ($this->controlPaths as $controlPath) {
            $pattern = '/^' . str_replace('\\*', '[^.]+', preg_quote($controlPath, '/')) . '$/';
            if (preg_match($pattern, $documentPath) === 1) {
                return true;
            }
        }
        return false;
    }

    public function uniqueKey(): string
    {
        return static::uniqueKeyStatic($this->name);
    }
}
