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
use DDD\Domain\AI\Entities\Connections\AgentConnectionScopeBoundary;
use DDD\Domain\AI\Exceptions\Connections\AgentConnectionRefusedException;
use DDD\Domain\AI\Services\Connections\Adapters\CalendarAgentConnectionAdapter;
use DDD\Infrastructure\Base\DateTime\DateTime;
use Google\Service\Calendar as GoogleCalendar;
use Google\Service\Exception as GoogleServiceException;

/**
 * The calendar side of the Google adapter ({@see \DDD\Domain\AI\Services\Connections\Adapters\CalendarAgentConnectionAdapter}):
 * calendars, free/busy, events and their writes (create, change, cancel), inside the connection's scope boundaries. A
 * change is refused when the event's etag moved since it was read, and the patch itself carries `If-Match` on that etag;
 * a cancel deletes under `If-Match` on the etag the step was approved on. The answer to an invitation
 * ({@see \DDD\Domain\AI\Services\Connections\Adapters\CalendarInvitationsAgentConnectionAdapter}) patches the
 * account's own attendee entry only, under `If-Match` as well.
 * The using class provides `getAuthorizedClient()` and `requireConnection()`.
 */
trait GoogleCalendarAgentConnectionAdapterTrait
{
    public function listCalendars(): AgentConnectionCalendars
    {
        $googleCalendar = new GoogleCalendar($this->getAuthorizedClient());
        $calendars = new AgentConnectionCalendars();
        $allowedCalendarIds = $this->requireConnection()->getScopeBoundaryValues(AgentConnectionScopeBoundary::KIND_CALENDAR);
        foreach ($googleCalendar->calendarList->listCalendarList(['maxResults' => 100])->getItems() ?? [] as $calendarListEntry) {
            if ($allowedCalendarIds !== [] && !in_array($calendarListEntry->getId(), $allowedCalendarIds, true)) {
                continue;
            }
            $calendar = new AgentConnectionCalendar();
            $calendar->calendarId = (string)$calendarListEntry->getId();
            $calendar->name = (string)($calendarListEntry->getSummaryOverride() ?: $calendarListEntry->getSummary());
            $calendar->isPrimary = (bool)$calendarListEntry->getPrimary();
            $calendar->timeZone = $calendarListEntry->getTimeZone();
            $calendar->accessRole = $calendarListEntry->getAccessRole();
            $calendar->color = $calendarListEntry->getBackgroundColor() ?: null;
            $calendars->add($calendar);
        }
        return $calendars;
    }

    public function getFreeBusy(array $calendarIds, DateTime $fromTime, DateTime $toTime): AgentConnectionBusyPeriods
    {
        $googleCalendar = new GoogleCalendar($this->getAuthorizedClient());
        $freeBusyRequest = new GoogleCalendar\FreeBusyRequest();
        $freeBusyRequest->setTimeMin($fromTime->format(DATE_RFC3339));
        $freeBusyRequest->setTimeMax($toTime->format(DATE_RFC3339));
        $requestItems = [];
        if ($calendarIds === []) {
            throw new AgentConnectionRefusedException('Name the calendars to read free/busy of.');
        }
        foreach ($calendarIds as $calendarId) {
            $requestItem = new GoogleCalendar\FreeBusyRequestItem();
            $requestItem->setId($calendarId);
            $requestItems[] = $requestItem;
        }
        $freeBusyRequest->setItems($requestItems);
        $freeBusyAnswer = $googleCalendar->freebusy->query($freeBusyRequest);
        $busyPeriods = new AgentConnectionBusyPeriods();
        foreach ($freeBusyAnswer->getCalendars() ?? [] as $calendarId => $freeBusyCalendar) {
            // a calendar Google could not read (not shared, notFound, a backend error) answers with errors and no busy
            // times: it is named unreadable, never taken as free
            if (($freeBusyCalendar->getErrors() ?? []) !== []) {
                $busyPeriods->addUnreadableCalendar((string)$calendarId);
                continue;
            }
            foreach ($freeBusyCalendar->getBusy() ?? [] as $timePeriod) {
                $busyPeriod = new AgentConnectionBusyPeriod();
                $busyPeriod->calendarId = (string)$calendarId;
                $busyPeriod->startsAt = static::parseProviderTime((string)$timePeriod->getStart());
                $busyPeriod->endsAt = static::parseProviderTime((string)$timePeriod->getEnd());
                $busyPeriods->add($busyPeriod);
            }
        }
        return $busyPeriods;
    }

