<?php

declare(strict_types=1);

namespace DDD\Domain\AI\Services\Connections;

use DDD\Domain\AI\Entities\Connections\Adapters\AgentConnectionDriveItem;
use Symfony\Component\DependencyInjection\Attribute\Exclude;

/**
 * Where a file step of a connected drive acts, read from the provider and never from the tool's arguments: the drive
 * (a shared drive's name, else "My Drive"), the folder path below it and the item's own name. The target line of the
 * approval request ({@see AgentConnectionOperationsService::buildFileTargetLine()}) and the owner-consent step of a
 * file write ({@see AgentConnectionOperationsService::applyFileConsentLines()}) are built from it.
 */
#[Exclude]
class AgentConnectionFileTargetPlace
{
    /** @var string The drive the step acts in: the shared drive's name, else {@see AgentConnectionOperationsService::MY_DRIVE_NAME} */
    public string $driveName = AgentConnectionOperationsService::MY_DRIVE_NAME;

    /** @var string[] The folder names from the top of the drive down to the folder the step writes into or the item lies in; empty = the top of the drive */
    public array $folderNames = [];

    /** @var string|null The name the target line shows last: the step's new file name, else the item's own name */
    public ?string $targetName = null;

    /** @var string|null The item's current name as the provider has it (a step on an existing item); null for a new file */
    public ?string $currentItemName = null;

    /**
     * @var AgentConnectionDriveItem|null The item of a step on an existing item as the provider answered while the place
     *     was read (the drive change preview names it without a read of its own); null for a new file
     */
    public ?AgentConnectionDriveItem $item = null;

    /** The folder as an owner reads it: `the drive "Marketing"` or `the folder "Kampagnen/2027" of the drive "Marketing"` */
    public function describeFolder(): string
    {
        if ($this->folderNames === []) {
            return 'the drive "' . $this->driveName . '"';
        }
        return 'the folder "' . implode('/', $this->folderNames) . '" of the drive "' . $this->driveName . '"';
    }

    /**
     * The names an owner-facing text uses for this place: the drive and the innermost folder (either names the place
     * the owner saw).
     *
     * @return string[]
     */
    public function getPlaceNames(): array
    {
        $placeNames = [$this->driveName];
        if ($this->folderNames !== []) {
            $placeNames[] = $this->folderNames[array_key_last($this->folderNames)];
        }
        $nonEmptyPlaceNames = [];
        foreach ($placeNames as $placeName) {
            if (trim($placeName) !== '' && !in_array($placeName, $nonEmptyPlaceNames, true)) {
                $nonEmptyPlaceNames[] = $placeName;
            }
        }
        return $nonEmptyPlaceNames;
    }
}
