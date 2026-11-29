<?php

declare(strict_types=1);

namespace DDD\Domain\AI\Entities\Files;

use DDD\Domain\Base\Entities\ValueObject;

/**
 * The number of every line of the old and the new text, so the text diff compares integers: equal lines get the same
 * number across both texts, an unterminated last line one of its own.
 *
 * @phpstan-consistent-constructor
 */
class AgentTextLineIds extends ValueObject
{
    /** @var int[] The line numbers of the old text */
    public array $lineIdsBefore = [];

    /** @var int[] The line numbers of the new text */
    public array $lineIdsAfter = [];
}
