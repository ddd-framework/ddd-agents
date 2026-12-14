<?php

declare(strict_types=1);

namespace DDD\Domain\AI\Entities\Drives;

use DDD\Domain\AI\Entities\Conversations\Agent\Decisions\OwnerConsent\OwnerConsentLine;
use DDD\Domain\AI\Entities\Conversations\Agent\Decisions\OwnerConsent\OwnerConsentRequest;
use DDD\Domain\AI\Entities\Conversations\Agent\Decisions\OwnerConsent\StepTexts\OwnerConsentStepTexts;
use DDD\Domain\Base\Entities\ValueObject;

/**
 * One file space a conversation's agent reaches through a drive store: the agent space's own drive (paths without a
 * prefix) or a further space below `drivespaces/<mountName>/`. The mode decides what a write tool does: READ_ONLY
 * refuses, READ_WRITE writes, WRITE_WITH_CONSENT asks the owner first, naming the space and who sees it. A READ_WRITE
 * mount of an outward-visible space is written with consent unless the application decided otherwise
 * ({@see $isOutwardWriteConsentRequired}: set by the store, else by `AgentDriveStoresService` from the setting
 * `AI.drives.outwardWritesNeedConsent` and its hook `isOutwardWriteConsentRequired()`).
 */
class AgentDriveMount extends ValueObject
{
    public const string MODE_READ_ONLY = 'READ_ONLY';
    public const string MODE_READ_WRITE = 'READ_WRITE';
    public const string MODE_WRITE_WITH_CONSENT = 'WRITE_WITH_CONSENT';
    public const array MODES = [self::MODE_READ_ONLY, self::MODE_READ_WRITE, self::MODE_WRITE_WITH_CONSENT];

    /** @var string The folder below which mounted spaces appear in the workspace */
    public const string MOUNTED_SPACES_FOLDER = 'drivespaces';

    /** @var string The store that answers for this mount ({@see \DDD\Domain\AI\Services\Drives\AgentDriveStore::getStoreName()}) */
    public string $storeName = '';

    /** @var string The folder name below `drivespaces/` (e.g. `library`, `team-docs`); '' for the own drive */
    public string $mountName = '';

    /** @var string The space's id in its store, as the store understands it */
    public string $spaceKey = '';

    /** @var string The space's name for people, e.g. `World "Sommer 2026"` */
    public string $title = '';

    /** @var string One of {@see self::MODES} */
    public string $mode = self::MODE_READ_ONLY;

    /** @var bool True for the agent space's own drive: its paths carry no `drivespaces/` prefix */
    public bool $isOwnDrive = false;

    /**
     * @var bool True for a connected drive of another provider (e.g. a Google Drive of an agent connection): its search
     *     runs over the provider's API and takes seconds; `findFiles` selects it with the source of its path, never with
     *     the source `own`
     */
    public bool $isConnectedDrive = false;

    /** @var string|null The provider of a connected drive (`AgentConnection::PROVIDER_GOOGLE` …), set by its store; null = not told */
    public ?string $connectionProvider = null;

    /** @var string|null The provider's drive for people, e.g. `Google Drive` */
    public ?string $connectionProviderName = null;

    /** @var string|null The title of the connection a connected drive belongs to (one connection may mount several roots) */
    public ?string $connectionTitle = null;

    /** The provider and connection of a connected drive for the model, e.g. `Google Drive, connection Team`; null for ours */
    public function buildConnectionLabel(): ?string
    {
        if (!$this->isConnectedDrive) {
            return null;
        }
        $providerName = $this->connectionProviderName ?? ($this->connectionProvider !== null ? ucfirst(strtolower($this->connectionProvider)) : 'connected drive');
        return $this->connectionTitle !== null && $this->connectionTitle !== '' ? $providerName . ', connection ' . $this->connectionTitle : $providerName;
    }

    /**
     * @var bool True when people outside the staff see the space's files; a READ_WRITE write then needs consent unless
     *     {@see $isOutwardWriteConsentRequired} is false
     */
    public bool $isOutwardVisible = false;

