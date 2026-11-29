<?php

declare(strict_types=1);

namespace DDD\Domain\AI\Entities\Conversations\Trace;

use DDD\Domain\AI\Entities\Conversations\Messages\AIConversationMessages;
use DDD\Domain\Base\Entities\ObjectSet;

/**
 * The messages of a conversation cut into turns, oldest turn first: one set of rows per turn, in order. The position
 * of a turn in this set (from 0) is its position among all turns of the conversation.
 *
 * @property AIConversationMessages[] $elements
 * @method AIConversationMessages[] getElements()
 * @method AIConversationMessages|null first()
 * @method AIConversationMessages|null last()
 */
class AgentTraceTurnMessageGroups extends ObjectSet
{
    /**
     * @param int $turnPosition from 0
     * @return AIConversationMessages|null The rows of the turn at a position, or null
     */
    public function getTurnMessages(int $turnPosition): ?AIConversationMessages
    {
        return $this->elements[$turnPosition] ?? null;
    }
}
