<?php

declare(strict_types=1);

namespace DDD\Domain\AI\Entities\Drives;

use DDD\Domain\Base\Entities\ObjectSet;

/**
 * The drive mounts of one conversation, the own drive first.
 *
 * @property AgentDriveMount[] $elements
 * @method AgentDriveMount|null first()
 * @method AgentDriveMount|null getByUniqueKey(string $uniqueKey)
 * @method AgentDriveMount[] getElements()
 */
class AgentDriveMounts extends ObjectSet
{
    /**
     * @var string[] Places the call does NOT mount and why, for the model to tell the owner (a connected drive set "Only
     *     for me" in a conversation others read); a store adds them, {@see buildOmissionNoteLines()} gives them to the platform note of the drive
     *     tools (beside the screened result: they speak to the model)
     */
    public array $omissionNotes = [];

    /** Adds a note on a place this call does not mount (each text once) */
    public function addOmissionNote(string $omissionNote): static
    {
        $omissionNote = trim($omissionNote);
        if ($omissionNote !== '' && !in_array($omissionNote, $this->omissionNotes, true)) {
            $this->omissionNotes[] = $omissionNote;
        }
        return $this;
    }

    /** The agent space's own drive, null when no store gives one */
    public function findOwnDrive(): ?AgentDriveMount
    {
        foreach ($this->getElements() as $agentDriveMount) {
            if ($agentDriveMount->isOwnDrive) {
                return $agentDriveMount;
            }
        }
        return null;
    }

    /** Whether a connected drive (a provider's drive, e.g. Google Drive) is among the mounts */
    public function hasConnectedDrive(): bool
    {
        foreach ($this->getElements() as $agentDriveMount) {
            if ($agentDriveMount->isConnectedDrive) {
                return true;
            }
        }
        return false;
    }

    /** The mount below `drivespaces/<mountName>/`, null when there is none */
    public function findByMountName(string $mountName): ?AgentDriveMount
    {
        foreach ($this->getElements() as $agentDriveMount) {
            if (!$agentDriveMount->isOwnDrive && $agentDriveMount->mountName === $mountName) {
                return $agentDriveMount;
            }
        }
        return null;
    }

    /** One state-note line per mount */
    public function buildStateLines(): string
    {
        $stateLines = [];
        foreach ($this->getElements() as $agentDriveMount) {
            $stateLines[] = $agentDriveMount->buildStateLine();
        }
        return implode("\n", $stateLines);
    }

    /** @return string[] One `Not mounted here: …` line per omission note */
    public function buildOmissionNoteLines(): array
    {
        return array_map(static fn (string $omissionNote): string => 'Not mounted here: ' . $omissionNote, $this->omissionNotes);
    }
}
