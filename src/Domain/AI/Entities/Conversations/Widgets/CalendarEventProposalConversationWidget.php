<?php

declare(strict_types=1);

namespace DDD\Domain\AI\Entities\Conversations\Widgets;

use DDD\Domain\AI\Entities\Connections\Adapters\AgentConnectionCalendarEvent;
use DDD\Domain\AI\Entities\Connections\AgentConnection;

/**
 * An event to create, change or cancel, shown exactly as the step will write it — the calendar, the time, the place,
 * who is told (new invitees marked, people outside the account's domain marked external), what the time overlaps in
 * the calendar and, for a change or a cancel, the event as it was read — with Run and Discard
 * through the stored step ({@see StepProposalConversationWidget}). Built by `createCalendarEvent` (CREATE),
 * `updateCalendarEvent` (UPDATE) and `cancelCalendarEvent` (DELETE) of `agent.connections.calendar`, handed to the
 * gate as `AgentConnectionOperation::$stepProposalWidget`; the gate writes it bound, never the tool or the model.
 *
 * Times are ISO 8601 with offset; an all-day event carries dates (`Y-m-d`, the end exclusive). Event texts are written
 * by others and shown as plain text.
 */
class CalendarEventProposalConversationWidget extends StepProposalConversationWidget
{
    public const string WIDGET_TYPE = 'CalendarEventProposal';

    public const string SUMMARY = 'An event to create, change or cancel in a connected calendar, shown as it will be written, with Run and Discard.';

    public const string WHEN_TO_USE = 'Written by the connection gate only, for createCalendarEvent, updateCalendarEvent and cancelCalendarEvent when the step waits for the owner. Never write it yourself.';

    public const string CHANGE_CREATE = 'CREATE';

    public const string CHANGE_UPDATE = 'UPDATE';

    public const string CHANGE_DELETE = 'DELETE';

    public const array CHANGE_KINDS = [self::CHANGE_CREATE, self::CHANGE_UPDATE, self::CHANGE_DELETE];

    /** @var int The longest description kept */
    public const int MAX_DESCRIPTION_CHARACTERS = 1000;

    /** @var int The longest title and location kept */
    public const int MAX_TEXT_CHARACTERS = 300;

    /** @var int The most attendees one proposal lists */
    public const int MAX_ATTENDEES = 50;

    /** @var int The most overlapping events one proposal names */
    public const int MAX_CONFLICTS = 5;

    /**
     * @var string[] Mail domains of personal accounts: an account on one of them has no organisation, so every other
     * address is external
     */
    public const array PERSONAL_MAIL_DOMAINS = [
        'gmail.com', 'googlemail.com', 'outlook.com', 'outlook.de', 'hotmail.com', 'hotmail.de', 'live.com', 'live.de', 'msn.com',
        'yahoo.com', 'yahoo.de', 'ymail.com', 'icloud.com', 'me.com', 'mac.com', 'aol.com', 'aol.de', 'gmx.de', 'gmx.net',
        'gmx.at', 'gmx.ch', 'web.de', 't-online.de', 'freenet.de', 'posteo.de', 'mailbox.org', 'proton.me', 'protonmail.com',
    ];

    /** @var string|null The connection's name as the owner knows it */
    public ?string $connection = null;

    /** @var string|null The connection's provider (the calendar's product mark) */
    public ?string $provider = null;

    public ?string $calendarId = null;

    /** @var string|null The calendar's name; null = its id is shown */
    public ?string $calendarName = null;

    /** @var string|null The event changed or cancelled; null for a new one */
    public ?string $eventId = null;

    public ?string $title = null;

    public ?string $startsAt = null;

    public ?string $endsAt = null;

    public ?bool $isAllDay = null;

    public ?string $timeZone = null;

    public ?string $location = null;

    /** @var string|null At most {@see MAX_DESCRIPTION_CHARACTERS} */
    public ?string $description = null;

    /**
     * @var array[] Who is on the event (never the connected account itself), each `{address, name?, isNew, isExternal?}`
     * (`isExternal`: outside the account's domain; every other address for a personal account; absent when the account's
     * address is unknown)
     */
    public array $attendees = [];

