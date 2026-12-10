<?php

declare(strict_types=1);

namespace DDD\Domain\AI\Entities\Connections\Adapters;

use DDD\Infrastructure\Base\DateTime\DateTime;
use DDD\Domain\Base\Entities\ValueObject;
use DDD\Infrastructure\Libs\Datafilter;

/**
 * One calendar event. Its title, description, location and attendee names are written by others: untrusted content.
 * As the payload of an outward step ({@see \DDD\Domain\AI\Entities\Connections\AgentConnectionStepArguments}) it is
 * the event to create, the event as it will be after a change (with the `etag` it was read at), or the event to cancel.
 */
class AgentConnectionCalendarEvent extends ValueObject
{
    /** @var string[] The fields a change may write ({@see \DDD\Domain\AI\Services\Connections\Adapters\CalendarAgentConnectionAdapter::updateCalendarEvent()}) */
    public const array CHANGEABLE_FIELDS = ['title', 'startsAt', 'endsAt', 'isAllDay', 'location', 'description', 'attendees'];

    public string $eventId = '';
    public string $calendarId = '';
    public string $title = '';
    /** @var DateTime|null The start; for an all-day event the day (its time is ignored) */
    public ?DateTime $startsAt = null;
    /** @var DateTime|null The end; for an all-day event the day after the last day (exclusive, as providers store it) */
    public ?DateTime $endsAt = null;
    public bool $isAllDay = false;
    public ?string $location = null;
    public ?string $description = null;
    /** @var string[] attendee addresses */
    public array $attendees = [];
    public ?string $organizer = null;
    /** @var string|null confirmed, tentative or cancelled */
    public ?string $status = null;

    /** @var string|null The provider's page of the event (to open it there); never loaded by a browser as content */
    public ?string $webLink = null;

    /** @var string|null The video call of the event (Meet, Zoom …), when it has one */
    public ?string $conferenceLink = null;

    /** @var string|null The version of the event as read: a change is refused when the event changed since */
    public ?string $etag = null;

    /** @var string|null The time zone the event is kept in (e.g. Europe/Berlin) */
    public ?string $timeZone = null;

    /** @var string|null The series this event is one occurrence of */
    public ?string $recurringEventId = null;

    /** @var bool The event repeats (a series or one of its occurrences) */
    public bool $isRecurring = false;

    /** @var AgentConnectionCalendarAttendees|null The attendees with name, answer and role, as the provider lists them */
    public ?AgentConnectionCalendarAttendees $attendeeDetails = null;

    /** @var bool A step on the event (create, change, cancel) tells its attendees (invitation, update, cancellation) */
    public bool $notifyAttendees = true;

    /**
     * The description as it goes to a provider that renders descriptions as HTML (Google Calendar: in its screens and
     * in the invitation mails to the attendees). The description is model text (a tool argument, never purified on the
     * way in), so markup in it is sanitised here, once, at output ({@see Datafilter::sanitizeHtml()}: no script, no
     * event handler, no foreign embed); a description without `<` carries no element and goes out unchanged, so plain
     * text keeps its `&` and quotes.
     */
    public function buildDescriptionForProvider(): ?string
    {
        if ($this->description === null || !str_contains($this->description, '<')) {
            return $this->description;
        }
        return Datafilter::sanitizeHtml($this->description);
    }

    /**
     * The addresses a step on this event reaches: none when it does not notify, else every attendee except the
     * connected account itself (lower case).
     *
     * @return string[]
     */
    public function getNotifiedAddresses(): array
    {
        if (!$this->notifyAttendees) {
            return [];
        }
        $notifiedAddresses = [];
        foreach ($this->attendees as $attendeeAddress) {
            $normalizedAddress = mb_strtolower(trim((string)$attendeeAddress));
            if ($normalizedAddress === '' || ($this->attendeeDetails?->findByAddress($normalizedAddress)?->isSelf ?? false)) {
                continue;
            }
            $notifiedAddresses[] = $normalizedAddress;
        }
        return array_values(array_unique($notifiedAddresses));
    }

    /** The connected account's own answer to the invitation (accepted, declined …), or null when it is no attendee */
    public function getSelfResponseStatus(): ?string
    {
        return $this->attendeeDetails?->findSelf()?->responseStatus;
    }

    public function describeForApproval(): string
    {
        $lines = ['Event: ' . $this->title, 'Calendar: ' . $this->calendarId, 'From: ' . $this->describeTime($this->startsAt), 'To: ' . $this->describeTime($this->endsAt)];
        if ($this->location !== null && $this->location !== '') {
            $lines[] = 'Location: ' . $this->location;
        }
        $notifiedAddresses = $this->getNotifiedAddresses();
        if ($notifiedAddresses !== []) {
            $lines[] = 'Attendees (are told): ' . implode(', ', $notifiedAddresses);
        } elseif ($this->attendees !== []) {
            $lines[] = 'Attendees (not told): ' . implode(', ', $this->attendees);
        }
        if ($this->description !== null && $this->description !== '') {
            $lines[] = '';
            $lines[] = $this->description;
        }
        return implode("\n", $lines);
    }

    /** A date for an all-day event, else the time with its offset */
    public function describeTime(?DateTime $time): string
    {
        if ($time === null) {
            return '';
        }
        return $this->isAllDay ? $time->format('Y-m-d') : $time->format(DATE_ATOM);
    }
}
