<?php

declare(strict_types=1);

namespace DDD\Domain\AI\Entities\Conversations\Messages\Outcomes;

use DDD\Domain\Base\Entities\ValueObject;

/**
 * One readable line of what a call was asked to do ("Adresse: example.com", "Gesucht: Logo"): a label key of the
 * tool's package and a short value ({@see ToolCallOutcome::$order}). Only the fields the tool declares readable; the raw
 * arguments stay at the DEBUG level.
 *
 * @phpstan-consistent-constructor
 */
class ToolCallOutcomeFact extends ValueObject
{
    public string $labelKey = '';

    public string $value = '';

    public static function of(string $labelKey, string $value, bool $isAddress = false): static
    {
        $toolCallOutcomeFact = new static();
        $toolCallOutcomeFact->labelKey = (string)ToolCallOutcomeText::normalizeKey($labelKey);
        $toolCallOutcomeFact->value = (string)($isAddress ? ToolCallOutcomeText::shortenAddress($value) : ToolCallOutcomeText::shorten($value));
        return $toolCallOutcomeFact;
    }
}
