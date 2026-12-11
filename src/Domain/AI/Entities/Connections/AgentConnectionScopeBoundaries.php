<?php

declare(strict_types=1);

namespace DDD\Domain\AI\Entities\Connections;

use DDD\Domain\Base\Entities\ObjectSet;

/**
 * The boundaries of a connection or of one release. Empty = no limit on that side.
 *
 * @property AgentConnectionScopeBoundary[] $elements
 * @method AgentConnectionScopeBoundary[] getElements()
 * @method AgentConnectionScopeBoundary|null first()
 */
class AgentConnectionScopeBoundaries extends ObjectSet
{
    public static function ofBoundaries(AgentConnectionScopeBoundary ...$scopeBoundaries): static
    {
        $boundariesSet = new static();
        foreach ($scopeBoundaries as $scopeBoundary) {
            $boundariesSet->add($scopeBoundary);
        }
        return $boundariesSet;
    }

    /** @return string[] the values of one kind */
    public function getValuesOfKind(string $kind): array
    {
        $values = [];
        foreach ($this->getElements() as $scopeBoundary) {
            if ($scopeBoundary->kind === $kind && $scopeBoundary->value !== '') {
                $values[] = $scopeBoundary->value;
            }
        }
        return $values;
    }

    /** Whether these are the boundaries of a release made only for released drive roots ({@see AgentConnectionScopeBoundary::KIND_DRIVE_ROOTS_ONLY}) */
    public function isDriveRootsOnly(): bool
    {
        return $this->getValuesOfKind(AgentConnectionScopeBoundary::KIND_DRIVE_ROOTS_ONLY) !== [];
    }

    /**
     * The boundaries of a release made only for released drive roots: the marker and one folder line per root
     *
     * @param string[] $driveRootItemIds
     */
    public static function forDriveRootsOnly(array $driveRootItemIds): static
    {
        $scopeBoundaries = static::ofBoundaries(AgentConnectionScopeBoundary::of(AgentConnectionScopeBoundary::KIND_DRIVE_ROOTS_ONLY, AgentConnectionScopeBoundary::DRIVE_ROOTS_ONLY_VALUE));
        foreach ($driveRootItemIds as $driveRootItemId) {
            $scopeBoundaries = $scopeBoundaries->withBoundary(AgentConnectionScopeBoundary::KIND_FOLDER, (string)$driveRootItemId, true);
        }
        return $scopeBoundaries;
    }

    /** Whether one stored boundary cannot be read (an unknown kind, no value): the boundaries then limit to nothing */
    public function hasUnreadableBoundary(): bool
    {
        foreach ($this->getElements() as $scopeBoundary) {
            if (!$scopeBoundary instanceof AgentConnectionScopeBoundary || !$scopeBoundary->isReadable()) {
                return true;
            }
        }
        return false;
    }

    /** A copy with the boundary added (once) or removed */
    public function withBoundary(string $kind, string $value, bool $isPresent): static
    {
        $changedBoundaries = new static();
        foreach ($this->getElements() as $scopeBoundary) {
            if ($scopeBoundary->kind === $kind && strcasecmp($scopeBoundary->value, $value) === 0) {
                continue;
            }
            $changedBoundaries->add($scopeBoundary);
        }
        if ($isPresent) {
            $addedBoundary = AgentConnectionScopeBoundary::of($kind, $value);
            $changedBoundaries->add($addedBoundary);
        }
        return $changedBoundaries;
    }

    /**
     * The drive roots a release to `$agentSpaceId` may not use: every root restricted to agent spaces
     * ({@see AgentConnectionScopeBoundary::KIND_FOLDER_AGENT_SPACE}) without a line for that space. Null = no space
     * (every restricted root is withheld).
     *
     * @return string[]
     */
    public function getDriveRootIdsWithheldFromAgentSpace(?int $agentSpaceId): array
    {
        $isReleasedByItemId = [];
        foreach ($this->getElements() as $scopeBoundary) {
            if (!$scopeBoundary->isDriveRootAgentSpaceLine()) {
                continue;
            }
            $isReleasedHere = $agentSpaceId !== null && $scopeBoundary->agentSpaceId === $agentSpaceId;
            $isReleasedByItemId[$scopeBoundary->value] = ($isReleasedByItemId[$scopeBoundary->value] ?? false) || $isReleasedHere;
        }
        return array_map('strval', array_keys(array_filter($isReleasedByItemId, static fn(bool $isReleased): bool => !$isReleased)));
    }

    /** Whether the drive root is restricted to agent spaces (its restriction line stands) */
    public function isDriveRootRestrictedToAgentSpaces(string $itemId): bool
    {
        foreach ($this->getElements() as $scopeBoundary) {
            if ($scopeBoundary->isDriveRootAgentSpaceLine() && $scopeBoundary->value === $itemId) {
                return true;
            }
        }
        return false;
    }

