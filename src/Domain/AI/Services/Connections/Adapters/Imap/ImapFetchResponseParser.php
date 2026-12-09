<?php

declare(strict_types=1);

namespace DDD\Domain\AI\Services\Connections\Adapters\Imap;

use DDD\Domain\AI\Entities\Connections\Adapters\AgentConnectionMailAttachment;
use DDD\Domain\AI\Entities\Connections\Adapters\AgentConnectionMailAttachments;
use DDD\Domain\AI\Services\Connections\Adapters\Mime\AgentConnectionMailAttachmentFileName;
use DDD\Domain\AI\Services\Connections\Adapters\Mime\AgentConnectionMimeHeaderParameters;
use Symfony\Component\DependencyInjection\Attribute\Exclude;

/**
 * Reads the answer of `UID FETCH <uid> (FLAGS BODYSTRUCTURE)` ({@see ImapClient::fetchFlagsAndBodyStructure()}): the
 * message's flags (`\Seen` = read) and the attachments its BODYSTRUCTURE lists (RFC 3501 §7.4.2: every part with a
 * file name, from its disposition or its `name` parameter; never the bytes). Pure and bounded: a server's answer is
 * foreign input, so nesting stops at {@see MAXIMUM_DEPTH} and anything that does not parse reads as nothing.
 */
#[Exclude]
class ImapFetchResponseParser
{
    /** @var int The deepest nesting of lists read (a body structure nests one level per multipart) */
    public const int MAXIMUM_DEPTH = 24;

    /** @var int The most attachments listed per message */
    public const int MAXIMUM_ATTACHMENTS = 50;

    /**
     * The flags of the message (`\Seen`, `\Answered`, …); null when the answer carries none.
     *
     * @return string[]|null
     */
    public static function readFlags(string $fetchResponse): ?array
    {
        $flags = static::readFetchItem($fetchResponse, 'FLAGS');
        if (!is_array($flags)) {
            return null;
        }
        return array_values(array_filter($flags, 'is_string'));
    }

    /** Whether the message is unread: flags were read and `\Seen` is not among them. */
    public static function isUnread(string $fetchResponse): bool
    {
        $flags = static::readFlags($fetchResponse);
        if ($flags === null) {
            return false;
        }
        foreach ($flags as $flag) {
            if (strcasecmp($flag, '\\Seen') === 0) {
                return false;
            }
        }
        return true;
    }

    /** The attachments the body structure lists, each by its part number (`2`, `1.2`). */
    public static function readAttachments(string $fetchResponse): AgentConnectionMailAttachments
    {
        $mailAttachments = new AgentConnectionMailAttachments();
        $bodyStructure = static::readFetchItem($fetchResponse, 'BODYSTRUCTURE');
        if (is_array($bodyStructure)) {
            static::addAttachmentsOfPart($mailAttachments, $bodyStructure, '', 0);
        }
        return $mailAttachments;
    }

    /** One item of the FETCH answer's list (`FLAGS`, `BODYSTRUCTURE`); null when it is missing. */
    public static function readFetchItem(string $fetchResponse, string $itemName): mixed
    {
        if (preg_match('/\sFETCH\s+\(/i', $fetchResponse, $fetchMatch, PREG_OFFSET_CAPTURE) !== 1) {
            return null;
        }
        $offset = (int)$fetchMatch[0][1] + strlen($fetchMatch[0][0]) - 1;
        $fetchItems = static::parseValue($fetchResponse, $offset, 0);
        if (!is_array($fetchItems)) {
            return null;
        }
        for ($itemIndex = 0; $itemIndex + 1 < count($fetchItems); $itemIndex += 2) {
            if (is_string($fetchItems[$itemIndex]) && strcasecmp($fetchItems[$itemIndex], $itemName) === 0) {
                return $fetchItems[$itemIndex + 1];
            }
        }
        return null;
    }

