<?php

declare(strict_types=1);

namespace DDD\Domain\AI\Entities\Drives;

use DDD\Domain\Base\Entities\ValueObject;
use DDD\Infrastructure\Base\DateTime\DateTime;

/**
 * One file or folder of a drive as the agent and a file card see it: facts only, never content and never a content URL.
 * The one link it may carry is {@see $openLink}: where the host's own screen shows the file.
 */
class AgentDriveFile extends ValueObject
{
    /** @var string {@see $state}: a new version waits for the malware scan; its content is not released yet */
    public const string STATE_PENDING_SCAN = 'pending scan';

    /** @var string {@see $state}: the malware scan refused the content; it will not be released */
    public const string STATE_BLOCKED = 'blocked';

    /** @var string {@see $state}: the malware scan found something and the content was put aside; it will not be released */
    public const string STATE_QUARANTINED = 'quarantined';

    /** @var string {@see $state}: name and content came from outside (an upload of a third party, a mail attachment) */
    public const string STATE_WRITTEN_BY_THIRD_PARTY = 'written by a third party';

    /**
     * @var string {@see $state}: a file a web download of THIS conversation stored (its content came from the web): the
     *      agent's own intermediate material, which it may delete without asking; its content stays untrusted
     */
    public const string STATE_OWN_WEB_DOWNLOAD = 'your web download of this conversation (content from the web)';

    /**
     * @var string {@see $state}: a file THIS conversation added whose content came from a third party (a mail attachment
     *      it saved, a file it imported): the agent's own material; its content stays untrusted
     */
    public const string STATE_OWN_THIRD_PARTY_CONTENT = 'yours, made in this conversation (content written by a third party)';

    /** @var string[] The states of a file whose content is untrusted: written by a third party, also when the agent fetched it */
    public const array STATES_WITH_THIRD_PARTY_CONTENT = [self::STATE_WRITTEN_BY_THIRD_PARTY, self::STATE_OWN_WEB_DOWNLOAD, self::STATE_OWN_THIRD_PARTY_CONTENT];

    /** @var string {@see $state}: a workspace file the drive has not committed yet */
    public const string STATE_UNCOMMITTED = 'uncommitted';

    /** @var string[] The states whose content the scan will never release */
    public const array STATES_REFUSED_BY_SCAN = [self::STATE_BLOCKED, self::STATE_QUARANTINED];

    /** @var string The text the model reads for a state of {@see STATES_REFUSED_BY_SCAN} (`%s` the state) */
    public const string REFUSED_BY_SCAN_STATE_TEXT = '%s by the scan, will not be available';

    /** @var string The text the model reads for {@see STATE_PENDING_SCAN} */
    public const string PENDING_SCAN_STATE_TEXT = 'pending scan, still being checked';

    /**
     * @var string {@see $state}: the newest version is larger than the drive's malware scan takes: it stays locked (the
     *      owner keeps seeing the version before) until a scan with a higher limit; known at once from its size
     */
    public const string STATE_ABOVE_SCAN_LIMIT = 'above the scan limit';

    /** @var string The text the model reads for {@see STATE_ABOVE_SCAN_LIMIT} when the store wrote no {@see $stateNote} */
    public const string ABOVE_SCAN_LIMIT_STATE_TEXT = 'above the scan limit: this version stays locked, the owner does not see it; make the file smaller and save again';

    /** @var string The store that holds it */
    public string $storeName = '';

    /** @var string The store's reference, e.g. `drive/812`: stable across renames and moves */
    public string $reference = '';

    /** @var string The workspace path, e.g. `drivespaces/library/Brand/Logo.svg` */
    public string $path = '';

    public string $name = '';

    public bool $isFolder = false;

    /** @var int|null Size in bytes (files) */
    public ?int $sizeBytes = null;

    public ?string $contentType = null;

    public ?DateTime $modifiedAt = null;

    /** @var int|null The number of the current version */
    public ?int $versionNumber = null;

    /** @var int|null Entries of a folder */
    public ?int $childCount = null;

    /** @var string|null A short description or the version comment */
    public ?string $description = null;

    /** @var string[] Tags */
    public array $tags = [];

    /**
     * @var string|null A state the agent must know: one of the `STATE_*` constants ({@see STATE_PENDING_SCAN},
     *      {@see STATE_BLOCKED}, {@see STATE_QUARANTINED}, {@see STATE_WRITTEN_BY_THIRD_PARTY}, {@see STATE_OWN_WEB_DOWNLOAD},
     *      {@see STATE_OWN_THIRD_PARTY_CONTENT}, {@see STATE_UNCOMMITTED}) or a short text of the store's own (`external, read-only`); null for a plain file
     */
    public ?string $state = null;

