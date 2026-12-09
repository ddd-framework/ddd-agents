<?php

declare(strict_types=1);

namespace DDD\Domain\AI\Entities\Storage;

use DDD\Domain\Base\Entities\ObjectSet;

/**
 * The places where the agent's tools keep files, in the order the providers named them.
 *
 * @property AgentStoragePlace[] $elements
 * @method AgentStoragePlace|null first()
 * @method AgentStoragePlace[] getElements()
 */
class AgentStoragePlaces extends ObjectSet
{
    /**
     * The place of a path of the own drive: the place with the longest {@see AgentStoragePlace::$drivePathPrefix} the
     * path starts with (`.agent/web/acme.de/logo.png` → `.agent/`, any other path → the place with the prefix ``);
     * on a tie the first named. Null when no place covers the path.
     */
    public function findPlaceOfDrivePath(string $drivePath): ?AgentStoragePlace
    {
        $drivePath = ltrim($drivePath, '/');
        if (str_starts_with($drivePath, 'workspace/')) {
            $drivePath = substr($drivePath, strlen('workspace/'));
        }
        $foundPlace = null;
        $foundPrefixLength = -1;
        foreach ($this->getElements() as $agentStoragePlace) {
            $drivePathPrefix = $agentStoragePlace->drivePathPrefix;
            if ($drivePathPrefix === null) {
                continue;
            }
            $drivePathPrefix = ltrim($drivePathPrefix, '/');
            // `.agent/` covers `.agent` itself and everything below it, never `.agentx/`
            if ($drivePathPrefix !== '' && !str_starts_with($drivePath . '/', $drivePathPrefix)) {
                continue;
            }
            if (strlen($drivePathPrefix) > $foundPrefixLength) {
                $foundPlace = $agentStoragePlace;
                $foundPrefixLength = strlen($drivePathPrefix);
            }
        }
        return $foundPlace;
    }

    /**
     * Gives every place that names {@see AgentStoragePlace::$lifetimeFromDrivePath} the lifetime of the own drive's
     * place of that path (a place that states its own lifetime, never another derived one); a place no drive place
     * covers says so. Called once after every provider contributed.
     */
    public function resolveLifetimesFromDrivePaths(): void
    {
        $statingPlaces = new static();
        foreach ($this->getElements() as $agentStoragePlace) {
            if ($agentStoragePlace->lifetimeFromDrivePath === null) {
                $statingPlaces->add($agentStoragePlace);
            }
        }
        foreach ($this->getElements() as $agentStoragePlace) {
            if ($agentStoragePlace->lifetimeFromDrivePath === null) {
                continue;
            }
            $drivePlace = $statingPlaces->findPlaceOfDrivePath($agentStoragePlace->lifetimeFromDrivePath);
            if ($drivePlace === null) {
                $agentStoragePlace->lifetime = 'as its folder ' . $agentStoragePlace->lifetimeFromDrivePath . ' of the own drive (no drive states it here)';
                continue;
            }
            $agentStoragePlace->takeLifetimeOf($drivePlace);
        }
    }

    /**
     * The markdown lines of every place, grouped by system in the order the systems were first named.
     *
     * @return string[]
     */
    public function describeLines(): array
    {
        $linesBySystem = [];
        foreach ($this->getElements() as $agentStoragePlace) {
            $linesBySystem[$agentStoragePlace->system][] = $agentStoragePlace->describeLine();
        }
        $lines = [];
        foreach ($linesBySystem as $system => $systemLines) {
            $lines[] = '## ' . $system;
            array_push($lines, ...$systemLines);
        }
        return $lines;
    }
}
