<?php

declare(strict_types=1);

namespace DDD\Domain\AI\Services\Connections\Adapters\Imap;

use DDD\Domain\AI\Services\Connections\Adapters\Mime\AgentConnectionHtmlTextExtractor;
use Symfony\Component\DependencyInjection\Attribute\Exclude;
use ValueError;

/**
 * The readable text of a raw RFC 5322 message: the first text/plain part (multipart walked to at most
 * {@see MAXIMUM_DEPTH} levels), else the visible text of the HTML part ({@see AgentConnectionHtmlTextExtractor});
 * transfer encodings and charsets decoded, an unknown charset left as it is. Pure, unit tested.
 */
#[Exclude]
class MimeTextExtractor
{
    public const int MAXIMUM_DEPTH = 8;

    public const int MAXIMUM_PARTS = 100;

    public static function extractPlainText(string $rawMessage, int $depth = 0): string
    {
        if ($depth > static::MAXIMUM_DEPTH) {
            return '';
        }
        [$headerBlock, $body] = static::splitHeaderAndBody($rawMessage);
        $headers = static::parseHeaders($headerBlock);
        $contentType = $headers['content-type'] ?? 'text/plain';
        if (stripos($contentType, 'multipart/') === 0 && preg_match('/boundary="?([^";]+)"?/i', $contentType, $matches)) {
            $htmlFallback = '';
            $partCount = 0;
            foreach (explode('--' . $matches[1], $body) as $part) {
                if (++$partCount > static::MAXIMUM_PARTS) {
                    break;
                }
                $part = ltrim($part, "\r\n");
                if ($part === '' || str_starts_with($part, '--')) {
                    continue;
                }
                [$partHeaderBlock] = static::splitHeaderAndBody($part);
                $partType = static::parseHeaders($partHeaderBlock)['content-type'] ?? 'text/plain';
                $partText = static::extractPlainText($part, $depth + 1);
                if (stripos($partType, 'text/html') === 0) {
                    $htmlFallback = $htmlFallback !== '' ? $htmlFallback : $partText;
                    continue;
                }
                if ($partText !== '') {
                    return $partText;
                }
            }
            return $htmlFallback;
        }
        $decoded = match (strtolower(trim($headers['content-transfer-encoding'] ?? ''))) {
            'base64' => (string)base64_decode((string)preg_replace('/\s+/', '', $body)),
            'quoted-printable' => quoted_printable_decode($body),
            default => $body,
        };
        if (preg_match('/charset="?([^";]+)"?/i', $contentType, $charsetMatches)) {
            $decoded = static::convertToUtf8($decoded, $charsetMatches[1]);
        }
        if (stripos($contentType, 'text/html') === 0) {
            return AgentConnectionHtmlTextExtractor::extractVisibleText($decoded);
        }
        return stripos($contentType, 'text/') === 0 ? trim($decoded) : '';
    }

    /**
     * The decoded body of one part of a raw message by its part id: the children of a multipart are counted from
     * `$firstNumber` (Gmail 0, IMAP 1), nested ids joined by dots (`1.0`, `2.1`). A `message/rfc822` part is returned
     * as it is (its bytes are the inner mail, the `.eml`). Null when there is no such part. Pure. Since 0.43.0
     */
    public static function findDecodedPart(string $rawMessage, string $partId, int $firstNumber = 1): ?string
    {
        $partNumbers = $partId === '' ? [] : explode('.', $partId);
        if (count($partNumbers) > static::MAXIMUM_DEPTH) {
            return null;
        }
        $currentPart = $rawMessage;
        foreach ($partNumbers as $partNumber) {
            if (!ctype_digit($partNumber)) {
                return null;
            }
            $childParts = static::splitMultipart($currentPart);
            $childIndex = (int)$partNumber - $firstNumber;
            if ($childParts === null || !isset($childParts[$childIndex])) {
                return null;
            }
            $currentPart = $childParts[$childIndex];
        }
        [$headerBlock, $body] = static::splitHeaderAndBody($currentPart);
        $headers = static::parseHeaders($headerBlock);
        return match (strtolower(trim($headers['content-transfer-encoding'] ?? ''))) {
            'base64' => (string)base64_decode((string)preg_replace('/\s+/', '', $body)),
            'quoted-printable' => quoted_printable_decode($body),
            default => $body,
        };
    }

