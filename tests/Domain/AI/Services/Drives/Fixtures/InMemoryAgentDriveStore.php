<?php

declare(strict_types=1);

namespace DDD\Tests\Agents\Domain\AI\Services\Drives\Fixtures;

use DDD\Domain\AI\Entities\Conversations\Agent\AgentToolCallProvenance;
use DDD\Domain\AI\Entities\Drives\AgentDriveFile;
use DDD\Domain\AI\Entities\Drives\AgentDriveFiles;
use DDD\Domain\AI\Entities\Drives\AgentDriveListing;
use DDD\Domain\AI\Entities\Drives\AgentDriveMount;
use DDD\Domain\AI\Entities\Drives\AgentDriveMounts;
use DDD\Domain\AI\Entities\Drives\AgentDrivePath;
use DDD\Domain\AI\Entities\Drives\AgentDriveSaveResult;
use DDD\Domain\AI\Services\Drives\AgentDriveNamedMountFinder;
use DDD\Domain\AI\Services\Drives\AgentDriveStore;

/** A drive store of the tests: an own drive and a library mount, files by workspace path, saves recorded */
class InMemoryAgentDriveStore implements AgentDriveStore, AgentDriveNamedMountFinder
{
    public const string STORE_NAME = 'testdrive';

    /** @var string[] Workspace paths of the files, path => reference */
    /** @var string[] Paths of referencesByPath that are folders */
    public array $folderPaths = [];

    /** @var array<string, int> How many more reads a path answers as still in the malware scan */
    public array $pendingScanReadsByPath = [];

    /** @var array<string, string> The paths whose newest version is above the scan limit, with the store's note */
    public array $aboveScanLimitNotesByPath = [];

    public array $referencesByPath = [
        'reports/Plan.md' => 'drive/1',
        'drivespaces/library/Brand/Logo.svg' => 'drive/2',
    ];

    /** @var string[] What saveDriveFiles was asked to copy, one line per call */
    public array $savedLines = [];

    public string $libraryMode = AgentDriveMount::MODE_READ_ONLY;

    public bool $libraryIsOutwardVisible = false;

    /** @var string|null Who sees the library, as the space describes it */
    public ?string $libraryAudienceDescription = null;

    /** @var bool|null The outward-write decision the store itself makes for the library; null = left to the package */
    public ?bool $libraryOutwardWriteConsentRequired = null;

    /** @var string|null The mode of a second space `partners`; null = not mounted */
    public ?string $partnersMode = null;

    public bool $partnersIsOutwardVisible = false;

    /** @var string|null Who sees the partners space, as the space describes it */
    public ?string $partnersAudienceDescription = null;

    /** @var array<string, \Throwable> A save into the mount of this name (`''` = the own drive) throws this */
    public array $saveFailuresByMountName = [];

    /** @var array<string, \Throwable> Looking up the file at this workspace path throws this */
    public array $findFailuresByPath = [];

    /** @var string[] Spaces the store opens by name although it does not mount them: mount name => mode */
    public array $namedSpaceModesByMountName = [];

    /** @var string[] The mount names the named-mount port was asked for, in order */
    public array $askedMountNames = [];

    /** @var bool A connected drive `gdrive` (Google Drive) is mounted */
    public bool $mountsConnectedDrive = false;

    /** @var string[] References the card read leaves out (the owner's chat cannot show them) */
    public array $referencesWithoutCard = [];

    /** @var bool The card read fails */
    public bool $failsCardRead = false;

    /** @var array<string, string> The open link of a file, path => link */
    public array $openLinksByPath = [];

    /** @var array<int, int|null> The hydration keys the card read was asked with, in order */
    public array $cardHydrationKeysAsked = [];

    public function getStoreName(): string
    {
        return self::STORE_NAME;
    }

    public function findMountsOfCall(AgentToolCallProvenance $callProvenance): AgentDriveMounts
    {
        $agentDriveMounts = new AgentDriveMounts();
        $ownDrive = new AgentDriveMount();
        $ownDrive->storeName = self::STORE_NAME;
        $ownDrive->title = 'World "Sommer"';
        $ownDrive->mode = AgentDriveMount::MODE_READ_WRITE;
        $ownDrive->isOwnDrive = true;
        $agentDriveMounts->add($ownDrive);
        $library = new AgentDriveMount();
        $library->storeName = self::STORE_NAME;
        $library->mountName = 'library';
        $library->title = 'Library';
        $library->mode = $this->libraryMode;
        $library->isOutwardVisible = $this->libraryIsOutwardVisible;
        $library->audienceDescription = $this->libraryAudienceDescription;
        $library->isOutwardWriteConsentRequired = $this->libraryOutwardWriteConsentRequired;
        $agentDriveMounts->add($library);
        if ($this->partnersMode !== null) {
            $partners = new AgentDriveMount();
            $partners->storeName = self::STORE_NAME;
            $partners->mountName = 'partners';
            $partners->title = 'Partners';
            $partners->mode = $this->partnersMode;
            $partners->isOutwardVisible = $this->partnersIsOutwardVisible;
            $partners->audienceDescription = $this->partnersAudienceDescription;
            $agentDriveMounts->add($partners);
        }
        if ($this->mountsConnectedDrive) {
            $connectedDrive = new AgentDriveMount();
            $connectedDrive->storeName = self::STORE_NAME;
            $connectedDrive->mountName = 'gdrive';
            $connectedDrive->title = 'Team drive';
            $connectedDrive->mode = AgentDriveMount::MODE_READ_ONLY;
            $connectedDrive->isConnectedDrive = true;
            $connectedDrive->connectionProviderName = 'Google Drive';
            $agentDriveMounts->add($connectedDrive);
        }
        return $agentDriveMounts;
    }

