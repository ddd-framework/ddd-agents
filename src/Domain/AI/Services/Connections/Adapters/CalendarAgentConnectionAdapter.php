<?php

declare(strict_types=1);

namespace DDD\Domain\AI\Services\Connections\Adapters;

use DDD\Infrastructure\Base\DateTime\DateTime;
use DDD\Domain\AI\Entities\Connections\Adapters\AgentConnectionBusyPeriods;
use DDD\Domain\AI\Entities\Connections\Adapters\AgentConnectionCalendarEvent;
use DDD\Domain\AI\Entities\Connections\Adapters\AgentConnectionCalendarEvents;
use DDD\Domain\AI\Entities\Connections\Adapters\AgentConnectionCalendars;
use DDD\Domain\AI\Entities\Connections\Adapters\AgentConnectionSendResult;
use DDD\Domain\AI\Exceptions\Connections\AgentConnectionRefusedException;

/** Capability CALENDAR. Times are ISO 8601 with offset. */
interface CalendarAgentConnectionAdapter
{
    /**
     * @var string The refusal of a change or a cancel whose event changed since the approved read: the event's id and
     *             the step (`change`, `cancel`). It names the event by id, never by its title (written by others).
     */
    public const string EVENT_CHANGED_SINCE_READ = 'The event %s changed in the calendar since it was read: read it again and propose the %s anew.';

    public function listCalendars(): AgentConnectionCalendars;

    /** @param string[] $calendarIds */
    public function getFreeBusy(array $calendarIds, DateTime $fromTime, DateTime $toTime): AgentConnectionBusyPeriods;

    public function listCalendarEvents(string $calendarId, DateTime $fromTime, DateTime $toTime, ?string $query, int $maximumResults): AgentConnectionCalendarEvents;

    /** One event as it is now (with its `etag`); null when the calendar has no such event */
    public function getCalendarEvent(string $calendarId, string $eventId): ?AgentConnectionCalendarEvent;

    /** An event with attendees sends invitations: an outward step */
    public function createCalendarEvent(AgentConnectionCalendarEvent $calendarEvent): AgentConnectionSendResult;

    /**
     * Writes the named fields ({@see AgentConnectionCalendarEvent::CHANGEABLE_FIELDS}) of `$calendarEvent` to the event
     * it names; its attendees are told when `notifyAttendees` is set. Refused when the event changed since it was read
     * (its `etag` differs) or is gone.
     *
     * @param string[] $fieldNames
     * @throws AgentConnectionRefusedException
     */
    public function updateCalendarEvent(AgentConnectionCalendarEvent $calendarEvent, array $fieldNames): AgentConnectionSendResult;

    /**
     * Cancels (deletes) the event `$calendarEvent` names (`calendarId`, `eventId`); its attendees get the cancellation
     * when `notifyAttendees` is set. Refused when the event changed since it was read (its `etag` differs: the delete
     * carries the provider's precondition on it, e.g. `If-Match`). An event already gone counts as cancelled.
     *
     * @throws AgentConnectionRefusedException
     */
    public function cancelCalendarEvent(AgentConnectionCalendarEvent $calendarEvent): AgentConnectionSendResult;
}
