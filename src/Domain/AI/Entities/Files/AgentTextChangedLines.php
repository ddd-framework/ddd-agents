<?php

declare(strict_types=1);

namespace DDD\Domain\AI\Entities\Files;

use DDD\Domain\Base\Entities\ValueObject;

/**
 * The lines the shortest edit removes from the old text and adds to the new one, by line index, and whether the
 * search finished within its limits (otherwise the whole middle part is marked as one block).
 *
 * @phpstan-consistent-constructor
 */
class AgentTextChangedLines extends ValueObject
{
    /** @var array<int, bool> The removed lines by index in the old text */
    public array $changedLinesBefore = [];

    /** @var array<int, bool> The added lines by index in the new text */
    public array $changedLinesAfter = [];

    /** False when the limits were hit and the middle parts were marked as one block. */
    public bool $isExact = true;
}
