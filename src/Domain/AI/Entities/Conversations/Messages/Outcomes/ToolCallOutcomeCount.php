<?php

declare(strict_types=1);

namespace DDD\Domain\AI\Entities\Conversations\Messages\Outcomes;

use DDD\Domain\Base\Entities\ValueObject;

/**
 * One count of a tool call's outcome: a unit key of the tool's package (`files`, `images`, `records`) and its value
 * ({@see ToolCallOutcome::$counts}).
 *
 * @phpstan-consistent-constructor
 */
class ToolCallOutcomeCount extends ValueObject
{
    /** The text key of the unit (`files`); the view says "2 Dateien" with the host's text of the key */
    public string $unitKey = '';

    public int $value = 0;

    public static function of(string $unitKey, int $value): static
    {
        $toolCallOutcomeCount = new static();
        $toolCallOutcomeCount->unitKey = (string)ToolCallOutcomeText::normalizeKey($unitKey);
        $toolCallOutcomeCount->value = $value;
        return $toolCallOutcomeCount;
    }
}
