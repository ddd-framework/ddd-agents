<?php

declare(strict_types=1);

namespace DDD\Domain\AI\Entities\Conversations\Agent\Decisions\OwnerConsent;

use DDD\Domain\Base\Entities\ValueObject;

/**
 * One line of a consent step (its target or its consequence) as a text key: an English template with `%name%`
 * placeholders and the values that fill them (ids, names, the loaded texts of records: shown as they are).
 *
 * The decision model and the stored step read the English line ({@see render()}); the owner's screen (the
 * step-confirmation widget) translates the template as a server message key in the owner's language and fills in the
 * values. Every template is a message constant (`const string …MESSAGE… = '…'`) of a class the text export scans, so
 * the application only translates: the package lists its own templates in `i18n/server-messages.json`
 * ({@see StepTexts\OwnerConsentStepTexts}), an application keeps its templates in a class its own export scans.
 */
class OwnerConsentLine extends ValueObject
{
    /** @var string The English template, e.g. "set support ticket #%ticketId% to %status%" */
    public string $template = '';

    /** @var array<string, string> The values by placeholder name, shown as they are */
    public array $replacements = [];

    /**
     * @param string $template An English template, a message constant
     * @param array<string, string|int|float> $replacements The values by placeholder name (without the percent signs)
     * @return static
     */
    public static function of(string $template, array $replacements = []): static
    {
        $ownerConsentLine = new static();
        $ownerConsentLine->template = $template;
        $ownerConsentLine->replacements = array_map(static fn(string|int|float $value): string => (string)$value, $replacements);
        return $ownerConsentLine;
    }

    /** The English line: the template with every value in place. */
    public function render(): string
    {
        $placeholderValues = [];
        foreach ($this->replacements as $placeholderName => $value) {
            $placeholderValues['%' . $placeholderName . '%'] = $value;
        }
        return strtr($this->template, $placeholderValues);
    }

    /** The placeholder names the template uses, in order of appearance. */
    public function findPlaceholderNames(): array
    {
        preg_match_all('/%([A-Za-z][A-Za-z0-9_]*)%/', $this->template, $matches);
        return array_values(array_unique($matches[1]));
    }

    public function uniqueKey(): string
    {
        return static::uniqueKeyStatic(md5($this->template . '|' . json_encode($this->replacements)));
    }
}
