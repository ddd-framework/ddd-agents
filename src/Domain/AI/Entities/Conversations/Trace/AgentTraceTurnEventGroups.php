<?php

declare(strict_types=1);

namespace DDD\Domain\AI\Entities\Conversations\Trace;

use DDD\Domain\AI\Entities\Conversations\TurnEvents\AIConversationTurnEvent;
use DDD\Domain\AI\Entities\Conversations\TurnEvents\AIConversationTurnEvents;
use DDD\Domain\Base\Entities\ObjectSet;

/**
 * The turn events of a trace window by the position of their turn.
 *
 * @property AgentTraceTurnEventGroup[] $elements
 * @method AgentTraceTurnEventGroup[] getElements()
 * @method AgentTraceTurnEventGroup|null first()
 * @method AgentTraceTurnEventGroup|null getByUniqueKey(string $uniqueKey)
 */
class AgentTraceTurnEventGroups extends ObjectSet
{
    /**
     * Adds an event to the group of its turn, the group created on first use.
     *
     * @param int $turnPosition
     * @param AIConversationTurnEvent $turnEvent
     * @return void
     */
    public function addTurnEvent(int $turnPosition, AIConversationTurnEvent $turnEvent): void
    {
        $agentTraceTurnEventGroup = $this->getByUniqueKey(AgentTraceTurnEventGroup::buildUniqueKeyOfTurnPosition($turnPosition));
        if ($agentTraceTurnEventGroup === null) {
            $agentTraceTurnEventGroup = new AgentTraceTurnEventGroup();
            $agentTraceTurnEventGroup->turnPosition = $turnPosition;
            $this->add($agentTraceTurnEventGroup);
        }
        $agentTraceTurnEventGroup->turnEvents->add($turnEvent);
    }

    /**
     * @param int $turnPosition
     * @return AIConversationTurnEvents The events of the turn at a position; empty for a turn without events
     */
    public function getTurnEventsOfTurnPosition(int $turnPosition): AIConversationTurnEvents
    {
        return $this->getByUniqueKey(AgentTraceTurnEventGroup::buildUniqueKeyOfTurnPosition($turnPosition))?->turnEvents ?? AIConversationTurnEvents::newInstance();
    }
}
