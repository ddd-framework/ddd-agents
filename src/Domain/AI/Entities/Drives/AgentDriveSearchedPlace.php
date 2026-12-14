<?php

declare(strict_types=1);

namespace DDD\Domain\AI\Entities\Drives;

use DDD\Domain\Base\Entities\ValueObject;

/**
 * One place a `findFiles` call searched (a mount: the own drive, a mounted space, a connected drive) with what it
 * found there: the head of the file search widget ("searched in Admin-Team, Library and Google Drive") and its counter
 * per place.
 */
class AgentDriveSearchedPlace extends ValueObject
{
    /** @var string The place as people read it: `own drive`, the mount's title */
    public string $name = '';

    /** @var string The mount path (`drivespaces/<name>`); empty for the own drive */
    public string $mountPath = '';

    /** @var string The store that holds the place ({@see AgentDriveFile::$storeName}) */
    public string $storeName = '';

    /** @var int The hits of this place in the answer */
    public int $hitCount = 0;

    /** @var int The weaker hits the store left below its quality cut in this place (not in the answer) */
    public int $belowCutCount = 0;

    /**
     * @var string|null What the store searched in this place: `FOLDER` (a folder with its subfolders), `SPACE`,
     *      `ALL_SPACES`, `CONNECTED_DRIVE`; null when the store does not tell
     */
    public ?string $scope = null;

    /** @var string The result set this place's hits are in ({@see AgentDriveFindResultSet::$placeKey}): `own` for every space of ours */
    public string $placeKey = '';

    /** @var bool The place is a connected drive's root */
    public bool $isConnectedDrive = false;

    public static function of(string $name, string $mountPath, string $storeName): static
    {
        $agentDriveSearchedPlace = new static();
        $agentDriveSearchedPlace->name = $name;
        $agentDriveSearchedPlace->mountPath = $mountPath;
        $agentDriveSearchedPlace->storeName = $storeName;
        return $agentDriveSearchedPlace;
    }

    public function uniqueKey(): string
    {
        return static::uniqueKeyStatic($this->storeName . ':' . $this->mountPath . ':' . $this->name);
    }
}
