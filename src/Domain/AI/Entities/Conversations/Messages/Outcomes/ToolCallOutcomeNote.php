<?php

declare(strict_types=1);

namespace DDD\Domain\AI\Entities\Conversations\Messages\Outcomes;

use DDD\Domain\Base\Entities\ValueObject;

/**
 * A fact worth a second line under a step: a note key of the tool's package (`redirected`, `fetchedFrom`) and its
 * parameters (`{"to": "example.com/fi-fi"}`), every parameter a short text ({@see ToolCallOutcome::$notes}).
 *
 * @phpstan-consistent-constructor
 */
class ToolCallOutcomeNote extends ValueObject
{
    /** The most parameters a note keeps */
    public const int MAX_PARAMETERS = 4;

    public string $noteKey = '';

    /** @var array<string, string> The parameters of the note's text, by name */
    public array $parameters = [];

    /**
     * @param array<string, string|int|float|null> $parameters a parameter named `url`, `address` or ending in `Url`
     *        keeps host and path only
     */
    public static function of(string $noteKey, array $parameters = []): static
    {
        $toolCallOutcomeNote = new static();
        $toolCallOutcomeNote->noteKey = (string)ToolCallOutcomeText::normalizeKey($noteKey);
        foreach ($parameters as $parameterName => $parameterValue) {
            $normalizedName = ToolCallOutcomeText::normalizeKey((string)$parameterName);
            if ($normalizedName === null || $parameterValue === null || count($toolCallOutcomeNote->parameters) >= self::MAX_PARAMETERS) {
                continue;
            }
            $isAddress = in_array($normalizedName, ['url', 'address', 'to', 'from'], true) || str_ends_with($normalizedName, 'Url');
            $shownValue = $isAddress && str_contains((string)$parameterValue, '/')
                ? ToolCallOutcomeText::shortenAddress((string)$parameterValue)
                : ToolCallOutcomeText::shorten((string)$parameterValue);
            if ($shownValue !== null) {
                $toolCallOutcomeNote->parameters[$normalizedName] = $shownValue;
            }
        }
        return $toolCallOutcomeNote;
    }
}