    public function listCalendarEvents(string $calendarId, DateTime $fromTime, DateTime $toTime, ?string $query, int $maximumResults): AgentConnectionCalendarEvents
    {
        $this->requireCalendarInBoundaries($calendarId);
        $googleCalendar = new GoogleCalendar($this->getAuthorizedClient());
        $listParameters = ['timeMin' => $fromTime->format(DATE_RFC3339), 'timeMax' => $toTime->format(DATE_RFC3339), 'singleEvents' => true, 'orderBy' => 'startTime', 'maxResults' => max(1, min(250, $maximumResults))];
        if ($query !== null && $query !== '') {
            $listParameters['q'] = $query;
        }
        $calendarEvents = new AgentConnectionCalendarEvents();
        foreach ($googleCalendar->events->listEvents($calendarId, $listParameters)->getItems() ?? [] as $googleEvent) {
            $calendarEvent = $this->toCalendarEvent($googleEvent, $calendarId);
            $calendarEvents->add($calendarEvent);
        }
        return $calendarEvents;
    }

    public function createCalendarEvent(AgentConnectionCalendarEvent $calendarEvent): AgentConnectionSendResult
    {
        $calendarId = $calendarEvent->calendarId !== '' ? $calendarEvent->calendarId : 'primary';
        $this->requireCalendarInBoundaries($calendarId);
        $googleCalendar = new GoogleCalendar($this->getAuthorizedClient());
        $googleEvent = new GoogleCalendar\Event();
        $googleEvent->setSummary($calendarEvent->title);
        $googleEvent->setLocation($calendarEvent->location);
        $googleEvent->setDescription($calendarEvent->buildDescriptionForProvider());
        $startDateTime = new GoogleCalendar\EventDateTime();
        $endDateTime = new GoogleCalendar\EventDateTime();
        if ($calendarEvent->startsAt === null || $calendarEvent->endsAt === null) {
            throw new AgentConnectionRefusedException('An event needs a start and an end.');
        }
        if ($calendarEvent->isAllDay) {
            $startDateTime->setDate($calendarEvent->startsAt->format('Y-m-d'));
            $endDateTime->setDate($calendarEvent->endsAt->format('Y-m-d'));
        } else {
            $startDateTime->setDateTime($calendarEvent->startsAt->format(DATE_RFC3339));
            $endDateTime->setDateTime($calendarEvent->endsAt->format(DATE_RFC3339));
        }
        $googleEvent->setStart($startDateTime);
        $googleEvent->setEnd($endDateTime);
        $eventAttendees = [];
        foreach ($calendarEvent->attendees as $attendeeAddress) {
            $eventAttendee = new GoogleCalendar\EventAttendee();
            $eventAttendee->setEmail($attendeeAddress);
            $eventAttendees[] = $eventAttendee;
        }
        $googleEvent->setAttendees($eventAttendees);
        $createdEvent = $googleCalendar->events->insert($calendarId, $googleEvent, ['sendUpdates' => $calendarEvent->attendees !== [] ? 'all' : 'none']);
        $sendResult = AgentConnectionSendResult::newInstance();
        $sendResult->externalId = (string)$createdEvent->getId();
        return $sendResult;
    }

    public function getCalendarEvent(string $calendarId, string $eventId): ?AgentConnectionCalendarEvent
    {
        $this->requireCalendarInBoundaries($calendarId);
        $googleEvent = $this->findGoogleEvent(new GoogleCalendar($this->getAuthorizedClient()), $calendarId, $eventId);
        if ($googleEvent === null || $googleEvent->getStatus() === 'cancelled') {
            return null;
        }
        return $this->toCalendarEvent($googleEvent, $calendarId);
    }

