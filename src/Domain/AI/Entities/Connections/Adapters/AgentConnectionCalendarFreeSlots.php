<?php

declare(strict_types=1);

namespace DDD\Domain\AI\Entities\Connections\Adapters;

use DDD\Domain\Base\Entities\ObjectSet;

/**
 * Free slots, one per start time ({@see AgentConnectionCalendarFreeSlot::uniqueKey()}), earliest first.
 *
 * @property AgentConnectionCalendarFreeSlot[] $elements
 * @method AgentConnectionCalendarFreeSlot[] getElements()
 * @method AgentConnectionCalendarFreeSlot|null first()
 */
class AgentConnectionCalendarFreeSlots extends ObjectSet
{
}