    public function findNamedMountOfCall(AgentToolCallProvenance $callProvenance, string $mountName): ?AgentDriveMount
    {
        $this->askedMountNames[] = $mountName;
        if (!isset($this->namedSpaceModesByMountName[$mountName])) {
            return null;
        }
        $namedMount = new AgentDriveMount();
        $namedMount->storeName = self::STORE_NAME;
        $namedMount->mountName = $mountName;
        $namedMount->spaceKey = 'space-' . $mountName;
        $namedMount->title = 'Space ' . $mountName;
        $namedMount->mode = $this->namedSpaceModesByMountName[$mountName];
        return $namedMount;
    }

    public function listDriveFiles(AgentToolCallProvenance $callProvenance, AgentDrivePath $agentDrivePath, ?string $cursor, int $limit): AgentDriveListing
    {
        $agentDriveListing = new AgentDriveListing();
        $agentDriveListing->agentDriveMount = $agentDrivePath->agentDriveMount;
        $agentDriveListing->path = $agentDrivePath->getWorkspacePath();
        $agentDriveListing->agentDriveFiles = new AgentDriveFiles();
        foreach ($this->referencesByPath as $path => $reference) {
            if ($agentDriveListing->path === '' || str_starts_with($path, $agentDriveListing->path . '/')) {
                $agentDriveFile = $this->buildFile($path, $reference);
                $agentDriveListing->agentDriveFiles->add($agentDriveFile);
            }
        }
        return $agentDriveListing;
    }

    public function findDriveFiles(AgentToolCallProvenance $callProvenance, array $agentDrivePaths): AgentDriveFiles
    {
        $agentDriveFiles = new AgentDriveFiles();
        foreach ($agentDrivePaths as $agentDrivePath) {
            $findFailure = $this->findFailuresByPath[$agentDrivePath->getWorkspacePath()] ?? null;
            if ($findFailure !== null) {
                throw $findFailure;
            }
            foreach ($this->referencesByPath as $path => $reference) {
                if ($path === $agentDrivePath->getWorkspacePath() || $reference === $agentDrivePath->reference) {
                    $agentDriveFile = $this->buildFile($path, $reference);
                    if (($this->pendingScanReadsByPath[$path] ?? 0) > 0) {
                        $this->pendingScanReadsByPath[$path]--;
                        $agentDriveFile->state = AgentDriveFile::STATE_PENDING_SCAN;
                    }
                    if (isset($this->aboveScanLimitNotesByPath[$path])) {
                        $agentDriveFile->state = AgentDriveFile::STATE_ABOVE_SCAN_LIMIT;
                        $agentDriveFile->stateNote = $this->aboveScanLimitNotesByPath[$path];
                    }
                    $agentDriveFiles->add($agentDriveFile);
                }
            }
        }
        return $agentDriveFiles;
    }

    public function saveDriveFiles(AgentToolCallProvenance $callProvenance, array $sourcePaths, AgentDriveMount $targetMount, string $targetFolderPath): AgentDriveSaveResult
    {
        $saveFailure = $this->saveFailuresByMountName[$targetMount->mountName ?? ''] ?? null;
        if ($saveFailure !== null) {
            throw $saveFailure;
        }
        $agentDriveSaveResult = new AgentDriveSaveResult();
        $agentDriveSaveResult->savedFiles = new AgentDriveFiles();
        foreach ($sourcePaths as $sourcePath) {
            $targetPath = $targetMount->getPathPrefix() . ($targetFolderPath !== '' ? $targetFolderPath . '/' : '') . basename($sourcePath->getWorkspacePath());
            $this->savedLines[] = $sourcePath->getWorkspacePath() . ' -> ' . $targetPath;
            $agentDriveFile = $this->buildFile($targetPath, 'drive/' . (100 + count($this->savedLines)));
            $agentDriveSaveResult->savedFiles->add($agentDriveFile);
        }
        return $agentDriveSaveResult;
    }

    public function findFileCards(array $references, ?int $widgetSelfHydrationKey): AgentDriveFiles
    {
        $this->cardHydrationKeysAsked[] = $widgetSelfHydrationKey;
        if ($this->failsCardRead) {
            throw new \RuntimeException('the card read failed');
        }
        $agentDriveFiles = new AgentDriveFiles();
        foreach ($this->referencesByPath as $path => $reference) {
            if (in_array($reference, $references, true) && !in_array($reference, $this->referencesWithoutCard, true)) {
                $agentDriveFile = $this->buildFile($path, $reference);
                $agentDriveFiles->add($agentDriveFile);
            }
        }
        return $agentDriveFiles;
    }

    protected function buildFile(string $path, string $reference): AgentDriveFile
    {
        $agentDriveFile = new AgentDriveFile();
        $agentDriveFile->storeName = self::STORE_NAME;
        $agentDriveFile->reference = $reference;
        $agentDriveFile->path = $path;
        $agentDriveFile->name = basename($path);
        $agentDriveFile->isFolder = in_array($path, $this->folderPaths, true);
        $agentDriveFile->sizeBytes = $agentDriveFile->isFolder ? null : 2048;
        $agentDriveFile->versionNumber = $agentDriveFile->isFolder ? null : 1;
        if (isset($this->openLinksByPath[$path])) {
            $agentDriveFile->setOpenLinkIfSafe($this->openLinksByPath[$path]);
        }
        return $agentDriveFile;
    }
}