    public function updateCalendarEvent(AgentConnectionCalendarEvent $calendarEvent, array $fieldNames): AgentConnectionSendResult
    {
        $calendarId = $calendarEvent->calendarId !== '' ? $calendarEvent->calendarId : 'primary';
        $this->requireCalendarInBoundaries($calendarId);
        $googleCalendar = new GoogleCalendar($this->getAuthorizedClient());
        $currentEvent = $this->findGoogleEvent($googleCalendar, $calendarId, $calendarEvent->eventId);
        if ($currentEvent === null || $currentEvent->getStatus() === 'cancelled') {
            throw new AgentConnectionRefusedException("The event {$calendarEvent->eventId} is no longer in the calendar $calendarId.");
        }
        // the etag of the read the owner confirmed: an event changed since then is shown to the owner again, never overwritten
        if ($calendarEvent->etag !== null && $calendarEvent->etag !== '' && (string)$currentEvent->getEtag() !== $calendarEvent->etag) {
            throw new AgentConnectionRefusedException(sprintf(CalendarAgentConnectionAdapter::EVENT_CHANGED_SINCE_READ, $calendarEvent->eventId, 'change'));
        }
        $eventPatch = new GoogleCalendar\Event();
        if (in_array('title', $fieldNames, true)) {
            $eventPatch->setSummary($calendarEvent->title);
        }
        if (in_array('location', $fieldNames, true)) {
            $eventPatch->setLocation((string)$calendarEvent->location);
        }
        if (in_array('description', $fieldNames, true)) {
            $eventPatch->setDescription((string)$calendarEvent->buildDescriptionForProvider());
        }
        if (array_intersect(['startsAt', 'endsAt', 'isAllDay'], $fieldNames) !== []) {
            if ($calendarEvent->startsAt === null || $calendarEvent->endsAt === null) {
                throw new AgentConnectionRefusedException('An event needs a start and an end.');
            }
            $eventPatch->setStart($this->buildEventDateTime($calendarEvent->startsAt, $calendarEvent->isAllDay, $calendarEvent->timeZone));
            $eventPatch->setEnd($this->buildEventDateTime($calendarEvent->endsAt, $calendarEvent->isAllDay, $calendarEvent->timeZone));
        }
        if (in_array('attendees', $fieldNames, true)) {
            $eventPatch->setAttendees($this->buildEventAttendees($calendarEvent->attendees, $currentEvent));
        }
        $updatedEvent = $this->patchGoogleEventIfUnchanged($googleCalendar, $calendarId, $calendarEvent, $eventPatch, (string)$currentEvent->getEtag());
        $sendResult = AgentConnectionSendResult::newInstance();
        $sendResult->externalId = (string)$updatedEvent->getId();
        return $sendResult;
    }

    public function cancelCalendarEvent(AgentConnectionCalendarEvent $calendarEvent): AgentConnectionSendResult
    {
        $calendarId = $calendarEvent->calendarId !== '' ? $calendarEvent->calendarId : 'primary';
        $this->requireCalendarInBoundaries($calendarId);
        $googleCalendar = new GoogleCalendar($this->getAuthorizedClient());
        try {
            $this->deleteGoogleEventIfUnchanged($googleCalendar, $calendarId, $calendarEvent);
        } catch (GoogleServiceException $googleServiceException) {
            // an event already gone (deleted meanwhile, 404 / 410) is cancelled
            if (!in_array($googleServiceException->getCode(), [404, 410], true)) {
                throw $googleServiceException;
            }
        }
        $sendResult = AgentConnectionSendResult::newInstance();
        $sendResult->externalId = $calendarEvent->eventId;
        return $sendResult;
    }

