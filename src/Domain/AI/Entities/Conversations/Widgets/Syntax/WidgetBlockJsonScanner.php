<?php

declare(strict_types=1);

namespace DDD\Domain\AI\Entities\Conversations\Widgets\Syntax;

use JsonException;
use stdClass;

/**
 * Finds the first reason why the JSON of a widget block does not read as a block — the place a model needs to repair
 * it. `json_decode()` stays the judge (a block read decodes with depth 32); it says only "Syntax error", so this scanner
 * walks the JSON grammar (RFC 8259) once and stops at the first byte that breaks it. Linear in the length, no
 * recursion. Pure; reads nothing.
 */
class WidgetBlockJsonScanner
{
    /** The depth a block read decodes with (`json_decode(…, 32)` in {@see \DDD\Domain\AI\Entities\Conversations\Widgets\WidgetBlocks}). */
    public const int BLOCK_READ_DEPTH = 32;

    protected string $json = '';

    protected int $position = 0;

    protected int $length = 0;

    /**
     * The first problem of `$json` as a widget block's JSON: a syntax error with its place, else a problem of the whole
     * (no object, no string `type`, too deep); null when it reads as a block.
     */
    public static function findSyntaxErrorOfBlockJson(string $json): ?WidgetBlockJsonSyntaxError
    {
        try {
            $decodedJson = json_decode($json, false, self::BLOCK_READ_DEPTH, JSON_THROW_ON_ERROR);
        } catch (JsonException) {
            $widgetBlockJsonScanner = new static();
            return $widgetBlockJsonScanner->scanForFirstSyntaxError($json)
                ?? new WidgetBlockJsonSyntaxError(WidgetBlockJsonSyntaxError::PROBLEM_TOO_DEEP);
        }
        if (!$decodedJson instanceof stdClass) {
            return new WidgetBlockJsonSyntaxError(WidgetBlockJsonSyntaxError::PROBLEM_NOT_AN_OBJECT);
        }
        if (!is_string($decodedJson->type ?? null)) {
            return new WidgetBlockJsonSyntaxError(WidgetBlockJsonSyntaxError::PROBLEM_NO_TYPE);
        }
        return null;
    }

    /** The first syntax error of `$json`, or null when its grammar holds. */
    public function scanForFirstSyntaxError(string $json): ?WidgetBlockJsonSyntaxError
    {
        $this->json = $json;
        $this->length = strlen($json);
        $this->position = 0;
        // what the scanner waits for next, innermost container last: 'value', 'objectKeyOrEnd', 'objectKey', 'colon',
        // 'objectCommaOrEnd', 'arrayValueOrEnd', 'arrayCommaOrEnd'
        $containerStack = [];
        $expected = 'value';
        while (true) {
            $this->skipWhitespace();
            if ($expected === 'end') {
                return $this->position < $this->length ? $this->buildErrorAt(WidgetBlockJsonSyntaxError::PROBLEM_EXTRA_DATA) : null;
            }
            if ($this->position >= $this->length) {
                return $this->buildErrorAt(match ($expected) {
                    'objectKeyOrEnd', 'objectKey' => WidgetBlockJsonSyntaxError::PROBLEM_EXPECTING_PROPERTY_NAME,
                    'colon' => WidgetBlockJsonSyntaxError::PROBLEM_EXPECTING_COLON,
                    'objectCommaOrEnd', 'arrayCommaOrEnd' => WidgetBlockJsonSyntaxError::PROBLEM_EXPECTING_COMMA,
                    default => WidgetBlockJsonSyntaxError::PROBLEM_EXPECTING_VALUE,
                });
            }
            $character = $this->json[$this->position];
            switch ($expected) {
                case 'objectKeyOrEnd':
                case 'objectKey':
                    if ($character === '}' && $expected === 'objectKeyOrEnd') {
                        $this->position++;
                        array_pop($containerStack);
                        $expected = $this->findExpectedAfterValue($containerStack);
                        break;
                    }
                    if ($character !== '"') {
                        return $this->buildErrorAt(WidgetBlockJsonSyntaxError::PROBLEM_EXPECTING_PROPERTY_NAME);
                    }
                    $stringError = $this->scanString();
                    if ($stringError !== null) {
                        return $stringError;
                    }
                    $expected = 'colon';
                    break;
                case 'colon':
                    if ($character !== ':') {
                        return $this->buildErrorAt(WidgetBlockJsonSyntaxError::PROBLEM_EXPECTING_COLON);
                    }
                    $this->position++;
                    $expected = 'value';
                    break;
                case 'objectCommaOrEnd':
                case 'arrayCommaOrEnd':
                    $closer = $expected === 'objectCommaOrEnd' ? '}' : ']';
                    if ($character === $closer) {
                        $this->position++;
                        array_pop($containerStack);
                        $expected = $this->findExpectedAfterValue($containerStack);
                        break;
                    }
                    if ($character !== ',') {
                        return $this->buildErrorAt(WidgetBlockJsonSyntaxError::PROBLEM_EXPECTING_COMMA);
                    }
                    $this->position++;
                    $expected = $expected === 'objectCommaOrEnd' ? 'objectKey' : 'value';
                    break;
                default:
                    // 'value' and 'arrayValueOrEnd'
                    if ($character === ']' && $expected === 'arrayValueOrEnd') {
                        $this->position++;
                        array_pop($containerStack);
                        $expected = $this->findExpectedAfterValue($containerStack);
                        break;
                    }
                    if ($character === '{' || $character === '[') {
                        $this->position++;
                        $containerStack[] = $character;
                        $expected = $character === '{' ? 'objectKeyOrEnd' : 'arrayValueOrEnd';
                        break;
                    }
                    $scalarError = $this->scanScalar($character);
                    if ($scalarError !== null) {
                        return $scalarError;
                    }
                    $expected = $this->findExpectedAfterValue($containerStack);
            }
        }
    }

