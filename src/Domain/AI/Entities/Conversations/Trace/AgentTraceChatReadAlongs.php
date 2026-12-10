<?php

declare(strict_types=1);

namespace DDD\Domain\AI\Entities\Conversations\Trace;

use DDD\Domain\Base\Entities\ObjectSet;

/**
 * The messages read along after each request of a chat conversation, one entry per request row.
 *
 * @property AgentTraceChatReadAlong[] $elements
 * @method AgentTraceChatReadAlong[] getElements()
 * @method AgentTraceChatReadAlong|null first()
 */
class AgentTraceChatReadAlongs extends ObjectSet
{
    /** The messages read along after the request row of this index; null = none */
    public function getAfterRequestIndex(int $requestMessageIndex): ?AgentTraceChatReadAlong
    {
        /** @var AgentTraceChatReadAlong|null $agentTraceChatReadAlong */
        $agentTraceChatReadAlong = $this->getByUniqueKey(AgentTraceChatReadAlong::uniqueKeyForRequestIndex($requestMessageIndex));
        return $agentTraceChatReadAlong;
    }
}
