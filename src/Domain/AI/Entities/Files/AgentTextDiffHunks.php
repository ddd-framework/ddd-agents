<?php

declare(strict_types=1);

namespace DDD\Domain\AI\Entities\Files;

use DDD\Domain\Base\Entities\ObjectSet;

/**
 * The hunks of a unified text diff ({@see AgentTextDiffHunk}), in text order.
 *
 * @property AgentTextDiffHunk[] $elements
 * @method AgentTextDiffHunk[] getElements()
 * @method AgentTextDiffHunk|null first()
 * @method AgentTextDiffHunk|null getByUniqueKey(string $uniqueKey)
 */
class AgentTextDiffHunks extends ObjectSet
{
}
