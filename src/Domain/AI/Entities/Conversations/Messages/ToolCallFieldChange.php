<?php

declare(strict_types=1);

namespace DDD\Domain\AI\Entities\Conversations\Messages;

use DDD\Domain\Base\Entities\ValueObject;

/**
 * One field a tool call changed on one record ({@see ToolCallRecordChange}): the column name, the stored value before
 * the call and the value the call wrote, both as text. Captured at write time ({@see
 * \DDD\Domain\AI\Repo\DB\Conversations\RecordChanges\AgentToolCallRecordChangeCapture}), so the trace shows what really
 * changed, not what the model asked for.
 *
 * A value longer than {@see VALUE_MAX_CHARS} is cut and {@see $isCut} says so. A field whose name marks a credential
 * ({@see SECRET_FIELD_NAME_PATTERN}) keeps only its first characters; any other value runs through
 * {@see RequestSnapshot::shortenSecretsInText()}.
 *
 * @phpstan-consistent-constructor
 */
class ToolCallFieldChange extends ValueObject
{
    /** The longest value kept per side, in characters. */
    public const int VALUE_MAX_CHARS = 160;

    /** A field whose name matches holds a credential: its value is shortened to {@see SECRET_VISIBLE_CHARS} characters. */
    public const string SECRET_FIELD_NAME_PATTERN = '/(password|passwd|secret|token|api_?key|access_?key|private_?key|credential|signature|salt)/i';

    /** How many leading characters of a credential stay visible. */
    public const int SECRET_VISIBLE_CHARS = 4;

    /** The column name as stored (e.g. `status`, `validUntil`). */
    public string $fieldName = '';

    /** The stored value before the call as text; null when the record did not exist yet or the column was empty. */
    public ?string $before = null;

    /** The value the call wrote as text; null when the record was deleted or the column was emptied. */
    public ?string $after = null;

    /** True when {@see $before} or {@see $after} was cut at {@see VALUE_MAX_CHARS} characters. */
    public bool $isCut = false;

    /**
     * The change of one field, with both values shortened for storage.
     *
     * @param string $fieldName
     * @param string|null $before The stored value as text
     * @param string|null $after The written value as text
     * @return static
     */
    public static function of(string $fieldName, ?string $before, ?string $after): static
    {
        $toolCallFieldChange = new static();
        $toolCallFieldChange->fieldName = $fieldName;
        $isSecret = (bool)preg_match(self::SECRET_FIELD_NAME_PATTERN, $fieldName);
        $shortenedBefore = static::shortenValue($before, $isSecret);
        $shortenedAfter = static::shortenValue($after, $isSecret);
        $toolCallFieldChange->before = $shortenedBefore->text;
        $toolCallFieldChange->after = $shortenedAfter->text;
        $toolCallFieldChange->isCut = $shortenedBefore->isCut || $shortenedAfter->isCut;
        return $toolCallFieldChange;
    }

    /**
     * A value as it is stored on the change: a credential keeps its first characters, any other value has the secrets
     * in it shortened and is cut at {@see VALUE_MAX_CHARS}.
     *
     * @param string|null $value
     * @param bool $isSecret
     * @return ToolCallShortenedValue the stored text and whether it was cut
     */
    public static function shortenValue(?string $value, bool $isSecret): ToolCallShortenedValue
    {
        if ($value === null) {
            return ToolCallShortenedValue::of(null, false);
        }
        if ($isSecret) {
            return $value === ''
                ? ToolCallShortenedValue::of('', false)
                : ToolCallShortenedValue::of(mb_substr($value, 0, self::SECRET_VISIBLE_CHARS) . '…', true);
        }
        $shortenedValue = RequestSnapshot::shortenSecretsInText($value);
        if (mb_strlen($shortenedValue) <= self::VALUE_MAX_CHARS) {
            return ToolCallShortenedValue::of($shortenedValue, false);
        }
        return ToolCallShortenedValue::of(mb_substr($shortenedValue, 0, self::VALUE_MAX_CHARS) . '…', true);
    }
}
