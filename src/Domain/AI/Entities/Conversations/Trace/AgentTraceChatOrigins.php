<?php

declare(strict_types=1);

namespace DDD\Domain\AI\Entities\Conversations\Trace;

use DDD\Domain\Base\Entities\ObjectSet;

/**
 * The origins of the rounds of a conversation in a chat channel, one per round, keyed by turn number
 * ({@see findOfTurnNumber()}).
 *
 * @property AgentTraceChatOrigin[] $elements
 * @method AgentTraceChatOrigin[] getElements()
 * @method AgentTraceChatOrigin|null first()
 * @method AgentTraceChatOrigin|null getByUniqueKey(string $uniqueKey)
 */
class AgentTraceChatOrigins extends ObjectSet
{
    /** The origin of the round `$turnNumber`; null when the round has none */
    public function findOfTurnNumber(int $turnNumber): ?AgentTraceChatOrigin
    {
        return $this->getByUniqueKey(AgentTraceChatOrigin::uniqueKeyStatic((string)$turnNumber));
    }
}
