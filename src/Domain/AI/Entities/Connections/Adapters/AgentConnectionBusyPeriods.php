<?php

declare(strict_types=1);

namespace DDD\Domain\AI\Entities\Connections\Adapters;

use DDD\Domain\Base\Entities\ObjectSet;

/**
 * A list of {@see AgentConnectionBusyPeriod}, with the calendars of the request whose free/busy the provider did not
 * answer (not shared with the account, unknown, a provider error): their busy times are missing, never "free".
 *
 * @property AgentConnectionBusyPeriod[] $elements
 * @method AgentConnectionBusyPeriod[] getElements()
 * @method AgentConnectionBusyPeriod|null first()
 */
class AgentConnectionBusyPeriods extends ObjectSet
{
    /** @var string[] The calendars asked for whose free/busy could not be read */
    public array $unreadableCalendarIds = [];

    /** Records a calendar whose free/busy could not be read (once). */
    public function addUnreadableCalendar(string $calendarId): void
    {
        if ($calendarId !== '' && !in_array($calendarId, $this->unreadableCalendarIds, true)) {
            $this->unreadableCalendarIds[] = $calendarId;
        }
    }

    /** Whether the free/busy of the calendar was read */
    public function isCalendarReadable(string $calendarId): bool
    {
        return !in_array($calendarId, $this->unreadableCalendarIds, true);
    }
}
