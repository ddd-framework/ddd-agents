<?php

declare(strict_types=1);

namespace DDD\Domain\AI\Entities\Connections\Adapters;

use DDD\Domain\Base\Entities\ValueObject;
use DDD\Infrastructure\Validation\Constraints\Choice;

/**
 * One file a drafted or sent mail carries: the facts taken when the draft was built, never the bytes. Part of the
 * stored step arguments, so the content hash of the step covers every file (name, size, content hash): a changed file
 * is a new question. The bytes are read from {@see $fileReference} right before the provider call, under the caller's
 * rights; a file whose content no longer matches {@see $contentHash} is refused. Since 0.41.0.
 */
class AgentConnectionMailDraftAttachment extends ValueObject
{
    /** @var string A file named by the call (`files`) */
    public const string ORIGIN_FILE = 'FILE';

    /** @var string An attachment of the forwarded mail (`forwardOfMessageId`) */
    public const string ORIGIN_FORWARDED = 'FORWARDED';

    /** @var string The logo of the signature (a picture in the text) */
    public const string ORIGIN_SIGNATURE = 'SIGNATURE';

    /** @var string The file source reference the bytes are read from (`drive/812`, `mail/…`, `chatfile/…`) */
    public string $fileReference = '';

    /** @var string The plain file name the recipient sees (no folder, unsafe characters escaped) */
    public string $fileName = '';

    /** @var string|null The content type the file source measured */
    public ?string $mimeType = null;

    /** @var int|null The size in bytes the file source stated */
    public ?int $sizeBytes = null;

    /** @var string|null The sha256 of the bytes the file source stated; null when the source does not say */
    public ?string $contentHash = null;

    /** @var string Where the file comes from: FILE, FORWARDED or SIGNATURE */
    #[Choice(choices: [self::ORIGIN_FILE, self::ORIGIN_FORWARDED, self::ORIGIN_SIGNATURE])]
    public string $origin = self::ORIGIN_FILE;

    /** @var string|null Where the file lies, as a person reads it (the drive folder, "mail from Anna"); null when unknown */
    public ?string $originLabel = null;

    /** @var bool|null A picture in the text (multipart/related, referenced by `cid:`); null = an attachment */
    public ?bool $isInline = null;

    /** @var string|null The Content-ID of a picture in the text (without angle brackets) */
    public ?string $contentId = null;

    /** @var bool|null The application's file rule wanted a yes for this file when the draft was built; null = no */
    public ?bool $requiresOwnerConsent = null;

    public function isInlinePicture(): bool
    {
        return $this->isInline === true && $this->contentId !== null && $this->contentId !== '';
    }

    /** One line as a person reads it in the consent: name, size, origin */
    public function describeForApproval(): string
    {
        $parts = [$this->fileName];
        if ($this->sizeBytes !== null) {
            $parts[] = static::formatSize($this->sizeBytes);
        }
        if ($this->originLabel !== null && $this->originLabel !== '') {
            $parts[] = $this->originLabel;
        }
        return implode(', ', $parts);
    }

    /** A size as a person reads it (`240 KB`, `3.1 MB`). Pure. */
    public static function formatSize(int $sizeBytes): string
    {
        return match (true) {
            $sizeBytes >= 1048576 => round($sizeBytes / 1048576, 1) . ' MB',
            $sizeBytes >= 1024 => (int)round($sizeBytes / 1024) . ' KB',
            default => $sizeBytes . ' B',
        };
    }

    public function uniqueKey(): string
    {
        return static::uniqueKeyStatic($this->fileReference . '|' . ($this->contentId ?? ''));
    }
}
