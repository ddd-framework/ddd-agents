<?php

declare(strict_types=1);

namespace DDD\Domain\AI\Services\Connections\Adapters\Mime;

use Symfony\Component\DependencyInjection\Attribute\Exclude;
use Throwable;

/**
 * The parameters of a MIME header (`Content-Disposition: attachment; filename="x.pdf"`, `Content-Type: application/pdf;
 * name=x.pdf`) read from a sender's mail: split with quoted strings respected, RFC 2231 / RFC 5987 values
 * (`filename*=UTF-8''Rechnung%20M%C3%A4rz.pdf`, continuations `filename*0*=` `filename*1=`) and RFC 2047 encoded words
 * (`=?UTF-8?B?…?=`) decoded to UTF-8. Pure string work on foreign text: nothing is interpreted beyond the decoding, a
 * charset PHP does not know leaves the bytes as they are.
 */
#[Exclude]
class AgentConnectionMimeHeaderParameters
{
    /** @var int The most characters of a header value that are read */
    public const int MAXIMUM_HEADER_CHARACTERS = 8_192;

    /** @var int The most continuation sections of one RFC 2231 parameter that are joined */
    public const int MAXIMUM_CONTINUATIONS = 64;

    /**
     * The parameters of a header value, keyed by their lower-cased names, with quotes and backslash escapes removed;
     * the leading value (the type or the disposition) is not a parameter.
     *
     * @return array<string, string> parameter name => raw value (flat strings, read with {@see findDecodedParameter()})
     */
    public static function parseHeaderValue(string $headerValue): array
    {
        $headerValue = mb_substr($headerValue, 0, static::MAXIMUM_HEADER_CHARACTERS);
        $segments = [];
        $currentSegment = '';
        $isInQuotes = false;
        $length = strlen($headerValue);
        for ($offset = 0; $offset < $length; $offset++) {
            $character = $headerValue[$offset];
            if ($isInQuotes && $character === '\\' && $offset + 1 < $length) {
                $currentSegment .= $character . $headerValue[++$offset];
                continue;
            }
            if ($character === '"') {
                $isInQuotes = !$isInQuotes;
            }
            if ($character === ';' && !$isInQuotes) {
                $segments[] = $currentSegment;
                $currentSegment = '';
                continue;
            }
            $currentSegment .= $character;
        }
        $segments[] = $currentSegment;
        array_shift($segments);
        $parameters = [];
        foreach ($segments as $segment) {
            $equalsOffset = strpos($segment, '=');
            if ($equalsOffset === false) {
                continue;
            }
            $parameterName = strtolower(trim(substr($segment, 0, $equalsOffset)));
            $parameterValue = trim(substr($segment, $equalsOffset + 1));
            if ($parameterName === '') {
                continue;
            }
            if (strlen($parameterValue) >= 2 && $parameterValue[0] === '"' && str_ends_with($parameterValue, '"')) {
                $parameterValue = (string)preg_replace('/\\\\(.)/s', '$1', substr($parameterValue, 1, -1));
            }
            $parameters[$parameterName] ??= $parameterValue;
        }
        return $parameters;
    }

    /**
     * The parameters of an IMAP BODYSTRUCTURE list (name, value, name, value), keyed like {@see parseHeaderValue()}.
     *
     * @param array<int, mixed> $parameterList
     * @return array<string, string>
     */
    public static function fromNameValueList(array $parameterList): array
    {
        $parameters = [];
        for ($parameterIndex = 0; $parameterIndex + 1 < count($parameterList); $parameterIndex += 2) {
            if (is_string($parameterList[$parameterIndex]) && is_string($parameterList[$parameterIndex + 1])) {
                $parameters[strtolower(trim($parameterList[$parameterIndex]))] ??= $parameterList[$parameterIndex + 1];
            }
        }
        return $parameters;
    }

    /**
     * The decoded value of a parameter: the RFC 2231 form (`name*`, or the sections `name*0`, `name*0*`, `name*1` …)
     * wins over the plain `name`, whose RFC 2047 encoded words are decoded. Null when the parameter is missing.
     *
     * @param array<string, string> $parameters
     */
    public static function findDecodedParameter(array $parameters, string $parameterName): ?string
    {
        $parameterName = strtolower($parameterName);
        if (isset($parameters[$parameterName . '*'])) {
            return static::decodeExtendedValue($parameters[$parameterName . '*'], true);
        }
        if (isset($parameters[$parameterName . '*0']) || isset($parameters[$parameterName . '*0*'])) {
            $charset = 'UTF-8';
            $hasEncodedSection = false;
            $joinedBytes = '';
            for ($sectionIndex = 0; $sectionIndex < static::MAXIMUM_CONTINUATIONS; $sectionIndex++) {
                $encodedSection = $parameters[$parameterName . '*' . $sectionIndex . '*'] ?? null;
                $plainSection = $parameters[$parameterName . '*' . $sectionIndex] ?? null;
                if ($encodedSection === null && $plainSection === null) {
                    break;
                }
                if ($encodedSection === null) {
                    $joinedBytes .= (string)$plainSection;
                    continue;
                }
                $hasEncodedSection = true;
                // only the first section names the charset (`charset'language'…`)
                if ($sectionIndex === 0 && substr_count($encodedSection, '\'') >= 2) {
                    [$declaredCharset, , $encodedSection] = explode('\'', $encodedSection, 3);
                    $charset = trim($declaredCharset) !== '' ? trim($declaredCharset) : $charset;
                }
                $joinedBytes .= rawurldecode($encodedSection);
            }
            return $hasEncodedSection ? static::convertToUtf8($joinedBytes, $charset) : static::decodeEncodedWords($joinedBytes);
        }
        if (isset($parameters[$parameterName])) {
            return static::decodeEncodedWords($parameters[$parameterName]);
        }
        return null;
    }

    /**
     * An RFC 2231 / RFC 5987 extended value `charset'language'percent-encoded` decoded to UTF-8; a value without the
     * charset part is percent-decoded only.
     */
    public static function decodeExtendedValue(string $extendedValue, bool $mayCarryCharset): string
    {
        $charset = 'UTF-8';
        if ($mayCarryCharset && substr_count($extendedValue, '\'') >= 2) {
            [$declaredCharset, , $encodedText] = explode('\'', $extendedValue, 3);
            $extendedValue = $encodedText;
            if (trim($declaredCharset) !== '') {
                $charset = trim($declaredCharset);
            }
        }
        return static::convertToUtf8(rawurldecode($extendedValue), $charset);
    }

    /** RFC 2047 encoded words (`=?charset?B|Q?…?=`) decoded to UTF-8; text without them stays as it is */
    public static function decodeEncodedWords(string $text): string
    {
        if (!str_contains($text, '=?')) {
            return $text;
        }
        if (function_exists('iconv_mime_decode')) {
            $decodedText = @iconv_mime_decode($text, ICONV_MIME_DECODE_CONTINUE_ON_ERROR, 'UTF-8');
            if (is_string($decodedText)) {
                return $decodedText;
            }
        }
        return mb_decode_mimeheader($text);
    }

    /** Bytes in `$charset` as UTF-8; an unknown charset or invalid bytes keep the text as it is */
    protected static function convertToUtf8(string $text, string $charset): string
    {
        if (strcasecmp($charset, 'UTF-8') === 0 || strcasecmp($charset, 'us-ascii') === 0) {
            return $text;
        }
        try {
            $convertedText = mb_convert_encoding($text, 'UTF-8', $charset);
            return is_string($convertedText) ? $convertedText : $text;
        } catch (Throwable) {
            return $text;
        }
    }
}
