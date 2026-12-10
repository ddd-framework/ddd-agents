<?php

declare(strict_types=1);

namespace DDD\Domain\AI\Entities\Evals;

use DDD\Domain\Base\Entities\ValueObject;

/**
 * The drive check after an evaluation run (`expect.driveAfterRun`): which files lie where in the drive the case's
 * tools reach once the agent finished, and which must be gone. No model judges it: the harness lists the folders the
 * patterns name, through the drive stores, as the case's own workspace (its scratch drive).
 *
 * The block:
 * ```
 * { "present": ["out/sponsors/sources.json", {"path": "out/sponsors/*.png", "minCount": 5, "maxCount": 9}],
 *   "absent": ["work/**", ".agent/web/**"] }
 * ```
 * A pattern is a path of the drive as the agent's file tools write it (relative to the own drive's root,
 * `drivespaces/<mount>/…` for a further mount): `*` matches within one path segment, `**` across segments, `?` one
 * character; case-sensitive, as the drive. `present` needs at least one matching FILE (or `minCount`, at most
 * `maxCount`), `absent` none. Only files count: an emptied folder that stays is no failure.
 *
 * The harness lists only the folders the patterns name before their first wildcard ({@see buildListedFolders()}), so a
 * system folder (`work/`, `.agent/`) is reached by naming it; a folder that does not exist lists no file. A listing
 * stops after {@see MAX_LISTED_FILES} files; a check that reached the cap says so in its failure.
 *
 * @phpstan-consistent-constructor
 */
class AgentEvalDriveAfterRunCheck extends ValueObject
{
    /** @var int The most files the harness lists for one check (every folder together) */
    public const int MAX_LISTED_FILES = 2000;

    /** @var string The block key of the patterns that must match */
    public const string KEY_PRESENT = 'present';

    /** @var string The block key of the patterns that must not match */
    public const string KEY_ABSENT = 'absent';

    /** @var array<string, mixed> The decoded `driveAfterRun` block as the case states it */
    public array $driveAfterRunBlock = [];

    /** @var AgentEvalDrivePathExpectations|null Every pattern, `present` ones first */
    public ?AgentEvalDrivePathExpectations $drivePathExpectations = null;

    /**
     * The check of a decoded `expect.driveAfterRun` block: entries without a path are dropped.
     *
     * @param array<string, mixed> $driveAfterRunBlock
     */
    public static function fromDriveAfterRunBlock(array $driveAfterRunBlock): static
    {
        $agentEvalDriveAfterRunCheck = static::newInstance();
        $agentEvalDriveAfterRunCheck->driveAfterRunBlock = $driveAfterRunBlock;
        $agentEvalDriveAfterRunCheck->drivePathExpectations = AgentEvalDrivePathExpectations::newInstance();
        foreach ((array)($driveAfterRunBlock[static::KEY_PRESENT] ?? []) as $presentEntry) {
            $agentEvalDrivePathExpectation = AgentEvalDrivePathExpectation::fromBlockEntry($presentEntry, 1, null);
            if ($agentEvalDrivePathExpectation !== null) {
                $agentEvalDriveAfterRunCheck->drivePathExpectations->add($agentEvalDrivePathExpectation);
            }
        }
        foreach ((array)($driveAfterRunBlock[static::KEY_ABSENT] ?? []) as $absentEntry) {
            $agentEvalDrivePathExpectation = AgentEvalDrivePathExpectation::fromBlockEntry($absentEntry, 0, 0);
            if ($agentEvalDrivePathExpectation !== null) {
                $agentEvalDriveAfterRunCheck->drivePathExpectations->add($agentEvalDrivePathExpectation);
            }
        }
        return $agentEvalDriveAfterRunCheck;
    }

    /**
     * The block as the case states it.
     *
     * @return array<string, mixed>
     */
    public function toArray(): array
    {
        return $this->driveAfterRunBlock;
    }

    /** Whether the block names at least one pattern. */
    public function hasExpectations(): bool
    {
        return $this->drivePathExpectations !== null && $this->drivePathExpectations->count() > 0;
    }