    /**
     * What follows a complete value inside the innermost open container, or the end of the text at the top.
     *
     * @param string[] $containerStack
     */
    protected function findExpectedAfterValue(array $containerStack): string
    {
        $innermostContainer = end($containerStack);
        if ($innermostContainer === false) {
            return 'end';
        }
        return $innermostContainer === '{' ? 'objectCommaOrEnd' : 'arrayCommaOrEnd';
    }

    /** A string, a number or a literal at the position; the error when none reads there. */
    protected function scanScalar(string $character): ?WidgetBlockJsonSyntaxError
    {
        if ($character === '"') {
            return $this->scanString();
        }
        foreach (['true', 'false', 'null'] as $literal) {
            if (substr_compare($this->json, $literal, $this->position, strlen($literal)) === 0) {
                $this->position += strlen($literal);
                return null;
            }
        }
        if (preg_match('/\G-?(?:0|[1-9][0-9]*)(?:\.[0-9]+)?(?:[eE][+-]?[0-9]+)?/', $this->json, $numberMatch, 0, $this->position) === 1 && $numberMatch[0] !== '') {
            $this->position += strlen($numberMatch[0]);
            return null;
        }
        return $this->buildErrorAt(WidgetBlockJsonSyntaxError::PROBLEM_EXPECTING_VALUE);
    }

    /** A string from its opening quote at the position; the error at its start, a bad escape or a raw control character. */
    protected function scanString(): ?WidgetBlockJsonSyntaxError
    {
        $stringStart = $this->position;
        $this->position++;
        while ($this->position < $this->length) {
            $character = $this->json[$this->position];
            if ($character === '"') {
                $this->position++;
                return null;
            }
            if (ord($character) < 0x20) {
                return $this->buildErrorAt(WidgetBlockJsonSyntaxError::PROBLEM_INVALID_CONTROL_CHARACTER);
            }
            if ($character === '\\') {
                $escapeCharacter = $this->json[$this->position + 1] ?? '';
                if ($escapeCharacter === 'u') {
                    if (preg_match('/\G[0-9a-fA-F]{4}/', $this->json, $hexMatch, 0, $this->position + 2) !== 1) {
                        return $this->buildErrorAt(WidgetBlockJsonSyntaxError::PROBLEM_INVALID_ESCAPE);
                    }
                    $this->position += 6;
                    continue;
                }
                if (!in_array($escapeCharacter, ['"', '\\', '/', 'b', 'f', 'n', 'r', 't'], true)) {
                    return $this->buildErrorAt(WidgetBlockJsonSyntaxError::PROBLEM_INVALID_ESCAPE);
                }
                $this->position += 2;
                continue;
            }
            $this->position++;
        }
        $this->position = $stringStart;
        return $this->buildErrorAt(WidgetBlockJsonSyntaxError::PROBLEM_UNTERMINATED_STRING);
    }

    protected function skipWhitespace(): void
    {
        $this->position += strspn($this->json, " \t\n\r", $this->position);
    }

    /** The error at the position: the character offset, line and column counted in characters, as a JSON parser reports them. */
    protected function buildErrorAt(string $problem): WidgetBlockJsonSyntaxError
    {
        $textBefore = substr($this->json, 0, $this->position);
        $lastLineBreak = strrpos($textBefore, "\n");
        $lineStart = $lastLineBreak === false ? 0 : $lastLineBreak + 1;
        return new WidgetBlockJsonSyntaxError(
            $problem,
            mb_strlen($textBefore, 'UTF-8'),
            substr_count($textBefore, "\n") + 1,
            mb_strlen(substr($textBefore, $lineStart), 'UTF-8') + 1
        );
    }
}