    /**
     * @var bool|null Whether a write into this READ_WRITE mount of an outward-visible space asks the owner first. A
     *     store that knows it sets it (e.g. false for a connected-drive place whose writes the connection's gate
     *     decides); it is kept. Left null by the store, it is decided by
     *     `AgentDriveStoresService::isOutwardWriteConsentRequired()` for every mount of a call (the setting
     *     `AI.drives.outwardWritesNeedConsent`, default true); still null = not decided, which asks (the behaviour
     *     before the setting). An explicit WRITE_WITH_CONSENT mode and READ_ONLY are never changed by it.
     */
    public ?bool $isOutwardWriteConsentRequired = null;

    /** @var string|null Who sees the space, for the consent question and the state line (e.g. "partner users of World 31") */
    public ?string $audienceDescription = null;

    /** @var int|null Files in the space, when the store keeps a counter */
    public ?int $fileCount = null;

    public function uniqueKey(): string
    {
        return self::uniqueKeyStatic($this->storeName . ':' . ($this->isOwnDrive ? '' : $this->mountName));
    }

    /** The workspace path prefix of the mount: '' for the own drive, `drivespaces/<mountName>/` otherwise */
    public function getPathPrefix(): string
    {
        return $this->isOwnDrive ? '' : self::MOUNTED_SPACES_FOLDER . '/' . $this->mountName . '/';
    }

    /**
     * The mode a write tool applies: a READ_WRITE mount of an outward-visible space is written with consent, unless the
     * application decided that its outward writes need none ({@see $isOutwardWriteConsentRequired} false)
     */
    public function getEffectiveWriteMode(): string
    {
        if ($this->mode === self::MODE_READ_WRITE && $this->isOutwardVisible && $this->isOutwardWriteConsentRequired !== false) {
            return self::MODE_WRITE_WITH_CONSENT;
        }
        return in_array($this->mode, self::MODES, true) ? $this->mode : self::MODE_READ_ONLY;
    }

    /**
     * The consequence line of a write into this space for the owner's consent step, as a text key
     * ({@see OwnerConsentStepTexts::DRIVE_WRITE_AUDIENCE_CONSEQUENCE_LINE_MESSAGE}): the English line reads
     * `people of that space (<audience>) see the change`, the owner's screen translates the template.
     */
    public function buildWriteConsentConsequenceLine(): OwnerConsentLine
    {
        if ($this->audienceDescription !== null && trim($this->audienceDescription) !== '') {
            return OwnerConsentLine::of(OwnerConsentStepTexts::DRIVE_WRITE_AUDIENCE_CONSEQUENCE_LINE_MESSAGE, ['audience' => $this->audienceDescription]);
        }
        return OwnerConsentLine::of(OwnerConsentStepTexts::DRIVE_WRITE_CONSEQUENCE_LINE_MESSAGE);
    }

    /**
     * The bundle key of the owner steps that write into this mount (`drive-write|<store>|<space key>`): the writes of one
     * turn into the same space join one card ({@see OwnerConsentRequest::$bundleKey}). A drive store sets it on the
     * consent requests of its own write tools.
     */
    public function buildWriteBundleKey(): string
    {
        return OwnerConsentRequest::buildDriveWriteBundleKey($this->storeName, $this->spaceKey);
    }

    /** One line for the model's state note, e.g. `mount drivespaces/library · internal · rw · 2,310 files` */
    public function buildStateLine(): string
    {
        $modeText = match ($this->getEffectiveWriteMode()) {
            self::MODE_READ_WRITE => 'rw',
            self::MODE_WRITE_WITH_CONSENT => 'write with consent',
            default => 'read-only',
        };
        $lineParts = [
            $this->isOwnDrive ? 'drive ' . $this->title : 'mount ' . rtrim($this->getPathPrefix(), '/') . ($this->isConnectedDrive ? ' (' . $this->buildConnectionLabel() . ')' : ''),
            $this->isOutwardVisible ? ($this->audienceDescription ?? 'outward-visible') : 'internal',
            $modeText,
        ];
        if ($this->fileCount !== null) {
            $lineParts[] = number_format($this->fileCount) . ' files';
        }
        return implode(' · ', $lineParts);
    }
}