    /**
     * Answers an invitation in the account's own attendee entry only: the event (the occurrence, or the series' event
     * for the whole series) is read, its etag compared with the one the step was approved on, the account's entry
     * (`self`) found, and the patch carries `attendeesOmitted: true` with that one entry, its response status and
     * comment changed and every other field of the entry kept. Google then changes only the participant's response:
     * no other attendee and nothing of the event is written. `sendUpdates` is `all` when the organizer is told, else
     * `none`. The patch runs under `If-Match` on the etag read.
     *
     * @throws AgentConnectionRefusedException
     */
    public function answerCalendarInvitation(AgentConnectionCalendarInvitationAnswer $invitationAnswer): AgentConnectionSendResult
    {
        $calendarId = $invitationAnswer->calendarId !== '' ? $invitationAnswer->calendarId : 'primary';
        $this->requireCalendarInBoundaries($calendarId);
        $googleCalendar = new GoogleCalendar($this->getAuthorizedClient());
        $currentEvent = $this->findGoogleEvent($googleCalendar, $calendarId, $invitationAnswer->eventId);
        if ($currentEvent === null || $currentEvent->getStatus() === 'cancelled') {
            throw new AgentConnectionRefusedException("The event {$invitationAnswer->eventId} is no longer in the calendar $calendarId.");
        }
        if ($invitationAnswer->etag !== null && $invitationAnswer->etag !== '' && (string)$currentEvent->getEtag() !== $invitationAnswer->etag) {
            throw new AgentConnectionRefusedException(sprintf(CalendarAgentConnectionAdapter::EVENT_CHANGED_SINCE_READ, $invitationAnswer->eventId, 'answer'));
        }
        // the entry is checked against the event as it is now: an organizer, or an account no longer invited, has nothing to answer
        AgentConnectionCalendarInvitationAnswer::requireAnswerableSelfAttendee($this->toCalendarEvent($currentEvent, $calendarId), (string)$this->requireConnection()->externalAddress);
        $selfAttendee = $this->findGoogleSelfAttendee($currentEvent);
        if ($selfAttendee === null) {
            throw new AgentConnectionRefusedException(sprintf(AgentConnectionCalendarInvitationAnswer::NOT_AN_ATTENDEE, $invitationAnswer->eventId));
        }
        $answeredAttendee = clone $selfAttendee;
        $answeredAttendee->setResponseStatus($invitationAnswer->responseStatus);
        if ($invitationAnswer->comment !== null) {
            $answeredAttendee->setComment($invitationAnswer->comment);
        }
        $eventPatch = new GoogleCalendar\Event();
        $eventPatch->setAttendeesOmitted(true);
        $eventPatch->setAttendees([$answeredAttendee]);
        $patchedEvent = AgentConnectionCalendarEvent::newInstance();
        $patchedEvent->eventId = $invitationAnswer->eventId;
        $patchedEvent->notifyAttendees = $invitationAnswer->notifyOrganizer;
        $answeredEvent = $this->patchGoogleEventIfUnchanged($googleCalendar, $calendarId, $patchedEvent, $eventPatch, (string)$currentEvent->getEtag(), 'answer');
        $sendResult = AgentConnectionSendResult::newInstance();
        $sendResult->externalId = (string)($answeredEvent->getId() ?: $invitationAnswer->eventId);
        return $sendResult;
    }

    /** The attendee entry of the connected account itself (`self`) of a provider event, or null */
    protected function findGoogleSelfAttendee(GoogleCalendar\Event $googleEvent): ?GoogleCalendar\EventAttendee
    {
        foreach ($googleEvent->getAttendees() ?? [] as $eventAttendee) {
            if ($eventAttendee->getSelf()) {
                return $eventAttendee;
            }
        }
        return null;
    }

    /**
     * Deletes the event under Google's `If-Match` on the etag the step was approved on, so an event changed since that
     * read is refused by Google (412) instead of cancelled as it is now. Without an etag the delete is unconditional.
     *
     * @throws AgentConnectionRefusedException when the event changed since it was read
     */
    protected function deleteGoogleEventIfUnchanged(GoogleCalendar $googleCalendar, string $calendarId, AgentConnectionCalendarEvent $calendarEvent): void
    {
        $optionalParameters = ['sendUpdates' => $calendarEvent->notifyAttendees ? 'all' : 'none'];
        $approvedEtag = (string)$calendarEvent->etag;
        if ($approvedEtag === '') {
            $googleCalendar->events->delete($calendarId, $calendarEvent->eventId, $optionalParameters);
            return;
        }
        $googleClient = $googleCalendar->getClient();
        $googleClient->setDefer(true);
        try {
            /** @var \Psr\Http\Message\RequestInterface $deleteRequest */
            $deleteRequest = $googleCalendar->events->delete($calendarId, $calendarEvent->eventId, $optionalParameters);
        } finally {
            $googleClient->setDefer(false);
        }
        try {
            $googleClient->execute($deleteRequest->withHeader('If-Match', $approvedEtag));
        } catch (GoogleServiceException $googleServiceException) {
            if ($googleServiceException->getCode() !== 412) {
                throw $googleServiceException;
            }
            throw new AgentConnectionRefusedException(sprintf(CalendarAgentConnectionAdapter::EVENT_CHANGED_SINCE_READ, $calendarEvent->eventId, 'cancel'));
        }
    }