    /**
     * @var string|null The store's own sentence on the state, read instead of the state's text (e.g. for
     *      {@see STATE_ABOVE_SCAN_LIMIT}: "66.6 MB is above the scan limit of 25 MB: this version stays locked and the
     *      owner keeps seeing v1. Make the file smaller (downscale the pictures) and save again."); null: the state's text
     */
    public ?string $stateNote = null;

    /**
     * @var string|null Where the host's admin screen shows this file or folder (a path of the host, e.g.
     *      `/admin/drive?space=12&path=%2FTemplates%2Fletter.typ&file=812`), set by the store when the host configured
     *      a link; null otherwise. Never a content URL and never another origin: {@see isSafeOpenLink()}
     */
    public ?string $openLink = null;

    /**
     * Sets the open link when it is a path of the host (`/…`, not `//…`) or an absolute http(s) URL; anything else
     * (`javascript:`, `data:`, a protocol-relative URL) leaves it null.
     * @param string|null $openLink
     * @return void
     */
    public function setOpenLinkIfSafe(?string $openLink): void
    {
        $this->openLink = $openLink !== null && static::isSafeOpenLink($openLink) ? $openLink : null;
    }

    /**
     * @param string $openLink
     * @return bool true for a host path (`/…`) or an absolute http(s) URL without control characters
     */
    public static function isSafeOpenLink(string $openLink): bool
    {
        if ($openLink === '' || preg_match('/[\x00-\x20\x7f\\\\]/', $openLink) === 1) {
            return false;
        }
        if (str_starts_with($openLink, '/')) {
            return !str_starts_with($openLink, '//');
        }
        return preg_match('#^https?://[^/?\#]+#i', $openLink) === 1;
    }

    /** The store and the reference; a file without a reference (an uncommitted workspace file) by its store and path */
    public function uniqueKey(): string
    {
        return self::uniqueKeyStatic($this->storeName . ':' . ($this->reference !== '' ? $this->reference : 'path:' . $this->path));
    }

    /** One line for the model: path, kind or size, date, version, state and reference */
    public function buildLlmLine(): string
    {
        $lineParts = [$this->path . ($this->isFolder ? '/' : '')];
        if ($this->isFolder) {
            $lineParts[] = $this->childCount !== null ? $this->childCount . ' entries' : 'folder';
        } elseif ($this->sizeBytes !== null) {
            $lineParts[] = static::formatSize($this->sizeBytes);
        }
        if ($this->modifiedAt !== null) {
            $lineParts[] = $this->modifiedAt->format('Y-m-d H:i');
        }
        if ($this->versionNumber !== null && !$this->isFolder) {
            $lineParts[] = 'v' . $this->versionNumber;
        }
        $stateText = $this->buildStateText();
        if ($stateText !== null) {
            $lineParts[] = $stateText;
        }
        if ($this->tags !== []) {
            $lineParts[] = '#' . implode(' #', $this->tags);
        }
        $lineParts[] = $this->reference;
        $line = implode(' · ', $lineParts);
        return $this->description !== null && $this->description !== '' ? $line . ' — ' . $this->description : $line;
    }

    /** Whether the newest version is above the drive's scan limit ({@see STATE_ABOVE_SCAN_LIMIT}): locked, the owner does not see it */
    public function isAboveScanLimit(): bool
    {
        return $this->state === self::STATE_ABOVE_SCAN_LIMIT;
    }

    /** Whether the scan refused the content for good ({@see STATES_REFUSED_BY_SCAN}) */
    public function isRefusedByScan(): bool
    {
        return in_array($this->state, self::STATES_REFUSED_BY_SCAN, true);
    }

    /**
     * The state as the model reads it: a state the scan refused says the file will not be available
     * (`blocked by the scan, will not be available`), a pending scan that it is still being checked; any other state
     * as the store wrote it; null without a state.
     */
    public function buildStateText(): ?string
    {
        if ($this->state === null || $this->state === '') {
            return null;
        }
        if ($this->stateNote !== null && trim($this->stateNote) !== '') {
            return trim($this->stateNote);
        }
        if ($this->state === self::STATE_ABOVE_SCAN_LIMIT) {
            return self::ABOVE_SCAN_LIMIT_STATE_TEXT;
        }
        if ($this->isRefusedByScan()) {
            return sprintf(self::REFUSED_BY_SCAN_STATE_TEXT, $this->state);
        }
        if ($this->state === self::STATE_PENDING_SCAN) {
            return self::PENDING_SCAN_STATE_TEXT;
        }
        return $this->state;
    }

    public static function formatSize(int $sizeBytes): string
    {
        if ($sizeBytes < 1024) {
            return $sizeBytes . ' B';
        }
        if ($sizeBytes < 1024 * 1024) {
            return round($sizeBytes / 1024, 1) . ' KB';
        }
        if ($sizeBytes < 1024 * 1024 * 1024) {
            return round($sizeBytes / (1024 * 1024), 1) . ' MB';
        }
        return round($sizeBytes / (1024 * 1024 * 1024), 2) . ' GB';
    }
}