    /**
     * @var array[] What the event's time overlaps in the calendar, each `{title?, startsAt, endsAt}`; no title = a busy
     * time of a calendar whose events are not the account's to show. At most {@see MAX_CONFLICTS}
     */
    public array $conflicts = [];

    /** @var bool|null The step tells the attendees (invitation, update, cancellation) */
    public ?bool $notifyAttendees = null;

    /** @var array<string, mixed>|null A change or cancel: the event as read, `{title, startsAt, endsAt, location?}` */
    public ?array $before = null;

    /** @var string[] A change: the fields it writes ({@see AgentConnectionCalendarEvent::CHANGEABLE_FIELDS}) */
    public array $changedFields = [];

    /**
     * The proposal of a step on `$calendarEvent` (the event as the step writes it, or the event to cancel); `$eventBefore`
     * is the event as read for a change.
     *
     * @param string[] $changedFields
     */
    public static function forEvent(string $changeKind, AgentConnectionCalendarEvent $calendarEvent, ?AgentConnectionCalendarEvent $eventBefore = null, array $changedFields = []): static
    {
        $eventProposalWidget = new static();
        $eventProposalWidget->changeKind = $changeKind;
        $eventProposalWidget->calendarId = $calendarEvent->calendarId !== '' ? $calendarEvent->calendarId : 'primary';
        $eventProposalWidget->eventId = $calendarEvent->eventId !== '' ? $calendarEvent->eventId : null;
        $eventProposalWidget->title = mb_substr($calendarEvent->title, 0, self::MAX_TEXT_CHARACTERS);
        $eventProposalWidget->startsAt = CalendarAgendaConversationWidget::formatEventTime($calendarEvent, $calendarEvent->startsAt);
        $eventProposalWidget->endsAt = CalendarAgendaConversationWidget::formatEventTime($calendarEvent, $calendarEvent->endsAt);
        $eventProposalWidget->isAllDay = $calendarEvent->isAllDay;
        $eventProposalWidget->timeZone = $calendarEvent->timeZone;
        $eventProposalWidget->location = $calendarEvent->location !== null && trim($calendarEvent->location) !== '' ? mb_substr(trim($calendarEvent->location), 0, self::MAX_TEXT_CHARACTERS) : null;
        $eventProposalWidget->description = $calendarEvent->description !== null && trim($calendarEvent->description) !== ''
            ? mb_substr(trim($calendarEvent->description), 0, self::MAX_DESCRIPTION_CHARACTERS)
            : null;
        $eventProposalWidget->notifyAttendees = $calendarEvent->notifyAttendees;
        $eventProposalWidget->changedFields = $changeKind === self::CHANGE_UPDATE ? array_values($changedFields) : [];
        $eventProposalWidget->addAttendeesOf($calendarEvent, $changeKind === self::CHANGE_DELETE ? $calendarEvent : $eventBefore);
        $eventBeforeOfStep = $changeKind === self::CHANGE_DELETE ? $calendarEvent : $eventBefore;
        if ($changeKind !== self::CHANGE_CREATE && $eventBeforeOfStep !== null) {
            $eventProposalWidget->before = static::withoutNullWidgetFields([
                'title' => mb_substr($eventBeforeOfStep->title, 0, self::MAX_TEXT_CHARACTERS),
                'startsAt' => CalendarAgendaConversationWidget::formatEventTime($eventBeforeOfStep, $eventBeforeOfStep->startsAt),
                'endsAt' => CalendarAgendaConversationWidget::formatEventTime($eventBeforeOfStep, $eventBeforeOfStep->endsAt),
                'isAllDay' => $eventBeforeOfStep->isAllDay,
                'location' => $eventBeforeOfStep->location !== null && trim($eventBeforeOfStep->location) !== '' ? mb_substr(trim($eventBeforeOfStep->location), 0, self::MAX_TEXT_CHARACTERS) : null,
            ]);
        }
        return $eventProposalWidget;
    }

    /** Names the connection the step runs through (the head of the widget) and marks the attendees outside its domain. */
    public function applyConnection(AgentConnection $agentConnection): static
    {
        $this->connection = $agentConnection->getLabel();
        $this->provider = $agentConnection->provider;
        $this->markExternalAttendees($agentConnection->externalAddress);
        return $this;
    }

