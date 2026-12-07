<?php

declare(strict_types=1);

namespace DDD\Domain\AI\Entities\Conversations\Widgets;

/**
 * What the owner picked on a {@see CalendarFreeSlotsConversationWidget}: one of its slots. Read by the widget's own
 * reader; reads nothing. The pick is no approval of an event: the agent proposes the event for that slot next.
 */
class CalendarSlotPick extends ConversationWidgetAnswer
{
    /** @var string The picked slot's start, exactly as the widget carries it (ISO 8601 with offset) */
    public string $startsAt = '';

    /** @var string|null The picked slot's end (ISO 8601 with offset) */
    public ?string $endsAt = null;
}
