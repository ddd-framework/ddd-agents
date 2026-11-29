<?php

declare(strict_types=1);

namespace DDD\Domain\AI\Entities\Files;

use DDD\Domain\Base\Entities\ValueObject;

/**
 * The lines of one text as the text diff compares them ({@see \DDD\Domain\AI\Services\Files\AgentTextDiffService}):
 * without their line ends, and whether the last line had none.
 *
 * @phpstan-consistent-constructor
 */
class AgentTextLines extends ValueObject
{
    /** @var string[] The lines without their line ends; a text ending with a line end has no empty last line */
    public array $lines = [];

    /** True when the last line has no line end. */
    public bool $isLastLineUnterminated = false;

    /**
     * @param string[] $lines
     * @param bool $isLastLineUnterminated
     * @return static
     */
    public static function of(array $lines, bool $isLastLineUnterminated): static
    {
        $agentTextLines = new static();
        $agentTextLines->lines = $lines;
        $agentTextLines->isLastLineUnterminated = $isLastLineUnterminated;
        return $agentTextLines;
    }

    /** The number of lines. */
    public function countLines(): int
    {
        return count($this->lines);
    }
}
