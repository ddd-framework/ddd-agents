<?php

declare(strict_types=1);

namespace DDD\Domain\AI\Entities\Connections;

use DDD\Domain\AI\Entities\Connections\Adapters\AgentConnectionMailAttachment;
use DDD\Domain\Base\Entities\ValueObject;
use DDD\Domain\Common\Entities\Files\Sources\FileReference;

/**
 * The address of one mail attachment as a file of the file source `mail`: `mail/<connectionId>-<messageId>-<part>`
 * (`mail/34-1a2507381b23a44f-1`, `mail/7-4211-2_1`). Short and composite: the provider's own attachment id (Gmail's
 * can exceed 128 characters) is never part of it; the attachment is looked up again in the mail by its part id
 * (`.` written as `_`, since a file reference id carries no dot). A reference names a file, grants nothing: every read
 * runs through the connection gate ({@see \DDD\Domain\AI\Services\Connections\AgentConnectionMailAttachmentFileSourceService}).
 *
 * The message id round-trips whatever the provider uses: letters and digits are written as they are, every other
 * byte as `_` and its two upper-case hex digits (`fixture-mail-1` → `fixture_2Dmail_2D1`, {@see encodeMessageId()}).
 * Gmail's ids (hexadecimal) and IMAP UIDs (decimal) need no escape, so their references keep the form every earlier
 * version printed, and a stored or shown reference still resolves. One message id has exactly one written form: a
 * segment that escapes a letter or a digit, or writes the hex digits in lower case, is no reference.
 *
 * Strict forms, checked before any lookup: connection id `[1-9][0-9]{0,17}`, message id segment of letters, digits
 * and `_XX` escapes for a message id of 1 to 64 bytes, part `[0-9]{1,4}` with at most seven more `_[0-9]{1,4}`, the whole id at most 128 characters
 * (`FileReference::ID_PATTERN`). An attachment whose part id has another form, or whose ids are longer, has
 * no reference: the mail tools leave its `fileReference` null and say why
 * (`AgentConnectionMailAttachment::$fileReferenceUnavailableReason`, counted in the platform note).
 */
class AgentConnectionMailAttachmentReference extends ValueObject
{
    /** @var string The file source name of mail attachments */
    public const string SOURCE_NAME = 'mail';

    /** @var string The form of a reference id (the part after `mail/`); the message id segment is decoded strictly ({@see decodeMessageIdSegment()}) */
    public const string ID_PATTERN = '/^([1-9][0-9]{0,17})-((?:[A-Za-z0-9]|_[0-9A-F]{2}){1,126})-([0-9]{1,4}(?:_[0-9]{1,4}){0,7})$/';

    /** @var string The form of a provider message id written as it is (Gmail's hex id, an IMAP UID): every earlier reference */
    public const string MESSAGE_ID_PATTERN = '/^[A-Za-z0-9]{1,64}$/';

    /** @var string The form of a message id segment: letters, digits and `_XX` escapes of every other byte */
    public const string MESSAGE_ID_SEGMENT_PATTERN = '/^(?:[A-Za-z0-9]|_[0-9A-F]{2})+$/';

    /** @var string The characters a message id segment carries as they are */
    public const string LITERAL_MESSAGE_ID_CHARACTERS = 'ABCDEFGHIJKLMNOPQRSTUVWXYZabcdefghijklmnopqrstuvwxyz0123456789';

    /** @var string The escape of every other byte of a message id (`_` and two upper-case hex digits) */
    public const string MESSAGE_ID_ESCAPE = '_';

    /** @var int The longest message id a reference carries (bytes, before escaping) */
    public const int MAX_MESSAGE_ID_LENGTH = 64;

    /** @var int The longest reference id (`FileReference::ID_PATTERN`) */
    public const int MAX_ID_LENGTH = 128;

    /** @var string The form of a part id (`2`, `1.2`) a reference carries */
    public const string PART_ID_PATTERN = '/^[0-9]{1,4}(?:\.[0-9]{1,4}){0,7}$/';

    public int $connectionId = 0;

    /** @var string The provider's id of the mail */
    public string $messageId = '';

    /** @var string The part id of the attachment in its mail, as the listing names it (`2`, `1.2`) */
    public string $attachmentId = '';

