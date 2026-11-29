<?php

declare(strict_types=1);

namespace DDD\Domain\AI\Entities\Files;

use DDD\Domain\Base\Entities\ValueObject;

/**
 * One hunk of a unified text diff: the change blocks close enough to share their context lines.
 *
 * @phpstan-consistent-constructor
 */
class AgentTextDiffHunk extends ValueObject
{
    /** The change blocks of the hunk, in text order. */
    public AgentTextChangeBlocks $changeBlocks;

    /** @return static a hunk without change blocks */
    public static function create(): static
    {
        $agentTextDiffHunk = new static();
        $agentTextDiffHunk->changeBlocks = new AgentTextChangeBlocks();
        return $agentTextDiffHunk;
    }
}