    /**
     * One value at `$offset` (moved past it): a parenthesized list (array), a quoted string, a literal `{n}`, NIL
     * (null) or an atom (string). False when nothing parses there.
     */
    public static function parseValue(string $text, int &$offset, int $depth): mixed
    {
        $textLength = strlen($text);
        while ($offset < $textLength && ctype_space($text[$offset])) {
            $offset++;
        }
        if ($offset >= $textLength) {
            return false;
        }
        $character = $text[$offset];
        if ($character === '(') {
            return static::parseList($text, $offset, $depth + 1);
        }
        if ($character === '"') {
            return static::parseQuotedString($text, $offset);
        }
        if ($character === '{' && preg_match('/\G\{(\d+)\}\r?\n/', $text, $literalMatch, 0, $offset) === 1) {
            $literalLength = (int)$literalMatch[1];
            $offset += strlen($literalMatch[0]);
            $literal = substr($text, $offset, $literalLength);
            $offset += $literalLength;
            return $literal;
        }
        if ($character === ')') {
            return false;
        }
        $atomStart = $offset;
        while ($offset < $textLength && !ctype_space($text[$offset]) && $text[$offset] !== '(' && $text[$offset] !== ')') {
            $offset++;
        }
        $atom = substr($text, $atomStart, $offset - $atomStart);
        return strcasecmp($atom, 'NIL') === 0 ? null : $atom;
    }

    /** @return array<int, mixed>|false */
    protected static function parseList(string $text, int &$offset, int $depth): array|false
    {
        if ($depth > static::MAXIMUM_DEPTH) {
            return false;
        }
        $offset++;
        $listValues = [];
        $textLength = strlen($text);
        while ($offset < $textLength) {
            while ($offset < $textLength && ctype_space($text[$offset])) {
                $offset++;
            }
            if ($offset >= $textLength) {
                return false;
            }
            if ($text[$offset] === ')') {
                $offset++;
                return $listValues;
            }
            $listValue = static::parseValue($text, $offset, $depth);
            if ($listValue === false) {
                return false;
            }
            $listValues[] = $listValue;
        }
        return false;
    }

    protected static function parseQuotedString(string $text, int &$offset): string|false
    {
        $offset++;
        $quoted = '';
        $textLength = strlen($text);
        while ($offset < $textLength) {
            $character = $text[$offset];
            if ($character === '\\' && $offset + 1 < $textLength) {
                $quoted .= $text[$offset + 1];
                $offset += 2;
                continue;
            }
            $offset++;
            if ($character === '"') {
                return $quoted;
            }
            $quoted .= $character;
        }
        return false;
    }

    /**
     * Walks one body part: a multipart (its leading elements are lists) recurses into its children with their part
     * numbers; a single part with a file name is an attachment.
     *
     * @param array<int, mixed> $bodyPart
     */
    protected static function addAttachmentsOfPart(AgentConnectionMailAttachments $mailAttachments, array $bodyPart, string $partNumber, int $depth): void
    {
        if ($depth > static::MAXIMUM_DEPTH || $mailAttachments->count() >= static::MAXIMUM_ATTACHMENTS || $bodyPart === []) {
            return;
        }
        if (is_array($bodyPart[0])) {
            $childNumber = 0;
            foreach ($bodyPart as $childPart) {
                if (!is_array($childPart)) {
                    break;
                }
                $childNumber++;
                static::addAttachmentsOfPart($mailAttachments, $childPart, $partNumber === '' ? (string)$childNumber : $partNumber . '.' . $childNumber, $depth + 1);
            }
            return;
        }
        $mediaType = mb_strtolower(is_string($bodyPart[0]) ? $bodyPart[0] : '');
        $mediaSubtype = mb_strtolower(is_string($bodyPart[1] ?? null) ? $bodyPart[1] : '');
        $fileName = static::readFileName($bodyPart, $mediaType, $mediaSubtype);
        $mimeType = $mediaType !== '' ? $mediaType . '/' . $mediaSubtype : null;
        $contentId = is_string($bodyPart[3] ?? null) ? $bodyPart[3] : null;
        $isInline = AgentConnectionMailAttachment::isInlinePart(static::readDispositionType($bodyPart, $mediaType, $mediaSubtype), $mimeType, $contentId);
        $attachmentId = $partNumber === '' ? '1' : $partNumber;
        // since 0.41.0: an unnamed picture in the text and an unnamed mail in the mail are listed under a generated name
        if ($fileName === '' && ($isInline || $mimeType === 'message/rfc822')) {
            $envelope = $mimeType === 'message/rfc822' && is_array($bodyPart[7] ?? null) ? $bodyPart[7] : [];
            $fileName = AgentConnectionMailAttachment::buildGeneratedFileName($attachmentId, $mimeType, is_string($envelope[1] ?? null) ? static::decodeEncodedWords($envelope[1]) : null);
        }
        if ($fileName === '') {
            return;
        }
        $encodedSize = is_string($bodyPart[6] ?? null) && ctype_digit($bodyPart[6]) ? (int)$bodyPart[6] : null;
        $isBase64 = is_string($bodyPart[5] ?? null) && strcasecmp($bodyPart[5], 'BASE64') === 0;
        $addedAttachment = AgentConnectionMailAttachment::of(
            $attachmentId,
            $fileName,
            $mimeType,
            // the server states the encoded size: base64 carries 3 bytes in 4 characters
            $encodedSize !== null && $isBase64 ? intdiv($encodedSize * 3, 4) : $encodedSize
        )->withPlacement($isInline, $contentId);
        $mailAttachments->add($addedAttachment);
    }

