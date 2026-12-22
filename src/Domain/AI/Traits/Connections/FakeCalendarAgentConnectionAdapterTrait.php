<?php

declare(strict_types=1);

namespace DDD\Domain\AI\Traits\Connections;

use DDD\Domain\AI\Entities\Connections\Adapters\AgentConnectionBusyPeriod;
use DDD\Domain\AI\Entities\Connections\Adapters\AgentConnectionBusyPeriods;
use DDD\Domain\AI\Entities\Connections\Adapters\AgentConnectionCalendar;
use DDD\Domain\AI\Entities\Connections\Adapters\AgentConnectionCalendarAttendee;
use DDD\Domain\AI\Entities\Connections\Adapters\AgentConnectionCalendarAttendees;
use DDD\Domain\AI\Entities\Connections\Adapters\AgentConnectionCalendarEvent;
use DDD\Domain\AI\Entities\Connections\Adapters\AgentConnectionCalendarEvents;
use DDD\Domain\AI\Entities\Connections\Adapters\AgentConnectionCalendarInvitationAnswer;
use DDD\Domain\AI\Entities\Connections\Adapters\AgentConnectionCalendars;
use DDD\Domain\AI\Entities\Connections\Adapters\AgentConnectionSendResult;
use DDD\Domain\AI\Exceptions\Connections\AgentConnectionRefusedException;
use DDD\Domain\AI\Services\Connections\Adapters\CalendarAgentConnectionAdapter;
use DDD\Infrastructure\Base\DateTime\DateTime;

/**
 * The calendar side of the fake adapter: the fixture's calendars and events, recorded writes. An event of the fixture
 * may carry `attendeeDetails` (a list of {@see AgentConnectionCalendarAttendee} fields) and an `etag`; a change of an
 * event whose `etag` differs from the one it was read at is refused, a change or cancel updates the world (a new etag,
 * a cancelled event is gone). A calendar listed in the world's `unreadableCalendarIds` answers free/busy as unreadable.
 * The answer to an invitation changes the `responseStatus` (and `comment`) of the account's own entry (`isSelf`) only:
 * of the one event, or, for the whole series, of the series' event and every occurrence of it in the world (an event
 * whose `recurringEventId` names it); each answered event gets a new etag.
 * The using class provides `world()`, `recordStep()`, `fill()`, `toTimestamp()` and
 * `parseTime()`.
 */
trait FakeCalendarAgentConnectionAdapterTrait
{
    public function listCalendars(): AgentConnectionCalendars
    {
        $calendars = new AgentConnectionCalendars();
        foreach (static::world()['calendars'] ?? [['calendarId' => 'primary', 'name' => 'Primary', 'isPrimary' => true]] as $calendar) {
            $addedElement = static::fill(new AgentConnectionCalendar(), $calendar);
            $calendars->add($addedElement);
        }
        return $calendars;
    }

    public function getFreeBusy(array $calendarIds, DateTime $fromTime, DateTime $toTime): AgentConnectionBusyPeriods
    {
        $busyPeriods = new AgentConnectionBusyPeriods();
        $unreadableCalendarIds = static::world()['unreadableCalendarIds'] ?? [];
        foreach ($calendarIds as $calendarId) {
            if (in_array($calendarId, $unreadableCalendarIds, true)) {
                $busyPeriods->addUnreadableCalendar($calendarId);
            }
        }
        foreach ($this->eventsBetween($fromTime, $toTime) as $event) {
            if (!$busyPeriods->isCalendarReadable((string)($event['calendarId'] ?? 'primary'))) {
                continue;
            }
            if ($calendarIds === [] || in_array($event['calendarId'] ?? 'primary', $calendarIds, true)) {
                $addedElement = static::fill(new AgentConnectionBusyPeriod(), ['calendarId' => $event['calendarId'] ?? 'primary', 'startsAt' => $event['startsAt'], 'endsAt' => $event['endsAt']]);
                $busyPeriods->add($addedElement);
            }
        }
        return $busyPeriods;
    }

    public function listCalendarEvents(string $calendarId, DateTime $fromTime, DateTime $toTime, ?string $query, int $maximumResults): AgentConnectionCalendarEvents
    {
        $calendarEvents = new AgentConnectionCalendarEvents();
        foreach ($this->eventsBetween($fromTime, $toTime) as $event) {
            if (($event['calendarId'] ?? 'primary') !== $calendarId) {
                continue;
            }
            if ($query !== null && $query !== '' && !str_contains(mb_strtolower((string)($event['title'] ?? '')), mb_strtolower($query))) {
                continue;
            }
            $addedElement = $this->toFakeCalendarEvent($event);
            $calendarEvents->add($addedElement);
            if ($calendarEvents->count() >= $maximumResults) {
                break;
            }
        }
        return $calendarEvents;
    }