    /**
     * Patches the event under Google's `If-Match` on the etag just read, so a change landing between that read and the
     * patch is refused by Google (412) instead of overwritten. The client is deferred for this one call to set the header.
     * `$stepName` names the step in that refusal (`change`, `answer`).
     */
    protected function patchGoogleEventIfUnchanged(
        GoogleCalendar $googleCalendar,
        string $calendarId,
        AgentConnectionCalendarEvent $calendarEvent,
        GoogleCalendar\Event $eventPatch,
        string $currentEtag,
        string $stepName = 'change'
    ): GoogleCalendar\Event {
        $googleClient = $googleCalendar->getClient();
        $optionalParameters = ['sendUpdates' => $calendarEvent->notifyAttendees ? 'all' : 'none'];
        if ($currentEtag === '') {
            return $googleCalendar->events->patch($calendarId, $calendarEvent->eventId, $eventPatch, $optionalParameters);
        }
        $googleClient->setDefer(true);
        try {
            /** @var \Psr\Http\Message\RequestInterface $patchRequest */
            $patchRequest = $googleCalendar->events->patch($calendarId, $calendarEvent->eventId, $eventPatch, $optionalParameters);
        } finally {
            $googleClient->setDefer(false);
        }
        try {
            return $googleClient->execute($patchRequest->withHeader('If-Match', $currentEtag), GoogleCalendar\Event::class);
        } catch (GoogleServiceException $googleServiceException) {
            if ($googleServiceException->getCode() !== 412) {
                throw $googleServiceException;
            }
            throw new AgentConnectionRefusedException(sprintf(CalendarAgentConnectionAdapter::EVENT_CHANGED_SINCE_READ, $calendarEvent->eventId, $stepName));
        }
    }

    /** The provider's event, or null when the calendar has none of that id (404 / 410) */
    protected function findGoogleEvent(GoogleCalendar $googleCalendar, string $calendarId, string $eventId): ?GoogleCalendar\Event
    {
        try {
            return $googleCalendar->events->get($calendarId, $eventId);
        } catch (GoogleServiceException $googleServiceException) {
            if (in_array($googleServiceException->getCode(), [404, 410], true)) {
                return null;
            }
            throw $googleServiceException;
        }
    }

    /** One provider event as the package's event: times, attendees with their answers, links, version, series */
    protected function toCalendarEvent(GoogleCalendar\Event $googleEvent, string $calendarId): AgentConnectionCalendarEvent
    {
        $calendarEvent = new AgentConnectionCalendarEvent();
        $calendarEvent->eventId = (string)$googleEvent->getId();
        $calendarEvent->calendarId = $calendarId;
        $calendarEvent->title = (string)$googleEvent->getSummary();
        $calendarEvent->isAllDay = $googleEvent->getStart()?->getDate() !== null;
        $calendarEvent->startsAt = static::parseProviderTime($googleEvent->getStart()?->getDateTime() ?? $googleEvent->getStart()?->getDate());
        $calendarEvent->endsAt = static::parseProviderTime($googleEvent->getEnd()?->getDateTime() ?? $googleEvent->getEnd()?->getDate());
        $calendarEvent->timeZone = $googleEvent->getStart()?->getTimeZone() ?: null;
        $calendarEvent->location = $googleEvent->getLocation();
        $calendarEvent->description = $googleEvent->getDescription() !== null ? static::shorten((string)$googleEvent->getDescription(), 2000) : null;
        $attendeeAddresses = [];
        $attendeeDetails = new AgentConnectionCalendarAttendees();
        foreach ($googleEvent->getAttendees() ?? [] as $eventAttendee) {
            if ((string)$eventAttendee->getEmail() === '') {
                continue;
            }
            $attendeeAddresses[] = (string)$eventAttendee->getEmail();
            $calendarAttendee = AgentConnectionCalendarAttendee::of((string)$eventAttendee->getEmail(), $eventAttendee->getDisplayName(), $eventAttendee->getResponseStatus());
            $calendarAttendee->isOrganizer = (bool)$eventAttendee->getOrganizer();
            $calendarAttendee->isOptional = (bool)$eventAttendee->getOptional();
            $calendarAttendee->isSelf = (bool)$eventAttendee->getSelf();
            $calendarAttendee->comment = $eventAttendee->getComment() !== null && trim((string)$eventAttendee->getComment()) !== '' ? static::shorten((string)$eventAttendee->getComment(), 500) : null;
            $attendeeDetails->add($calendarAttendee);
        }
        $calendarEvent->attendees = $attendeeAddresses;
        $calendarEvent->attendeeDetails = $attendeeDetails;
        $calendarEvent->organizer = $googleEvent->getOrganizer()?->getEmail();
        $calendarEvent->status = $googleEvent->getStatus();
        $calendarEvent->webLink = $googleEvent->getHtmlLink() ?: null;
        $calendarEvent->conferenceLink = $this->findConferenceLink($googleEvent);
        $calendarEvent->etag = $googleEvent->getEtag() ?: null;
        $calendarEvent->recurringEventId = $googleEvent->getRecurringEventId() ?: null;
        $calendarEvent->isRecurring = $calendarEvent->recurringEventId !== null || ($googleEvent->getRecurrence() ?? []) !== [];
        return $calendarEvent;
    }