    /** The disposition type of a single part (`inline`, `attachment`), lower case; null without one */
    protected static function readDispositionType(array $bodyPart, string $mediaType, string $mediaSubtype): ?string
    {
        $dispositionIndex = match (true) {
            $mediaType === 'text' => 9,
            $mediaType === 'message' && $mediaSubtype === 'rfc822' => 11,
            default => 8,
        };
        $disposition = $bodyPart[$dispositionIndex] ?? null;
        return is_array($disposition) && is_string($disposition[0] ?? null) ? mb_strtolower($disposition[0]) : null;
    }

    protected static function decodeEncodedWords(string $value): string
    {
        return function_exists('iconv_mime_decode') ? (string)iconv_mime_decode($value, ICONV_MIME_DECODE_CONTINUE_ON_ERROR, 'UTF-8') : $value;
    }

    /**
     * The file name of a single part ({@see AgentConnectionMailAttachmentFileName::chooseDeclaredFileName()}): the
     * disposition's `filename` (RFC 2231 sections and charsets decoded), else the type's `name` parameter (RFC 2047
     * encoded words decoded); a generic one (`attachment`, `noname` …) only when no other is there. Empty for a part
     * without one.
     *
     * @param array<int, mixed> $bodyPart
     */
    protected static function readFileName(array $bodyPart, string $mediaType, string $mediaSubtype): string
    {
        // the disposition follows the type's own fields: text has a line count, message/rfc822 an envelope, a body
        // and a line count, then each has the MD5
        $dispositionIndex = match (true) {
            $mediaType === 'text' => 9,
            $mediaType === 'message' && $mediaSubtype === 'rfc822' => 11,
            default => 8,
        };
        $disposition = $bodyPart[$dispositionIndex] ?? null;
        $dispositionParameters = is_array($disposition) && is_array($disposition[1] ?? null)
            ? AgentConnectionMimeHeaderParameters::fromNameValueList($disposition[1])
            : [];
        $typeParameters = is_array($bodyPart[2] ?? null) ? AgentConnectionMimeHeaderParameters::fromNameValueList($bodyPart[2]) : [];
        return AgentConnectionMailAttachmentFileName::chooseDeclaredFileName(
            AgentConnectionMimeHeaderParameters::findDecodedParameter($dispositionParameters, 'filename'),
            AgentConnectionMimeHeaderParameters::findDecodedParameter($typeParameters, 'name')
        );
    }

    /** @param array<int, mixed> $parameters a flat list of name, value, name, value */
    protected static function readParameter(array $parameters, string $parameterName): ?string
    {
        for ($parameterIndex = 0; $parameterIndex + 1 < count($parameters); $parameterIndex += 2) {
            if (is_string($parameters[$parameterIndex]) && strcasecmp($parameters[$parameterIndex], $parameterName) === 0 && is_string($parameters[$parameterIndex + 1])) {
                return $parameters[$parameterIndex + 1];
            }
        }
        return null;
    }
}