    public function getCalendarEvent(string $calendarId, string $eventId): ?AgentConnectionCalendarEvent
    {
        $eventIndex = $this->findFakeEventIndex($calendarId, $eventId);
        return $eventIndex !== null ? $this->toFakeCalendarEvent(static::world()['events'][$eventIndex]) : null;
    }

    public function createCalendarEvent(AgentConnectionCalendarEvent $calendarEvent): AgentConnectionSendResult
    {
        $sendResult = $this->recordStep('CALENDAR:CREATE', $calendarEvent->toObject(false), 'event-');
        $storedEvent = $this->toFakeWorldEvent($calendarEvent);
        $storedEvent['eventId'] = $sendResult->externalId;
        $storedEvent['etag'] = 'etag-' . $sendResult->externalId;
        static::$world['events'][] = $storedEvent;
        return $sendResult;
    }

    public function updateCalendarEvent(AgentConnectionCalendarEvent $calendarEvent, array $fieldNames): AgentConnectionSendResult
    {
        $calendarId = $calendarEvent->calendarId !== '' ? $calendarEvent->calendarId : 'primary';
        $eventIndex = $this->findFakeEventIndex($calendarId, $calendarEvent->eventId);
        if ($eventIndex === null) {
            throw new AgentConnectionRefusedException("The event {$calendarEvent->eventId} is no longer in the calendar $calendarId.");
        }
        $storedEvent = static::world()['events'][$eventIndex];
        if ($calendarEvent->etag !== null && $calendarEvent->etag !== '' && ($storedEvent['etag'] ?? null) !== $calendarEvent->etag) {
            throw new AgentConnectionRefusedException(sprintf(CalendarAgentConnectionAdapter::EVENT_CHANGED_SINCE_READ, $calendarEvent->eventId, 'change'));
        }
        $sendResult = $this->recordStep('CALENDAR:UPDATE', ['event' => $calendarEvent->toObject(false), 'fieldNames' => $fieldNames], 'event-change-');
        $changedValues = $this->toFakeWorldEvent($calendarEvent);
        foreach ($fieldNames as $fieldName) {
            if (in_array($fieldName, AgentConnectionCalendarEvent::CHANGEABLE_FIELDS, true) && array_key_exists($fieldName, $changedValues)) {
                $storedEvent[$fieldName] = $changedValues[$fieldName];
            }
        }
        $storedEvent['etag'] = 'etag-' . $sendResult->externalId;
        static::$world['events'][$eventIndex] = $storedEvent;
        $sendResult->externalId = $calendarEvent->eventId;
        return $sendResult;
    }

    public function cancelCalendarEvent(AgentConnectionCalendarEvent $calendarEvent): AgentConnectionSendResult
    {
        $calendarId = $calendarEvent->calendarId !== '' ? $calendarEvent->calendarId : 'primary';
        $eventIndex = $this->findFakeEventIndex($calendarId, $calendarEvent->eventId);
        // as the provider's `If-Match`: an event changed since the approved read is refused, never cancelled as it is now
        if ($eventIndex !== null && $calendarEvent->etag !== null && $calendarEvent->etag !== ''
            && (static::world()['events'][$eventIndex]['etag'] ?? null) !== $calendarEvent->etag
        ) {
            throw new AgentConnectionRefusedException(sprintf(CalendarAgentConnectionAdapter::EVENT_CHANGED_SINCE_READ, $calendarEvent->eventId, 'cancel'));
        }
        $sendResult = $this->recordStep('CALENDAR:DELETE', ['calendarId' => $calendarId, 'eventId' => $calendarEvent->eventId, 'notifyAttendees' => $calendarEvent->notifyAttendees, 'etag' => $calendarEvent->etag], 'event-cancel-');
        if ($eventIndex !== null) {
            unset(static::$world['events'][$eventIndex]);
            static::$world['events'] = array_values(static::$world['events']);
        }
        $sendResult->externalId = $calendarEvent->eventId;
        return $sendResult;
    }

