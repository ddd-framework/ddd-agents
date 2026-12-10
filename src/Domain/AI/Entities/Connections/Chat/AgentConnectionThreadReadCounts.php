<?php

declare(strict_types=1);

namespace DDD\Domain\AI\Entities\Connections\Chat;

use DDD\Domain\Base\Entities\ObjectSet;

/**
 * The read counts of several chat conversations, one per conversation.
 *
 * @property AgentConnectionThreadReadCount[] $elements
 * @method AgentConnectionThreadReadCount[] getElements()
 * @method AgentConnectionThreadReadCount|null first()
 */
class AgentConnectionThreadReadCounts extends ObjectSet
{
    /** The counts of one chat conversation; a conversation without rounds and read-along messages has none (zero) */
    public function getOfThread(int $agentConnectionThreadId): ?AgentConnectionThreadReadCount
    {
        /** @var AgentConnectionThreadReadCount|null $agentConnectionThreadReadCount */
        $agentConnectionThreadReadCount = $this->getByUniqueKey(AgentConnectionThreadReadCount::uniqueKeyForThread($agentConnectionThreadId));
        return $agentConnectionThreadReadCount;
    }

    /** The counts of one chat conversation, added at zero when the set has none yet */
    public function getOrAddOfThread(int $agentConnectionThreadId): AgentConnectionThreadReadCount
    {
        $agentConnectionThreadReadCount = $this->getOfThread($agentConnectionThreadId);
        if ($agentConnectionThreadReadCount === null) {
            $agentConnectionThreadReadCount = AgentConnectionThreadReadCount::forThread($agentConnectionThreadId);
            $this->add($agentConnectionThreadReadCount);
        }
        return $agentConnectionThreadReadCount;
    }
}