    /**
     * A mail as a person reads it, for readDocument of a `.eml`: its head (From, To, Cc, Date, Subject), its text and
     * the names of its own attachments. Header values decoded; the text is the sender's (untrusted). Pure. Since 0.43.0
     */
    public static function describeMessage(string $rawMessage): string
    {
        [$headerBlock] = static::splitHeaderAndBody($rawMessage);
        $headers = static::parseHeaders($headerBlock);
        $lines = [];
        foreach (['from' => 'From', 'to' => 'To', 'cc' => 'Cc', 'date' => 'Date', 'subject' => 'Subject'] as $headerName => $label) {
            if (isset($headers[$headerName]) && trim($headers[$headerName]) !== '') {
                $lines[] = $label . ': ' . static::decodeHeaderValue($headers[$headerName]);
            }
        }
        $lines[] = '';
        $lines[] = static::extractPlainText($rawMessage);
        $attachmentNames = static::findAttachmentNames($rawMessage);
        if ($attachmentNames !== []) {
            $lines[] = '';
            $lines[] = 'Attachments of this mail: ' . implode(', ', $attachmentNames);
        }
        return trim(implode("\n", $lines));
    }

    /** @return string[] the declared file names of the parts of a raw message (depth- and count-limited). Pure. */
    public static function findAttachmentNames(string $rawMessage, int $depth = 0): array
    {
        if ($depth > static::MAXIMUM_DEPTH) {
            return [];
        }
        $attachmentNames = [];
        foreach (static::splitMultipart($rawMessage) ?? [] as $childPart) {
            [$partHeaderBlock] = static::splitHeaderAndBody($childPart);
            $partHeaders = static::parseHeaders($partHeaderBlock);
            if (preg_match('/(?:file)?name\*?="?([^";]+)"?/i', ($partHeaders['content-disposition'] ?? '') . ';' . ($partHeaders['content-type'] ?? ''), $nameMatch) === 1) {
                $attachmentNames[] = static::decodeHeaderValue(trim($nameMatch[1]));
                continue;
            }
            $attachmentNames = [...$attachmentNames, ...static::findAttachmentNames($childPart, $depth + 1)];
            if (count($attachmentNames) >= static::MAXIMUM_PARTS) {
                break;
            }
        }
        return $attachmentNames;
    }

    /** @return string[]|null the raw child parts of a multipart (headers and body each), null for a single part */
    protected static function splitMultipart(string $rawPart): ?array
    {
        [$headerBlock, $body] = static::splitHeaderAndBody($rawPart);
        $contentType = static::parseHeaders($headerBlock)['content-type'] ?? 'text/plain';
        if (stripos($contentType, 'multipart/') !== 0 || preg_match('/boundary="?([^";]+)"?/i', $contentType, $matches) !== 1) {
            return null;
        }
        $childParts = [];
        $sections = explode('--' . $matches[1], $body);
        array_shift($sections);
        foreach ($sections as $section) {
            if (str_starts_with($section, '--') || count($childParts) >= static::MAXIMUM_PARTS) {
                break;
            }
            $childParts[] = rtrim(ltrim($section, "\r\n"), "\r\n");
        }
        return $childParts;
    }

    protected static function decodeHeaderValue(string $value): string
    {
        return function_exists('iconv_mime_decode') ? (string)iconv_mime_decode($value, ICONV_MIME_DECODE_CONTINUE_ON_ERROR, 'UTF-8') : $value;
    }

    /** Converts from a charset the message names; an unknown one leaves the text as it is (never an exception) */
    public static function convertToUtf8(string $text, string $charset): string
    {
        $charset = trim($charset);
        if ($charset === '' || strtolower($charset) === 'utf-8' || strtolower($charset) === 'us-ascii') {
            return $text;
        }
        if (!in_array(strtolower($charset), array_map('strtolower', mb_list_encodings()), true)) {
            return $text;
        }
        try {
            $converted = mb_convert_encoding($text, 'UTF-8', $charset);
        } catch (ValueError) {
            // the charset passed the list check but mbstring still refuses it: keep the raw text (no data loss)
            return $text;
        }
        return is_string($converted) ? $converted : $text;
    }

    /** @return array{0: string, 1: string} */
    protected static function splitHeaderAndBody(string $rawMessage): array
    {
        $normalized = str_replace("\r\n", "\n", $rawMessage);
        $separatorPosition = strpos($normalized, "\n\n");
        return $separatorPosition === false ? [$normalized, ''] : [substr($normalized, 0, $separatorPosition), substr($normalized, $separatorPosition + 2)];
    }

    /** @return array<string, string> */
    protected static function parseHeaders(string $headerBlock): array
    {
        $headers = [];
        $currentName = null;
        foreach (explode("\n", $headerBlock) as $line) {
            if ($line !== '' && ($line[0] === ' ' || $line[0] === "\t") && $currentName !== null) {
                $headers[$currentName] .= ' ' . trim($line);
                continue;
            }
            $colonPosition = strpos($line, ':');
            if ($colonPosition !== false) {
                $currentName = strtolower(substr($line, 0, $colonPosition));
                $headers[$currentName] = trim(substr($line, $colonPosition + 1));
            }
        }
        return $headers;
    }
}