    public function answerCalendarInvitation(AgentConnectionCalendarInvitationAnswer $invitationAnswer): AgentConnectionSendResult
    {
        $calendarId = $invitationAnswer->calendarId !== '' ? $invitationAnswer->calendarId : 'primary';
        $eventIndex = $this->findFakeEventIndex($calendarId, $invitationAnswer->eventId);
        $answeredEventIndexes = $invitationAnswer->isForSeries() ? $this->findFakeSeriesEventIndexes($calendarId, $invitationAnswer->eventId) : ($eventIndex !== null ? [$eventIndex] : []);
        if ($answeredEventIndexes === []) {
            throw new AgentConnectionRefusedException("The event {$invitationAnswer->eventId} is no longer in the calendar $calendarId.");
        }
        // as the provider's `If-Match`: the event the step was approved on, unchanged (the series' event, else the first occurrence)
        $checkedEvent = static::world()['events'][$eventIndex ?? $answeredEventIndexes[0]];
        if ($invitationAnswer->etag !== null && $invitationAnswer->etag !== '' && ($checkedEvent['etag'] ?? null) !== $invitationAnswer->etag) {
            throw new AgentConnectionRefusedException(sprintf(CalendarAgentConnectionAdapter::EVENT_CHANGED_SINCE_READ, $invitationAnswer->eventId, 'answer'));
        }
        AgentConnectionCalendarInvitationAnswer::requireAnswerableSelfAttendee($this->toFakeCalendarEvent($checkedEvent));
        $sendResult = $this->recordStep('CALENDAR:ANSWER', $invitationAnswer->toObject(false), 'event-answer-');
        foreach ($answeredEventIndexes as $answeredEventIndex) {
            $storedEvent = static::world()['events'][$answeredEventIndex];
            foreach ((array)($storedEvent['attendeeDetails'] ?? []) as $attendeeIndex => $attendeeFields) {
                if (!(bool)(((array)$attendeeFields)['isSelf'] ?? false)) {
                    continue;
                }
                $attendeeFields = (array)$attendeeFields;
                $attendeeFields['responseStatus'] = $invitationAnswer->responseStatus;
                if ($invitationAnswer->comment !== null) {
                    $attendeeFields['comment'] = $invitationAnswer->comment;
                }
                $storedEvent['attendeeDetails'][$attendeeIndex] = $attendeeFields;
            }
            $storedEvent['etag'] = 'etag-' . $sendResult->externalId . '-' . $answeredEventIndex;
            static::$world['events'][$answeredEventIndex] = $storedEvent;
        }
        $sendResult->externalId = $invitationAnswer->eventId;
        return $sendResult;
    }

    /**
     * The positions of a series in the world: the series' event itself and every occurrence naming it.
     *
     * @return int[]
     */
    protected function findFakeSeriesEventIndexes(string $calendarId, string $seriesEventId): array
    {
        $seriesEventIndexes = [];
        foreach (static::world()['events'] ?? [] as $eventIndex => $event) {
            if (($event['calendarId'] ?? 'primary') === $calendarId
                && ((string)($event['eventId'] ?? '') === $seriesEventId || (string)($event['recurringEventId'] ?? '') === $seriesEventId)) {
                $seriesEventIndexes[] = (int)$eventIndex;
            }
        }
        return $seriesEventIndexes;
    }

    /** @return array<int, array<string, mixed>> */
    protected function eventsBetween(DateTime $fromTime, DateTime $toTime): array
    {
        $fromUnixTime = $fromTime->getTimestamp();
        $toUnixTime = $toTime->getTimestamp();
        $events = [];
        foreach (static::world()['events'] ?? [] as $event) {
            if ((static::toTimestamp((string)($event['endsAt'] ?? '')) ?? 0) > $fromUnixTime && (static::toTimestamp((string)($event['startsAt'] ?? '')) ?? 0) < $toUnixTime) {
                $events[] = $event;
            }
        }
        return $events;
    }

    /** The position of an event of the world, or null */
    protected function findFakeEventIndex(string $calendarId, string $eventId): ?int
    {
        foreach (static::world()['events'] ?? [] as $eventIndex => $event) {
            if (($event['calendarId'] ?? 'primary') === $calendarId && (string)($event['eventId'] ?? '') === $eventId) {
                return (int)$eventIndex;
            }
        }
        return null;
    }

    /**
     * An event as the world stores it: its fields, the times as ISO 8601 with offset (a date for an all-day event).
     *
     * @return array<string, mixed>
     */
    protected function toFakeWorldEvent(AgentConnectionCalendarEvent $calendarEvent): array
    {
        $worldEvent = (array)json_decode((string)json_encode($calendarEvent->toObject(false)), true);
        $worldEvent['startsAt'] = $calendarEvent->describeTime($calendarEvent->startsAt);
        $worldEvent['endsAt'] = $calendarEvent->describeTime($calendarEvent->endsAt);
        return $worldEvent;
    }

    /** @param array<string, mixed> $event an event of the world (`attendeeDetails` as a list of attendee fields) */
    protected function toFakeCalendarEvent(array $event): AgentConnectionCalendarEvent
    {
        $attendeeDetailsFields = is_array($event['attendeeDetails'] ?? null) ? $event['attendeeDetails'] : null;
        unset($event['attendeeDetails']);
        $calendarEvent = static::fill(new AgentConnectionCalendarEvent(), $event);
        if ($attendeeDetailsFields !== null) {
            $attendeeDetails = new AgentConnectionCalendarAttendees();
            foreach ($attendeeDetailsFields as $attendeeFields) {
                $calendarAttendee = static::fill(new AgentConnectionCalendarAttendee(), (array)$attendeeFields);
                $calendarAttendee->address = mb_strtolower(trim($calendarAttendee->address));
                $attendeeDetails->add($calendarAttendee);
            }
            $calendarEvent->attendeeDetails = $attendeeDetails;
        }
        return $calendarEvent;
    }
}
