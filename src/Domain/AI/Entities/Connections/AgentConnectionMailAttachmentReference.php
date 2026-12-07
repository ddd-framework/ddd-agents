<?php

declare(strict_types=1);

namespace DDD\Domain\AI\Entities\Connections;

use DDD\Domain\Base\Entities\ValueObject;
use DDD\Domain\Common\Entities\Files\Sources\FileReference;

/**
 * The address of one mail attachment as a file of the file source `mail`: `mail/<connectionId>-<messageId>-<part>`
 * (`mail/34-1a2507381b23a44f-1`, `mail/7-4211-2_1`). Short and composite: the provider's own attachment id (Gmail's
 * can exceed 128 characters) is never part of it; the attachment is looked up again in the mail by its part id
 * (`.` written as `_`, since a file reference id carries no dot). A reference names a file, grants nothing: every read
 * runs through the connection gate ({@see \DDD\Domain\AI\Services\Connections\AgentConnectionMailAttachmentFileSourceService}).
 *
 * Strict forms, checked before any lookup: connection id `[1-9][0-9]{0,17}`, message id `[A-Za-z0-9]{1,64}` (Gmail's hex
 * id, an IMAP UID, a fixture id), part `[0-9]{1,4}` with at most seven more `_[0-9]{1,4}`. A mail whose ids have another
 * form has no reference (the tools leave `fileReference` null).
 */
class AgentConnectionMailAttachmentReference extends ValueObject
{
    /** @var string The file source name of mail attachments */
    public const string SOURCE_NAME = 'mail';

    /** @var string The form of a reference id (the part after `mail/`) */
    public const string ID_PATTERN = '/^([1-9][0-9]{0,17})-([A-Za-z0-9]{1,64})-([0-9]{1,4}(?:_[0-9]{1,4}){0,7})$/';

    /** @var string The form of a provider message id a reference carries */
    public const string MESSAGE_ID_PATTERN = '/^[A-Za-z0-9]{1,64}$/';

    /** @var string The form of a part id (`2`, `1.2`) a reference carries */
    public const string PART_ID_PATTERN = '/^[0-9]{1,4}(?:\.[0-9]{1,4}){0,7}$/';

    public int $connectionId = 0;

    /** @var string The provider's id of the mail */
    public string $messageId = '';

    /** @var string The part id of the attachment in its mail, as the listing names it (`2`, `1.2`) */
    public string $attachmentId = '';

    /** The reference of an attachment; null when one of the ids has another form */
    public static function fromParts(int $connectionId, string $messageId, string $attachmentId): ?static
    {
        if ($connectionId < 1 || preg_match(static::MESSAGE_ID_PATTERN, $messageId) !== 1 || preg_match(static::PART_ID_PATTERN, $attachmentId) !== 1) {
            return null;
        }
        $mailAttachmentReference = new static();
        $mailAttachmentReference->connectionId = $connectionId;
        $mailAttachmentReference->messageId = $messageId;
        $mailAttachmentReference->attachmentId = $attachmentId;
        return $mailAttachmentReference;
    }

    /** The reference a file reference id (`34-1a2507381b23a44f-1`) names; null for any other form (never looked up) */
    public static function tryFromId(string $id): ?static
    {
        if (strlen($id) > 128 || preg_match(static::ID_PATTERN, $id, $matches) !== 1) {
            return null;
        }
        return static::fromParts((int)$matches[1], $matches[2], str_replace('_', '.', $matches[3]));
    }

    /** The id after `mail/` */
    public function toId(): string
    {
        return $this->connectionId . '-' . $this->messageId . '-' . str_replace('.', '_', $this->attachmentId);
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