    /**
     * Marks every attendee whose domain differs from the account's (`isExternal`); for an account on a personal mail
     * domain ({@see PERSONAL_MAIL_DOMAINS}) every attendee is external. Without the account's address nothing is marked.
     */
    public function markExternalAttendees(?string $accountAddress): static
    {
        $accountDomain = static::readMailDomain($accountAddress);
        if ($accountDomain === null) {
            return $this;
        }
        $isPersonalAccount = in_array($accountDomain, self::PERSONAL_MAIL_DOMAINS, true);
        foreach ($this->attendees as $attendeeIndex => $attendee) {
            $attendeeDomain = static::readMailDomain((string)($attendee['address'] ?? ''));
            $this->attendees[$attendeeIndex]['isExternal'] = $isPersonalAccount
                || $attendeeDomain === null
                || ($attendeeDomain !== $accountDomain && !str_ends_with($attendeeDomain, '.' . $accountDomain));
        }
        return $this;
    }

    /** Names one overlapping event (`$title` null: a busy time without a title to show), up to the cap. */
    public function addConflict(?string $title, string $startsAt, string $endsAt): void
    {
        if (count($this->conflicts) >= self::MAX_CONFLICTS) {
            return;
        }
        $this->conflicts[] = static::withoutNullWidgetFields([
            'title' => $title !== null && trim($title) !== '' ? mb_substr(trim($title), 0, self::MAX_TEXT_CHARACTERS) : null,
            'startsAt' => $startsAt,
            'endsAt' => $endsAt,
        ]);
    }

    /** The lower-cased domain of a mail address, or null */
    protected static function readMailDomain(?string $address): ?string
    {
        $atPosition = strrpos((string)$address, '@');
        if ($atPosition === false) {
            return null;
        }
        $domain = mb_strtolower(trim(substr((string)$address, $atPosition + 1)));
        return $domain !== '' ? $domain : null;
    }

    /** Names the calendar by its name. */
    public function withCalendarName(?string $calendarName): static
    {
        $this->calendarName = $calendarName !== null && trim($calendarName) !== '' ? mb_substr(trim($calendarName), 0, self::MAX_TEXT_CHARACTERS) : null;
        return $this;
    }

    /**
     * The attendees of the event (never the connected account itself), each new one marked: an address the event
     * before did not have (every one for a new event).
     */
    protected function addAttendeesOf(AgentConnectionCalendarEvent $calendarEvent, ?AgentConnectionCalendarEvent $eventBefore): void
    {
        $addressesBefore = array_map('mb_strtolower', $eventBefore?->attendees ?? []);
        foreach ($calendarEvent->attendees as $attendeeAddress) {
            $normalizedAddress = mb_strtolower(trim((string)$attendeeAddress));
            $attendeeDetail = $calendarEvent->attendeeDetails?->findByAddress($normalizedAddress) ?? $eventBefore?->attendeeDetails?->findByAddress($normalizedAddress);
            if ($normalizedAddress === '' || ($attendeeDetail?->isSelf ?? false) || count($this->attendees) >= self::MAX_ATTENDEES) {
                continue;
            }
            $this->attendees[] = static::withoutNullWidgetFields([
                'address' => $normalizedAddress,
                'name' => $attendeeDetail?->name,
                'isNew' => $eventBefore === null || !in_array($normalizedAddress, $addressesBefore, true),
            ]);
        }
    }

    protected function getProposalFields(): array
    {
        return [
            'connection' => $this->connection,
            'provider' => $this->provider,
            'calendarId' => $this->calendarId,
            'calendarName' => $this->calendarName,
            'eventId' => $this->eventId,
            'title' => $this->title,
            'startsAt' => $this->startsAt,
            'endsAt' => $this->endsAt,
            'isAllDay' => $this->isAllDay,
            'timeZone' => $this->timeZone,
            'location' => $this->location,
            'description' => $this->description,
            'attendees' => array_values(array_slice($this->attendees, 0, self::MAX_ATTENDEES)),
            'notifyAttendees' => $this->notifyAttendees,
            'conflicts' => $this->conflicts !== [] ? array_values(array_slice($this->conflicts, 0, self::MAX_CONFLICTS)) : null,
            'before' => $this->before,
            'changedFields' => $this->changedFields !== [] ? $this->changedFields : null,
        ];
    }
}
