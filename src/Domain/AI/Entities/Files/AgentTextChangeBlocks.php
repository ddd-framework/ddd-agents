<?php

declare(strict_types=1);

namespace DDD\Domain\AI\Entities\Files;

use DDD\Domain\Base\Entities\ObjectSet;

/**
 * The change blocks of a text diff ({@see AgentTextChangeBlock}), in text order.
 *
 * @property AgentTextChangeBlock[] $elements
 * @method AgentTextChangeBlock[] getElements()
 * @method AgentTextChangeBlock|null first()
 * @method AgentTextChangeBlock|null last()
 * @method AgentTextChangeBlock|null getByUniqueKey(string $uniqueKey)
 */
class AgentTextChangeBlocks extends ObjectSet
{
}
