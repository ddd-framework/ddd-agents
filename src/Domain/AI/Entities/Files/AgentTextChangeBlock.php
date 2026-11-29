<?php

declare(strict_types=1);

namespace DDD\Domain\AI\Entities\Files;

use DDD\Domain\Base\Entities\ValueObject;

/**
 * One run of removed and added lines of a text diff: where it starts in the old and the new text and how many lines
 * it covers on each side.
 *
 * @phpstan-consistent-constructor
 */
class AgentTextChangeBlock extends ValueObject
{
    /** The index of the first line of the block in the old text. */
    public int $startBefore = 0;

    /** The removed lines. */
    public int $lengthBefore = 0;

    /** The index of the first line of the block in the new text. */
    public int $startAfter = 0;

    /** The added lines. */
    public int $lengthAfter = 0;

    /**
     * @param int $startBefore
     * @param int $lengthBefore
     * @param int $startAfter
     * @param int $lengthAfter
     * @return static
     */
    public static function of(int $startBefore, int $lengthBefore, int $startAfter, int $lengthAfter): static
    {
        $agentTextChangeBlock = new static();
        $agentTextChangeBlock->startBefore = $startBefore;
        $agentTextChangeBlock->lengthBefore = $lengthBefore;
        $agentTextChangeBlock->startAfter = $startAfter;
        $agentTextChangeBlock->lengthAfter = $lengthAfter;
        return $agentTextChangeBlock;
    }

    /** The index after the last line of the block in the old text. */
    public function getEndBefore(): int
    {
        return $this->startBefore + $this->lengthBefore;
    }

    /** The index after the last line of the block in the new text. */
    public function getEndAfter(): int
    {
        return $this->startAfter + $this->lengthAfter;
    }
}
