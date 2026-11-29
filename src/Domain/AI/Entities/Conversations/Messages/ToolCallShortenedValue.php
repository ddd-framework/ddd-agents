<?php

declare(strict_types=1);

namespace DDD\Domain\AI\Entities\Conversations\Messages;

use DDD\Domain\Base\Entities\ValueObject;

/**
 * One side of a field change as it is stored ({@see ToolCallFieldChange::shortenValue()}): the kept text and whether
 * it was cut.
 *
 * @phpstan-consistent-constructor
 */
class ToolCallShortenedValue extends ValueObject
{
    /** The stored text; null when there was no value. */
    public ?string $text = null;

    /** True when the text was cut or shortened. */
    public bool $isCut = false;

    /**
     * @param string|null $text
     * @param bool $isCut
     * @return static
     */
    public static function of(?string $text, bool $isCut): static
    {
        $toolCallShortenedValue = new static();
        $toolCallShortenedValue->text = $text;
        $toolCallShortenedValue->isCut = $isCut;
        return $toolCallShortenedValue;
    }
}