    /**
     * The reference of an attachment; null when the part id has another form, the message id is empty or longer than
     * {@see MAX_MESSAGE_ID_LENGTH}, or the reference would be longer than {@see MAX_ID_LENGTH}
     */
    public static function fromParts(int $connectionId, string $messageId, string $attachmentId): ?static
    {
        if ($connectionId < 1 || $messageId === '' || strlen($messageId) > static::MAX_MESSAGE_ID_LENGTH || preg_match(static::PART_ID_PATTERN, $attachmentId) !== 1) {
            return null;
        }
        $mailAttachmentReference = new static();
        $mailAttachmentReference->connectionId = $connectionId;
        $mailAttachmentReference->messageId = $messageId;
        $mailAttachmentReference->attachmentId = $attachmentId;
        if (strlen($mailAttachmentReference->toId()) > static::MAX_ID_LENGTH) {
            return null;
        }
        return $mailAttachmentReference;
    }

    /** Why {@see fromParts()} gives no reference for these ids (an attachment reason); null when it gives one */
    public static function findReasonWithoutReference(int $connectionId, string $messageId, string $attachmentId): ?string
    {
        if (static::fromParts($connectionId, $messageId, $attachmentId) !== null) {
            return null;
        }
        if ($connectionId >= 1 && $messageId !== '' && preg_match(static::PART_ID_PATTERN, $attachmentId) === 1) {
            return AgentConnectionMailAttachment::FILE_REFERENCE_UNAVAILABLE_TOO_LONG;
        }
        return AgentConnectionMailAttachment::FILE_REFERENCE_UNAVAILABLE_FORM;
    }

    /** The reference a file reference id (`34-1a2507381b23a44f-1`) names; null for any other form (never looked up) */
    public static function tryFromId(string $id): ?static
    {
        if (strlen($id) > static::MAX_ID_LENGTH || preg_match(static::ID_PATTERN, $id, $matches) !== 1) {
            return null;
        }
        $messageId = static::decodeMessageIdSegment($matches[2]);
        if ($messageId === null) {
            return null;
        }
        return static::fromParts((int)$matches[1], $messageId, str_replace('_', '.', $matches[3]));
    }

    /** The message id as a reference writes it: letters and digits as they are, every other byte `_XX` (upper-case hex) */
    public static function encodeMessageId(string $messageId): string
    {
        $messageIdSegment = '';
        $messageIdLength = strlen($messageId);
        for ($byteIndex = 0; $byteIndex < $messageIdLength; $byteIndex++) {
            $byte = $messageId[$byteIndex];
            $messageIdSegment .= str_contains(static::LITERAL_MESSAGE_ID_CHARACTERS, $byte)
                ? $byte
                : static::MESSAGE_ID_ESCAPE . strtoupper(bin2hex($byte));
        }
        return $messageIdSegment;
    }

    /**
     * The message id a segment writes; null for a segment of another form or one that is not the single written form
     * of its id (an escaped letter or digit, lower-case hex digits)
     */
    public static function decodeMessageIdSegment(string $messageIdSegment): ?string
    {
        if (preg_match(static::MESSAGE_ID_SEGMENT_PATTERN, $messageIdSegment) !== 1) {
            return null;
        }
        $messageId = '';
        $segmentLength = strlen($messageIdSegment);
        for ($characterIndex = 0; $characterIndex < $segmentLength; $characterIndex++) {
            if ($messageIdSegment[$characterIndex] !== static::MESSAGE_ID_ESCAPE) {
                $messageId .= $messageIdSegment[$characterIndex];
                continue;
            }
            $messageId .= (string)hex2bin(substr($messageIdSegment, $characterIndex + 1, 2));
            $characterIndex += 2;
        }
        return static::encodeMessageId($messageId) === $messageIdSegment ? $messageId : null;
    }

    /** The id after `mail/` */
    public function toId(): string
    {
        return $this->connectionId . '-' . static::encodeMessageId($this->messageId) . '-' . str_replace('.', '_', $this->attachmentId);
    }

    public function toFileReference(): FileReference
    {
        return new FileReference(static::SOURCE_NAME, $this->toId());
    }

    /** `mail/<id>` */
    public function toString(): string
    {
        return static::SOURCE_NAME . '/' . $this->toId();
    }

    public function uniqueKey(): string
    {
        return static::uniqueKeyStatic($this->toId());
    }
}
