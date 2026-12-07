<?php

declare(strict_types=1);

namespace DDD\Domain\AI\Entities\Connections\Adapters;

use DDD\Domain\Base\Entities\ValueObject;

/**
 * One attachment of a mail as an adapter lists it: its name, type and size, never its bytes. The name and the type are
 * the sender's words: untrusted content.
 */
class AgentConnectionMailAttachment extends ValueObject
{
    /** @var string The attachment within its mail: the MIME part id (Gmail `partId`, the IMAP part number such as `2.1`) */
    public string $attachmentId = '';

    /** @var string The file name the sender gave it */
    public string $fileName = '';

    /** @var string|null The MIME type the sender declared (lower case) */
    public ?string $mimeType = null;

    /** @var int|null The size in bytes (IMAP: estimated from the encoded size); null when the provider does not say */
    public ?int $sizeBytes = null;

    /**
     * @var string|null The file reference of the attachment (`mail/<id>`, {@see \DDD\Domain\AI\Entities\Connections\AgentConnectionMailAttachmentReference}):
     *     set by the mail tools for the model, which passes it to copyFiles, readDocument(s) or viewImages; null when the
     *     attachment cannot be addressed ({@see $fileReferenceUnavailableReason} then says why)
     */
    public ?string $fileReference = null;

    /**
     * @var string|null Set by the mail tools when the attachment gets no file reference: why (its part id has a form a
     *     reference cannot carry, or its message id is longer than 64 bytes or the reference longer than 128 characters);
     *     null otherwise
     */
    public ?string $fileReferenceUnavailableReason = null;

    /** @var string The reason of an attachment whose ids (the part id, an empty message id) have a form a reference cannot carry */
    public const string FILE_REFERENCE_UNAVAILABLE_FORM = 'its ids in the mail have a form a file reference cannot carry';

    /** @var string The reason of an attachment whose reference would be too long */
    public const string FILE_REFERENCE_UNAVAILABLE_TOO_LONG = 'the ids of its mail are too long for a file reference';

    public static function of(string $attachmentId, string $fileName, ?string $mimeType, ?int $sizeBytes): static
    {
        $mailAttachment = new static();
        $mailAttachment->attachmentId = $attachmentId;
        $mailAttachment->fileName = $fileName;
        $mailAttachment->mimeType = $mimeType !== null && trim($mimeType) !== '' ? mb_strtolower(trim($mimeType)) : null;
        $mailAttachment->sizeBytes = $sizeBytes !== null && $sizeBytes >= 0 ? $sizeBytes : null;
        return $mailAttachment;
    }

    /** Whether the size the provider states is above `$maximumBytes` (an unknown size is not) */
    public function isKnownToBeLargerThan(int $maximumBytes): bool
    {
        return $this->sizeBytes !== null && $this->sizeBytes > $maximumBytes;
    }

    public function uniqueKey(): string
    {
        return static::uniqueKeyStatic($this->attachmentId);
    }
}
