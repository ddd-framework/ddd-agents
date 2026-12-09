<?php

declare(strict_types=1);

namespace DDD\Domain\AI\Entities\Connections\Adapters;

use DDD\Domain\AI\Services\Connections\Adapters\Mime\AgentConnectionMailAttachmentFileName;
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

    /**
     * @var bool A picture in the text (disposition `inline`, or a picture part with a Content-ID inside
     *     `multipart/related`), not a file the sender attached; the mail tools list it apart. Since 0.43.0
     */
    public bool $isInline = false;

    /** @var string|null The Content-ID of an inline part (without angle brackets), as the HTML's `cid:` names it; null without one */
    public ?string $contentId = null;

    /** @var bool A mail inside the mail (`message/rfc822`): its bytes are the `.eml`, readDocument reads it as text. Since 0.43.0 */
    public bool $isMessage = false;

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

    /**
     * Marks the attachment as a picture in the text (`$isInline`) with its Content-ID (angle brackets and unsafe
     * characters dropped, at most 200 characters), or as a mail in the mail (`$isMessage`, its type message/rfc822)
     */
    public function withPlacement(bool $isInline, ?string $contentId): static
    {
        $cleanContentId = $contentId !== null ? mb_substr(trim((string)preg_replace('/[^\x21-\x7E]/', '', $contentId), '<> '), 0, 200) : '';
        $this->contentId = $cleanContentId !== '' ? $cleanContentId : null;
        $this->isInline = $isInline;
        $this->isMessage = $this->mimeType === 'message/rfc822';
        return $this;
    }

    /**
     * Whether a part counts as a picture in the text: its disposition says `inline`, or it is a picture with a
     * Content-ID and no disposition `attachment`. Pure.
     */
    public static function isInlinePart(?string $disposition, ?string $mimeType, ?string $contentId): bool
    {
        $disposition = mb_strtolower(trim((string)$disposition));
        if ($disposition === 'attachment') {
            return false;
        }
        $isPicture = str_starts_with(mb_strtolower((string)$mimeType), 'image/');
        return ($disposition === 'inline' && $isPicture) || ($isPicture && $contentId !== null && trim($contentId, '<> ') !== '');
    }

    /**
     * The generated name of an unnamed part that is still listed: a picture in the text (`image-<part>.<ext>`) or a
     * mail in the mail (`<subject or "message">.eml`); empty for any other unnamed part. Pure.
     */
    public static function buildGeneratedFileName(string $partId, ?string $mimeType, ?string $messageSubject = null): string
    {
        $mimeType = mb_strtolower(trim((string)$mimeType));
        $partLabel = trim((string)preg_replace('/[^0-9.]/', '', $partId), '.');
        if ($mimeType === 'message/rfc822') {
            // the subject is the sender's: no path, no control, text-direction or invisible character in the name
            $subjectName = AgentConnectionMailAttachmentFileName::cleanFileName((string)preg_replace('/[\\\\\/:*?"<>|\x00-\x1F]+/u', ' ', (string)$messageSubject));
            return ($subjectName !== '' ? mb_substr($subjectName, 0, 120) : 'message' . ($partLabel !== '' ? '-' . $partLabel : '')) . '.eml';
        }
        if (str_starts_with($mimeType, 'image/')) {
            $extension = match ($mimeType) {
                'image/jpeg', 'image/jpg', 'image/pjpeg' => 'jpg',
                'image/png' => 'png',
                'image/gif' => 'gif',
                'image/webp' => 'webp',
                'image/svg+xml' => 'svg',
                default => 'img',
            };
            return 'image' . ($partLabel !== '' ? '-' . $partLabel : '') . '.' . $extension;
        }
        return '';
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
