<?php

declare(strict_types=1);

namespace DDD\Domain\AI\Entities\Files;

use DDD\Domain\Base\Entities\ValueObject;

/**
 * The line diff of two texts ({@see \DDD\Domain\AI\Services\Files\AgentTextDiffService::buildDiff()}): the unified
 * diff with its counts, or the reason there is none (one side is no text, one side is above the limits).
 */
class AgentTextDiff extends ValueObject
{
    /** @var string The unified diff (`---` / `+++` header, `@@ -a,b +c,d @@` hunks); '' when the texts are equal or not compared. */
    public string $unifiedDiff = '';

    /** @var int The lines only the new text has. */
    public int $linesAdded = 0;

    /** @var int The lines only the old text has. */
    public int $linesRemoved = 0;

    /** @var int The hunks of {@see $unifiedDiff}. */
    public int $hunkCount = 0;

    /** @var bool True when one side holds a NUL byte or is no valid UTF-8: not compared. */
    public bool $isBinary = false;

    /** @var bool True when one side is above the byte or line limit: not compared. */
    public bool $isTooLarge = false;

    /**
     * @var bool True when the two texts were too different to align within the work limit: the changed part is
     * written as one block (every old line removed, every new line added) instead of the shortest edit.
     */
    public bool $isCoarse = false;

    /** Whether the texts were compared and differ. */
    public function hasChanges(): bool
    {
        return $this->unifiedDiff !== '';
    }

    /** Whether the texts were compared (they are text and within the limits). */
    public function wasCompared(): bool
    {
        return !$this->isBinary && !$this->isTooLarge;
    }
}