    /**
     * A copy with one line of a restricted drive root added (once) or removed: with `$agentSpaceId` the space that
     * may use the root, without one the restriction itself
     */
    public function withDriveRootAgentSpace(string $itemId, ?int $agentSpaceId, bool $isPresent): static
    {
        $changedBoundaries = new static();
        foreach ($this->getElements() as $scopeBoundary) {
            if ($scopeBoundary->isDriveRootAgentSpaceLine() && $scopeBoundary->value === $itemId && $scopeBoundary->agentSpaceId === $agentSpaceId) {
                continue;
            }
            $changedBoundaries->add($scopeBoundary);
        }
        if ($isPresent) {
            $addedBoundary = AgentConnectionScopeBoundary::ofDriveRootInAgentSpace($itemId, $agentSpaceId);
            $changedBoundaries->add($addedBoundary);
        }
        return $changedBoundaries;
    }

    /** A copy without any agent-space line of one drive root (it follows the releases of its connection again) */
    public function withoutAgentSpacesOfDriveRoot(string $itemId): static
    {
        $changedBoundaries = new static();
        foreach ($this->getElements() as $scopeBoundary) {
            if ($scopeBoundary->isDriveRootAgentSpaceLine() && $scopeBoundary->value === $itemId) {
                continue;
            }
            $changedBoundaries->add($scopeBoundary);
        }
        return $changedBoundaries;
    }

    /**
     * A copy that carries the system lines ({@see AgentConnectionScopeBoundary::SYSTEM_KINDS}) of `$storedBoundaries`
     * instead of its own: boundaries taken from a request never add or drop a line the package writes itself.
     */
    public function withSystemBoundariesOf(?AgentConnectionScopeBoundaries $storedBoundaries): static
    {
        $mergedBoundaries = new static();
        foreach ($this->getElements() as $scopeBoundary) {
            if (!in_array($scopeBoundary->kind, AgentConnectionScopeBoundary::SYSTEM_KINDS, true)) {
                $mergedBoundaries->add($scopeBoundary);
            }
        }
        foreach ($storedBoundaries?->getElements() ?? [] as $storedBoundary) {
            if (in_array($storedBoundary->kind, AgentConnectionScopeBoundary::SYSTEM_KINDS, true) && !$mergedBoundaries->contains($storedBoundary)) {
                $mergedBoundaries->add($storedBoundary);
            }
        }
        return $mergedBoundaries;
    }

    /**
     * The step of a folder for the team of this release ({@see AgentConnectionScopeBoundary::KIND_FOLDER_LEVEL}); null =
     * as the account
     */
    public function findFolderLevel(int $agentConnectionDriveRootId): ?string
    {
        foreach ($this->getElements() as $scopeBoundary) {
            if ($scopeBoundary->isFolderLevelLine() && $scopeBoundary->value === (string)$agentConnectionDriveRootId) {
                return $scopeBoundary->level;
            }
        }
        return null;
    }

    /** A copy with the folder's team step set (`$level`) or removed (null) */
    public function withFolderLevel(int $agentConnectionDriveRootId, ?string $level): static
    {
        $changedBoundaries = $this->withBoundary(AgentConnectionScopeBoundary::KIND_FOLDER_LEVEL, (string)$agentConnectionDriveRootId, false);
        if ($level !== null) {
            $folderLevelLine = AgentConnectionScopeBoundary::ofFolderLevel($agentConnectionDriveRootId, $level);
            $changedBoundaries->add($folderLevelLine);
        }
        return $changedBoundaries;
    }

    /** A copy that carries the folder steps of `$otherBoundaries` (a release that replaces another keeps them) */
    public function withFolderLevelsOf(?AgentConnectionScopeBoundaries $otherBoundaries): static
    {
        $changedBoundaries = new static();
        foreach ($this->getElements() as $scopeBoundary) {
            $changedBoundaries->add($scopeBoundary);
        }
        foreach ($otherBoundaries?->getElements() ?? [] as $otherBoundary) {
            if ($otherBoundary->isFolderLevelLine() && $otherBoundary->level !== null && $changedBoundaries->findFolderLevel((int)$otherBoundary->value) === null) {
                $folderLevelLine = AgentConnectionScopeBoundary::ofFolderLevel((int)$otherBoundary->value, $otherBoundary->level);
                $changedBoundaries->add($folderLevelLine);
            }
        }
        return $changedBoundaries;
    }

    /** Only the kinds a request may set ({@see AgentConnectionScopeBoundary::KINDS}) and non-empty values, each once */
    public function normalized(): static
    {
        $normalizedBoundaries = new static();
        foreach ($this->getElements() as $scopeBoundary) {
            $cleanBoundary = AgentConnectionScopeBoundary::of($scopeBoundary->kind, $scopeBoundary->value);
            if ($cleanBoundary->value === '' || !in_array($cleanBoundary->kind, AgentConnectionScopeBoundary::KINDS, true) || $normalizedBoundaries->contains($cleanBoundary)) {
                continue;
            }
            $normalizedBoundaries->add($cleanBoundary);
        }
        return $normalizedBoundaries;
    }

    /** A stable text for cache keys */
    public function fingerprintText(): string
    {
        $lines = [];
        foreach ($this->getElements() as $scopeBoundary) {
            $lines[] = $scopeBoundary->kind . ':' . $scopeBoundary->value . ($scopeBoundary->agentSpaceId !== null ? '@' . $scopeBoundary->agentSpaceId : '')
                . ($scopeBoundary->level !== null ? '=' . $scopeBoundary->level : '');
        }
        sort($lines);
        return implode("\n", $lines);
    }
}
