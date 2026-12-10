<?php

declare(strict_types=1);

namespace DDD\Domain\AI\Entities\Evals;

use DDD\Domain\Base\Entities\ValueObject;

/**
 * One pattern of the drive check after an evaluation run ({@see AgentEvalDriveAfterRunCheck}): a drive path pattern
 * and how many files must match it — `present` at least one (or `minCount`, at most `maxCount`), `absent` none.
 *
 * @phpstan-consistent-constructor
 */
class AgentEvalDrivePathExpectation extends ValueObject
{
    /** @var string The pattern: `*` within a segment, `**` across segments, `?` one character */
    public string $pathPattern = '';

    /** @var int The fewest files that must match */
    public int $minCount = 1;

    /** @var int|null The most files that may match; null = no ceiling, 0 = absent */
    public ?int $maxCount = null;

    /**
     * The expectation of one `present` or `absent` entry: a pattern as a string, or `{path, minCount?, maxCount?}`;
     * null without a path.
     */
    public static function fromBlockEntry(mixed $blockEntry, int $defaultMinCount, ?int $defaultMaxCount): ?static
    {
        $path = is_string($blockEntry) ? $blockEntry : (is_array($blockEntry) && is_string($blockEntry['path'] ?? null) ? $blockEntry['path'] : '');
        $path = trim(ltrim(trim($path), '/'));
        if ($path === '') {
            return null;
        }
        $agentEvalDrivePathExpectation = static::newInstance();
        $agentEvalDrivePathExpectation->pathPattern = $path;
        $agentEvalDrivePathExpectation->minCount = is_array($blockEntry) && is_numeric($blockEntry['minCount'] ?? null) ? max(0, (int)$blockEntry['minCount']) : $defaultMinCount;
        $agentEvalDrivePathExpectation->maxCount = is_array($blockEntry) && is_numeric($blockEntry['maxCount'] ?? null) ? max(0, (int)$blockEntry['maxCount']) : $defaultMaxCount;
        return $agentEvalDrivePathExpectation;
    }

    /** Whether a number of matching files holds the expectation. */
    public function holdsForMatchCount(int $matchCount): bool
    {
        return $matchCount >= $this->minCount && ($this->maxCount === null || $matchCount <= $this->maxCount);
    }

    /** The expected count in words: `absent`, `at least 1 file`, `exactly 2 files`, `1 to 3 files`. */
    public function describeExpectedCount(): string
    {
        return match (true) {
            $this->maxCount === 0 => 'absent',
            $this->maxCount === null => 'at least ' . $this->minCount . ' file' . ($this->minCount === 1 ? '' : 's'),
            $this->minCount === $this->maxCount => 'exactly ' . $this->minCount . ' file' . ($this->minCount === 1 ? '' : 's'),
            default => $this->minCount . ' to ' . $this->maxCount . ' files',
        };
    }

    /** Duplicates are kept: the same pattern may be stated as present and absent (a contradiction the run reports). */
    public function uniqueKey(): string
    {
        return static::uniqueKeyStatic((string)spl_object_id($this));
    }
}
