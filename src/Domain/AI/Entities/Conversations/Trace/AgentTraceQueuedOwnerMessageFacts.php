<?php

declare(strict_types=1);

namespace DDD\Domain\AI\Entities\Conversations\Trace;

use DDD\Domain\Base\Entities\ObjectSet;

/**
 * The owner messages that arrived while a turn ran, by their position in the conversation.
 *
 * @property AgentTraceQueuedOwnerMessageFact[] $elements
 * @method AgentTraceQueuedOwnerMessageFact[] getElements()
 * @method AgentTraceQueuedOwnerMessageFact|null first()
 * @method AgentTraceQueuedOwnerMessageFact|null getByUniqueKey(string $uniqueKey)
 */
class AgentTraceQueuedOwnerMessageFacts extends ObjectSet
{
    /**
     * @param int $messageIndex
     * @return AgentTraceQueuedOwnerMessageFact|null The fact of the message at a position, or null
     */
    public function findOfMessageIndex(int $messageIndex): ?AgentTraceQueuedOwnerMessageFact
    {
        return $this->getByUniqueKey(AgentTraceQueuedOwnerMessageFact::buildUniqueKeyOfMessageIndex($messageIndex));
    }
}
