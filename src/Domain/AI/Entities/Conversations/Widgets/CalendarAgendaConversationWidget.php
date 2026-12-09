<?php

declare(strict_types=1);

namespace DDD\Domain\AI\Entities\Conversations\Widgets;

use DDD\Domain\AI\Entities\Connections\Adapters\AgentConnectionCalendar;
use DDD\Domain\AI\Entities\Connections\Adapters\AgentConnectionCalendarEvent;
use DDD\Infrastructure\Base\DateTime\DateTime;

/**
 * The events of a time range across the calendars of one connection, as the agent read them (a snapshot with its "as
 * of" time): the web groups them by day, marks the calendar of each by its colour and links to the provider's page of
 * an event. Written by `listAgenda` and `listCalendarEvents` of `agent.connections.calendar` only, never by the model,
 * once per owner message and range, in an attended run.
 *
 * Times are ISO 8601 with offset; an all-day event carries dates (`Y-m-d`, the end exclusive as providers store it),
 * so its day never moves with a time zone. Event texts are written by others and shown as plain text.
 */
class CalendarAgendaConversationWidget extends ConnectionSnapshotConversationWidget
{
    public const string WIDGET_TYPE = 'CalendarAgenda';

    public const string SUMMARY = 'The events of a time range across the calendars of a connected account, grouped by day, as read.';

    public const string WHEN_TO_USE = 'Written by listAgenda and listCalendarEvents only, never by the model. The events are shown: write one short line about what stands out (a clash, a full day), do not list them again.';

    /** @var int The most events one widget carries */
    public const int MAX_EVENTS = 100;

    /** @var int The most calendars one widget names whatever the setting says (the ceiling of `calendarAgendaMaxCalendars`) */
    public const int MAX_CALENDARS = 50;

    /** @var int The calendars one agenda reads when `operationLimits.calendarAgendaMaxCalendars` is not set */
    public const int DEFAULT_MAX_AGENDA_CALENDARS = 20;

    /** @var int The longest title and location kept */
    public const int MAX_TEXT_CHARACTERS = 300;

    /** @var string A calendar of the connection that is not released for the conversation's space */
    public const string OMITTED_NOT_RELEASED = 'NOT_RELEASED';

    /** @var string A released calendar whose events cannot be listed (free/busy only) */
    public const string OMITTED_NO_EVENT_ACCESS = 'NO_EVENT_ACCESS';

    /** @var string|null The start of the range (ISO 8601 with offset) */
    public ?string $fromTime = null;

    /** @var string|null The end of the range (ISO 8601 with offset) */
    public ?string $toTime = null;

    /** @var string|null The time zone the range was asked in (e.g. Europe/Berlin) */
    public ?string $timeZone = null;

    /** @var array[] The calendars read, each `{calendarId, name, color?}`, at most {@see MAX_CALENDARS} */
    public array $calendars = [];

    /**
     * @var array[] The events, earliest first, each `{eventId, calendarId, title, startsAt, endsAt, isAllDay, location?,
     *     attendeeCount, selfResponseStatus?, conferenceLink?, webLink?, status?}`, at most {@see MAX_EVENTS}
     */
    public array $events = [];

    /** @var bool The range holds more events than the widget carries */
    public bool $hasMore = false;

    /**
     * @var array[] The calendars of the connection an agenda of every calendar left out, each `{name, reason}` with
     *     reason {@see OMITTED_NOT_RELEASED} or {@see OMITTED_NO_EVENT_ACCESS}, at most {@see MAX_CALENDARS}: the web
     *     says that they are missing ("partly released")
     */
    public array $omittedCalendars = [];

    /** An agenda of the range; calendars and events are added with {@see addCalendar()} and {@see addEvent()}. */
    public static function forRange(DateTime $fromTime, DateTime $toTime, ?string $timeZone): static
    {
        $calendarAgendaWidget = new static();
        $calendarAgendaWidget->fromTime = $fromTime->format(DateTime::ATOM);
        $calendarAgendaWidget->toTime = $toTime->format(DateTime::ATOM);
        $calendarAgendaWidget->timeZone = $timeZone;
        return $calendarAgendaWidget;
    }

    /** Names one calendar; a calendar already named or one past the cap is left out. */
    public function addCalendar(AgentConnectionCalendar $calendar): bool
    {
        if (count($this->calendars) >= self::MAX_CALENDARS || in_array($calendar->calendarId, array_column($this->calendars, 'calendarId'), true)) {
            return false;
        }
        $this->calendars[] = static::withoutNullWidgetFields([
            'calendarId' => $calendar->calendarId,
            'name' => mb_substr($calendar->name !== '' ? $calendar->name : $calendar->calendarId, 0, self::MAX_TEXT_CHARACTERS),
            'color' => $calendar->color,
        ]);
        return true;
    }

    /** Names a calendar the agenda leaves out and why (`OMITTED_*`); one already named or one past the cap is left out. */
    public function addOmittedCalendar(AgentConnectionCalendar $calendar, string $reason): bool
    {
        $name = mb_substr($calendar->name !== '' ? $calendar->name : $calendar->calendarId, 0, self::MAX_TEXT_CHARACTERS);
        if (count($this->omittedCalendars) >= self::MAX_CALENDARS || in_array($name, array_column($this->omittedCalendars, 'name'), true)) {
            return false;
        }
        $this->omittedCalendars[] = ['name' => $name, 'reason' => $reason];
        return true;
    }

    /** Adds one event; past the cap the widget only notes that there are more. */
    public function addEvent(AgentConnectionCalendarEvent $calendarEvent): bool
    {
        if (count($this->events) >= self::MAX_EVENTS) {
            $this->hasMore = true;
            return false;
        }
        $this->events[] = static::withoutNullWidgetFields([
            'eventId' => $calendarEvent->eventId,
            'calendarId' => $calendarEvent->calendarId,
            'title' => mb_substr($calendarEvent->title, 0, self::MAX_TEXT_CHARACTERS),
            'startsAt' => static::formatEventTime($calendarEvent, $calendarEvent->startsAt),
            'endsAt' => static::formatEventTime($calendarEvent, $calendarEvent->endsAt),
            'isAllDay' => $calendarEvent->isAllDay,
            'location' => $calendarEvent->location !== null && trim($calendarEvent->location) !== '' ? mb_substr(trim($calendarEvent->location), 0, self::MAX_TEXT_CHARACTERS) : null,
            'attendeeCount' => count($calendarEvent->attendees),
            'selfResponseStatus' => $calendarEvent->getSelfResponseStatus(),
            'conferenceLink' => $calendarEvent->conferenceLink,
            'webLink' => $calendarEvent->webLink,
            'status' => $calendarEvent->status,
        ]);
        return true;
    }

    /** An event time as the wire carries it: a date for an all-day event, else ISO 8601 with offset; null without one */
    public static function formatEventTime(AgentConnectionCalendarEvent $calendarEvent, ?DateTime $time): ?string
    {
        $formattedTime = $calendarEvent->describeTime($time);
        return $formattedTime !== '' ? $formattedTime : null;
    }

    protected function getSnapshotFields(): array
    {
        return [
            'fromTime' => $this->fromTime,
            'toTime' => $this->toTime,
            'timeZone' => $this->timeZone,
            'calendars' => array_values(array_slice($this->calendars, 0, self::MAX_CALENDARS)),
            'events' => array_values(array_slice($this->events, 0, self::MAX_EVENTS)),
            'hasMore' => $this->hasMore,
            'omittedCalendars' => $this->omittedCalendars !== [] ? array_values(array_slice($this->omittedCalendars, 0, self::MAX_CALENDARS)) : null,
        ];
    }
}
