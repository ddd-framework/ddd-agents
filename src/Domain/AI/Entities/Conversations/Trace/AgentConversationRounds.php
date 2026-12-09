<?php

declare(strict_types=1);

namespace DDD\Domain\AI\Entities\Conversations\Trace;

use DDD\Domain\Base\Entities\ObjectSet;

/**
 * The rounds of a conversation, oldest first, with the lookup of a tool-call row's round.
 *
 * @property AgentConversationRound[] $elements
 * @method AgentConversationRound[] getElements()
 * @method AgentConversationRound|null first()
 * @method AgentConversationRound|null last()
 * @method AgentConversationRound|null getByUniqueKey(string $uniqueKey)
 */
class AgentConversationRounds extends ObjectSet
{
    /** @var array<int, int>|null The round of each tool-call row, built on first use */
    protected ?array $turnNumberByToolCallMessageId = null;

    public function findTurnNumberOfToolCallMessageId(?int $toolCallMessageId): ?int
    {
        if ($toolCallMessageId === null) {
            return null;
        }
        if ($this->turnNumberByToolCallMessageId === null) {
            $this->turnNumberByToolCallMessageId = [];
            foreach ($this->getElements() as $agentConversationRound) {
                foreach ($agentConversationRound->toolCallMessageIds as $roundToolCallMessageId) {
                    $this->turnNumberByToolCallMessageId[$roundToolCallMessageId] = $agentConversationRound->turnNumber;
                }
            }
        }
        return $this->turnNumberByToolCallMessageId[$toolCallMessageId] ?? null;
    }

    public function findByTurnNumber(int $turnNumber): ?AgentConversationRound
    {
        foreach ($this->getElements() as $agentConversationRound) {
            if ($agentConversationRound->turnNumber === $turnNumber) {
                return $agentConversationRound;
            }
        }
        return null;
    }
}
