<?php

declare(strict_types=1);

namespace DDD\Domain\AI\Entities\Conversations\Messages\Outcomes;

use DDD\Domain\AI\Entities\Conversations\Messages\RequestSnapshot;

/**
 * The text rules every label, value and parameter of a {@see ToolCallOutcome} passes: secrets shortened
 * ({@see RequestSnapshot::shortenSecretsInText()}), white space collapsed, cut at {@see LABEL_MAX_CHARS}; an address
 * keeps host and path, never its query or fragment ({@see shortenAddress()}).
 */
class ToolCallOutcomeText
{
    /** The longest label, value or parameter kept, in characters. */
    public const int LABEL_MAX_CHARS = 160;

    /** The longest key kept (action, unit, reason, note, phase, label keys), in characters. */
    public const int KEY_MAX_CHARS = 80;

    /** A key: lower camel case segments joined by dots, as the text keys of a package are written. */
    public const string KEY_PATTERN = '/^[A-Za-z][A-Za-z0-9_]*(\.[A-Za-z0-9_]+)*$/';

    /**
     * A shown text: secrets shortened, white space collapsed, cut with an ellipsis; null for an empty one.
     */
    public static function shorten(?string $text, int $maxChars = self::LABEL_MAX_CHARS): ?string
    {
        if ($text === null) {
            return null;
        }
        $collapsedText = trim((string)preg_replace('/\s+/u', ' ', $text));
        if ($collapsedText === '') {
            return null;
        }
        $shortenedText = RequestSnapshot::shortenSecretsInText($collapsedText);
        return mb_strlen($shortenedText) > $maxChars ? mb_substr($shortenedText, 0, $maxChars - 1) . '…' : $shortenedText;
    }

    /**
     * A key as stored: trimmed and checked against {@see KEY_PATTERN}; null for a key that does not match (the view
     * then has no text for it and shows nothing rather than a wrong text).
     */
    public static function normalizeKey(?string $key): ?string
    {
        $trimmedKey = trim((string)$key);
        if ($trimmedKey === '' || mb_strlen($trimmedKey) > self::KEY_MAX_CHARS || !preg_match(self::KEY_PATTERN, $trimmedKey)) {
            return null;
        }
        return $trimmedKey;
    }

    /**
     * An address as the view shows it: host and path, never the query, the fragment or
     * the credentials of the address; a text that is no URL is shortened like any label.
     */
    public static function shortenAddress(?string $address): ?string
    {
        $trimmedAddress = trim((string)$address);
        if ($trimmedAddress === '') {
            return null;
        }
        $addressParts = parse_url(str_contains($trimmedAddress, '://') ? $trimmedAddress : 'https://' . $trimmedAddress);
        if (!is_array($addressParts) || ($addressParts['host'] ?? '') === '') {
            return static::shorten((string)preg_replace('/[?#].*$/s', '', $trimmedAddress));
        }
        $host = mb_strtolower((string)$addressParts['host']);
        if (str_starts_with($host, 'www.')) {
            $host = mb_substr($host, 4);
        }
        $path = (string)($addressParts['path'] ?? '');
        $path = $path === '/' ? '' : rtrim($path, '/');
        return static::shorten($host . $path);
    }
}