    /** The video entry point of the event's conference (Meet, Zoom …), else its Hangouts link; null without one */
    protected function findConferenceLink(GoogleCalendar\Event $googleEvent): ?string
    {
        foreach ($googleEvent->getConferenceData()?->getEntryPoints() ?? [] as $entryPoint) {
            if ($entryPoint->getEntryPointType() === 'video' && (string)$entryPoint->getUri() !== '') {
                return (string)$entryPoint->getUri();
            }
        }
        return $googleEvent->getHangoutLink() ?: null;
    }

    protected function buildEventDateTime(DateTime $time, bool $isAllDay, ?string $timeZone): GoogleCalendar\EventDateTime
    {
        $eventDateTime = new GoogleCalendar\EventDateTime();
        if ($isAllDay) {
            $eventDateTime->setDate($time->format('Y-m-d'));
            return $eventDateTime;
        }
        $eventDateTime->setDateTime($time->format(DATE_RFC3339));
        if ($timeZone !== null && $timeZone !== '') {
            $eventDateTime->setTimeZone($timeZone);
        }
        return $eventDateTime;
    }

    /**
     * The attendee list of a change: an address that already was an attendee keeps its entry (its answer, its role),
     * a new one is invited.
     *
     * @param string[] $attendeeAddresses
     * @return GoogleCalendar\EventAttendee[]
     */
    protected function buildEventAttendees(array $attendeeAddresses, GoogleCalendar\Event $currentEvent): array
    {
        $currentAttendeesByAddress = [];
        foreach ($currentEvent->getAttendees() ?? [] as $currentAttendee) {
            $currentAttendeesByAddress[mb_strtolower((string)$currentAttendee->getEmail())] = $currentAttendee;
        }
        $eventAttendees = [];
        foreach ($attendeeAddresses as $attendeeAddress) {
            $normalizedAddress = mb_strtolower(trim((string)$attendeeAddress));
            if ($normalizedAddress === '') {
                continue;
            }
            $eventAttendee = $currentAttendeesByAddress[$normalizedAddress] ?? new GoogleCalendar\EventAttendee();
            $eventAttendee->setEmail($eventAttendee->getEmail() ?: $normalizedAddress);
            $eventAttendees[] = $eventAttendee;
        }
        return $eventAttendees;
    }

    protected function requireCalendarInBoundaries(string $calendarId): void
    {
        $allowedCalendarIds = $this->requireConnection()->getScopeBoundaryValues(AgentConnectionScopeBoundary::KIND_CALENDAR);
        if ($allowedCalendarIds !== [] && !in_array($calendarId, $allowedCalendarIds, true) && !($calendarId === 'primary' && in_array((string)$this->requireConnection()->externalAddress, $allowedCalendarIds, true))) {
            throw new AgentConnectionRefusedException("The calendar $calendarId is outside the calendars released for this connection.");
        }
    }
}