    /**
     * The folders the harness lists: per pattern the segments before the first one with a wildcard (the folder that
     * holds a pattern without a wildcard), without folders below another listed one. `''` = the root of the own drive.
     *
     * @return string[]
     */
    public function buildListedFolders(): array
    {
        $listedFolders = [];
        foreach ($this->drivePathExpectations?->getElements() ?? [] as $agentEvalDrivePathExpectation) {
            $listedFolders[] = static::findFolderBeforeFirstWildcard($agentEvalDrivePathExpectation->pathPattern);
        }
        $listedFolders = array_values(array_unique($listedFolders));
        sort($listedFolders);
        $outermostFolders = [];
        foreach ($listedFolders as $listedFolder) {
            foreach ($outermostFolders as $outermostFolder) {
                if ($outermostFolder === '' || str_starts_with($listedFolder . '/', $outermostFolder . '/')) {
                    continue 2;
                }
            }
            $outermostFolders[] = $listedFolder;
        }
        return $outermostFolders;
    }

    /** The folder a pattern starts in: its segments before the first segment with a wildcard, without the last segment. */
    public static function findFolderBeforeFirstWildcard(string $pattern): string
    {
        $segments = explode('/', $pattern);
        $folderSegments = [];
        foreach (array_slice($segments, 0, -1) as $segment) {
            if (strpbrk($segment, '*?') !== false) {
                break;
            }
            $folderSegments[] = $segment;
        }
        return implode('/', $folderSegments);
    }

    /** Whether a drive path matches a pattern: `**` any segments, `*` within a segment, `?` one character. */
    public static function matchesPattern(string $pattern, string $path): bool
    {
        $regex = '';
        $patternLength = strlen($pattern);
        for ($position = 0; $position < $patternLength; $position++) {
            $character = $pattern[$position];
            if ($character === '*' && ($pattern[$position + 1] ?? '') === '*') {
                // `**/` also matches no folder at all
                if (($pattern[$position + 2] ?? '') === '/') {
                    $regex .= '(?:.*/)?';
                    $position += 2;
                    continue;
                }
                $regex .= '.*';
                $position++;
                continue;
            }
            $regex .= match ($character) {
                '*' => '[^/]*',
                '?' => '[^/]',
                default => preg_quote($character, '#'),
            };
        }
        return preg_match('#^' . $regex . '$#u', ltrim($path, '/')) === 1;
    }

    /**
     * The failures of the expectations over the files the harness listed: one sentence per expectation that does not
     * hold, naming the files that matched (at most five) or that none did.
     *
     * @param string[] $listedFilePaths the files found below the listed folders, as drive paths
     * @param bool $isListingCut whether the listing stopped at {@see MAX_LISTED_FILES}
     * @return string[]
     */
    public function evaluateListedFiles(array $listedFilePaths, bool $isListingCut): array
    {
        $failures = [];
        foreach ($this->drivePathExpectations?->getElements() ?? [] as $agentEvalDrivePathExpectation) {
            $matchingPaths = [];
            foreach ($listedFilePaths as $listedFilePath) {
                if (static::matchesPattern($agentEvalDrivePathExpectation->pathPattern, $listedFilePath)) {
                    $matchingPaths[] = $listedFilePath;
                }
            }
            $matchCount = count($matchingPaths);
            if ($agentEvalDrivePathExpectation->holdsForMatchCount($matchCount)) {
                continue;
            }
            $failures[] = sprintf(
                'driveAfterRun[%s] %s — %s%s',
                $agentEvalDrivePathExpectation->pathPattern,
                $agentEvalDrivePathExpectation->describeExpectedCount(),
                $matchCount === 0 ? 'no file matches' : $matchCount . ' match: ' . implode(', ', array_slice($matchingPaths, 0, 5)) . ($matchCount > 5 ? ', …' : ''),
                $isListingCut ? ' (the listing stopped at ' . static::MAX_LISTED_FILES . ' files)' : ''
            );
        }
        return $failures;
    }
}
