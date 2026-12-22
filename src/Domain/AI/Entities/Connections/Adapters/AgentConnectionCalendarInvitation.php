<?php

declare(strict_types=1);

namespace DDD\Domain\AI\Entities\Connections\Adapters;

use DDD\Domain\Base\Entities\ValueObject;
use DDD\Infrastructure\Base\DateTime\DateTime;

/**
 * One open invitation of the connected account: an event (or a series) whose own attendee entry still answers
 * `needsAction`, as `listCalendarInvitations` reads it. Title, organizer name and location are written by others:
 * untrusted content. A series shows once, by its earliest occurrence in the range read ({@see $occurrenceCount}).
 */
class AgentConnectionCalendarInvitation extends ValueObject
{
    /** @var string The event to answer: the occurrence (answer it with scope THIS_EVENT, or the whole series with SERIES) */
    public string $eventId = '';

    public string $calendarId = 'primary';

    /** @var string The event's title (written by others) */
    public string $title = '';

    public ?DateTime $startsAt = null;

    public ?DateTime $endsAt = null;

    public bool $isAllDay = false;

    public ?string $location = null;

    /** @var string|null The organizer's address, lower case */
    public ?string $organizer = null;

    /** @var string|null The organizer's name as the provider lists it (written by others) */
    public ?string $organizerName = null;

    /** @var bool The event is one occurrence of a series: the answer may cover this event or the whole series */
    public bool $isRecurring = false;

    /** @var string|null The series the event belongs to */
    public ?string $recurringEventId = null;

    /** @var int How many open occurrences of the series the range holds (1 for a single event) */
    public int $occurrenceCount = 1;

    /** @var int How many people are invited (the account included) */
    public int $attendeeCount = 0;

    /** @var string|null The provider's page of the event */
    public ?string $webLink = null;

    /** The open invitation an event is; null when the event is none (no own entry, answered, organized by the account, cancelled) */
    public static function fromCalendarEvent(AgentConnectionCalendarEvent $calendarEvent, ?string $connectionAddress = null): ?static
    {
        $selfAttendee = $calendarEvent->attendeeDetails?->findSelf();
        if ($selfAttendee === null || $selfAttendee->isOrganizer || $calendarEvent->status === 'cancelled'
            || $selfAttendee->responseStatus !== AgentConnectionCalendarAttendee::RESPONSE_NEEDS_ACTION) {
            return null;
        }
        $normalizedConnectionAddress = mb_strtolower(trim((string)$connectionAddress));
        $organizerAddress = $calendarEvent->organizer !== null && trim($calendarEvent->organizer) !== '' ? mb_strtolower(trim($calendarEvent->organizer)) : null;
        if ($organizerAddress !== null && $organizerAddress === $normalizedConnectionAddress) {
            return null;
        }
        $calendarInvitation = new static();
        $calendarInvitation->eventId = $calendarEvent->eventId;
        $calendarInvitation->calendarId = $calendarEvent->calendarId !== '' ? $calendarEvent->calendarId : 'primary';
        $calendarInvitation->title = $calendarEvent->title;
        $calendarInvitation->startsAt = $calendarEvent->startsAt;
        $calendarInvitation->endsAt = $calendarEvent->endsAt;
        $calendarInvitation->isAllDay = $calendarEvent->isAllDay;
        $calendarInvitation->location = $calendarEvent->location;
        $calendarInvitation->organizer = $organizerAddress;
        $calendarInvitation->organizerName = $organizerAddress !== null ? $calendarEvent->attendeeDetails?->findByAddress($organizerAddress)?->name : null;
        $calendarInvitation->isRecurring = $calendarEvent->isRecurring;
        $calendarInvitation->recurringEventId = $calendarEvent->recurringEventId;
        $calendarInvitation->attendeeCount = $calendarEvent->attendeeDetails?->count() ?? count($calendarEvent->attendees);
        $calendarInvitation->webLink = $calendarEvent->webLink;
        return $calendarInvitation;
    }

    /** The key one invitation is listed under: the series for an occurrence, else the event */
    public function getInvitationKey(): string
    {
        return $this->recurringEventId !== null && $this->recurringEventId !== '' ? 'series:' . $this->recurringEventId : 'event:' . $this->eventId;
    }

    public function uniqueKey(): string
    {
        return static::uniqueKeyStatic($this->calendarId . '|' . $this->getInvitationKey());
    }
}
