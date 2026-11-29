<?php

declare(strict_types=1);

namespace DDD\Domain\AI\Entities\Conversations\Trace;

use DDD\Domain\Base\Entities\ObjectSet;

/**
 * The windows in which a conversation waited for sub-agents, oldest first.
 *
 * @property AgentInspectWaitingWindow[] $elements
 * @method AgentInspectWaitingWindow[] getElements()
 * @method AgentInspectWaitingWindow|null first()
 * @method AgentInspectWaitingWindow|null getByUniqueKey(string $uniqueKey)
 */
class AgentInspectWaitingWindows extends ObjectSet
{
}
