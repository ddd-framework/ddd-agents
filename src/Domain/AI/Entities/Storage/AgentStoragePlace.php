<?php

declare(strict_types=1);

namespace DDD\Domain\AI\Entities\Storage;

use DDD\Domain\Base\Entities\ValueObject;

/**
 * One place where the agent's tools keep files, as a package states it from its LIVE configuration (never a number
 * written into a skill): what the place holds, how long a file lives there, whether it is malware-scanned, who cleans
 * it up. A {@see \DDD\Domain\AI\Services\Storage\AgentStorageFactsProvider} contributes its places; `describeStorage`
 * lists them and the tools that store a file name the lifetime of its folder from them
 * ({@see AgentStoragePlaces::findPlaceOfDrivePath()}).
 */
class AgentStoragePlace extends ValueObject
{
    /** @var string The system the place belongs to, e.g. `Sandbox workspace`, `Own drive`, `Web downloads` */
    public string $system = '';

    /** @var string Where it is, as the agent names it in a tool call: `work/<conversation>/`, `.agent/web/<domain>/` */
    public string $location = '';

    /**
     * @var string|null The path prefix in the own drive this place covers (`work/`, `.agent/`, `out/`; `` = every other
     *     path of the own drive), for the lifetime of a stored file; null when the place is no folder of the own drive
     *     (a connected drive, the sandbox's /tmp)
     */
    public ?string $drivePathPrefix = null;

    /**
     * @var string|null A place whose files live as the own drive's place of this path (the sandbox's `out/` in a drive
     *     workspace, the browser's web root below `.agent/`): its lifetime, scan, visibility and cleanup are taken from
     *     that place ({@see AgentStoragePlaces::resolveLifetimesFromDrivePaths()}), so only the drive states them
     */
    public ?string $lifetimeFromDrivePath = null;

    /** @var string What lies there, in a few words */
    public string $holds = '';

    /** @var string How long a file lives there, as a sentence part: `7 days after its last change`, `until someone deletes it` */
    public string $lifetime = '';

    /** @var int|null The days of the lifetime; null when a file stays until someone deletes it (or the lifetime is unknown) */
    public ?int $lifetimeDays = null;

    /** @var bool|null Whether files there go through the malware scan; null when the place does not say */
    public ?bool $isScanned = null;

    /** @var bool Whether people do not see the place in their file lists (a system folder) */
    public bool $isHidden = false;

    /** @var string Who or what removes the files: `the drive's daily maintenance`, `nobody` */
    public string $cleanedUpBy = '';

    /** @var string|null One more fact the agent needs to plan by (read-only, a quota, where to move what must stay) */
    public ?string $note = null;

    public function uniqueKey(): string
    {
        return static::uniqueKeyStatic($this->system . '|' . $this->location);
    }

    /** Takes lifetime, scan, visibility and cleanup from the place its files live in ({@see $lifetimeFromDrivePath}) */
    public function takeLifetimeOf(AgentStoragePlace $drivePlace): void
    {
        $this->lifetime = $drivePlace->lifetime;
        $this->lifetimeDays = $drivePlace->lifetimeDays;
        $this->isScanned ??= $drivePlace->isScanned;
        $this->isHidden = $this->isHidden || $drivePlace->isHidden;
        $this->cleanedUpBy = $drivePlace->cleanedUpBy;
    }

    /** Whether a file stays there until someone deletes it */
    public function isKeptUntilDeleted(): bool
    {
        return $this->lifetimeDays === null;
    }

    /** One markdown line: `- **location** (system): holds — lifetime; scanned; hidden; cleaned up by …. note` */
    public function describeLine(): string
    {
        $facts = [$this->lifetime !== '' ? 'lives ' . $this->lifetime : 'lifetime not stated'];
        if ($this->isScanned !== null) {
            $facts[] = $this->isScanned ? 'malware-scanned' : 'NOT malware-scanned';
        }
        if ($this->isHidden) {
            $facts[] = 'hidden from people\'s file lists';
        }
        if ($this->cleanedUpBy !== '') {
            $facts[] = 'cleaned up by ' . $this->cleanedUpBy;
        }
        return '- **' . $this->location . '** (' . $this->system . '): ' . $this->holds . ' — ' . implode('; ', $facts) . '.'
            . ($this->note !== null && $this->note !== '' ? ' ' . $this->note : '');
    }

    /** The sentence a tool adds to a stored file's folder: `Stored under X: lives …, malware-scanned, hidden.` */
    public function describeStoredUnder(string $folderPath): string
    {
        $facts = [$this->lifetime !== '' ? 'lives ' . $this->lifetime : 'lifetime not stated'];
        if ($this->isHidden) {
            $facts[] = 'hidden from people\'s file lists';
        }
        if ($this->cleanedUpBy !== '' && !$this->isKeptUntilDeleted()) {
            $facts[] = 'cleaned up by ' . $this->cleanedUpBy;
        }
        return 'Stored under ' . rtrim($folderPath, '/') . '/: ' . implode(', ', $facts) . '.';
    }
}
