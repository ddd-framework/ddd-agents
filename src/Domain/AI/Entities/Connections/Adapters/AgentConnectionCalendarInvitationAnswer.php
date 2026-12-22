<?php

declare(strict_types=1);

namespace DDD\Domain\AI\Entities\Connections\Adapters;

use DDD\Domain\AI\Exceptions\Connections\AgentConnectionRefusedException;
use DDD\Domain\Base\Entities\ValueObject;

/**
 * The connected account's answer to an invitation: accepted, tentative or declined, with an optional comment, for one
 * event or for its whole series. It changes the account's OWN attendee entry only: never another attendee, never the
 * event itself (title, time, attendee list). As the payload of an outward step
 * ({@see \DDD\Domain\AI\Entities\Connections\AgentConnectionStepArguments::$calendarInvitationAnswer}) it is stored with
 * an approval request and run exactly so.
 *
 * `eventId` is the event whose own entry is answered: the occurrence for {@see SCOPE_THIS_EVENT}, the series' event
 * (the recurring event id of an occurrence) for {@see SCOPE_SERIES}. `etag` is the version of that event as read: an
 * answer to an event changed since is refused ({@see \DDD\Domain\AI\Services\Connections\Adapters\CalendarAgentConnectionAdapter::EVENT_CHANGED_SINCE_READ}).
 */
class AgentConnectionCalendarInvitationAnswer extends ValueObject
{
    /** @var string The answer covers the one event (one occurrence of a series) */
    public const string SCOPE_THIS_EVENT = 'THIS_EVENT';

    /** @var string The answer covers every occurrence of the series */
    public const string SCOPE_SERIES = 'SERIES';

    /** @var string[] */
    public const array SCOPES = [self::SCOPE_THIS_EVENT, self::SCOPE_SERIES];

    /** @var string[] The answers an invitation takes ({@see AgentConnectionCalendarAttendee::RESPONSE_*} without needsAction) */
    public const array RESPONSES = [
        AgentConnectionCalendarAttendee::RESPONSE_ACCEPTED,
        AgentConnectionCalendarAttendee::RESPONSE_TENTATIVE,
        AgentConnectionCalendarAttendee::RESPONSE_DECLINED,
    ];

    /** @var int The longest comment kept */
    public const int MAX_COMMENT_CHARACTERS = 500;

    /** @var string The refusal for an event the connected account is no attendee of (`%s` = the event's id) */
    public const string NOT_AN_ATTENDEE = 'The connected account is no attendee of the event %s: there is no invitation to answer.';

    /** @var string The refusal for an event the connected account organizes (`%s` = the event's id) */
    public const string ORGANIZER_OF_EVENT = 'The connected account organizes the event %s: an organizer has no invitation to answer.';

    /** @var string The line of the step and the result when the stage rule withheld the organizer's notification */
    public const string ORGANIZER_NOT_TOLD_BY_STAGE_RULE = 'The organizer is not told: outside production the stage rule lets a notification reach only allow-listed addresses.';

    /** @var string The refusal of an unknown answer (`%s` = the given answer) */
    public const string UNKNOWN_RESPONSE = 'Unknown answer "%s": answer with accepted, tentative or declined.';

    public string $calendarId = 'primary';

    /** @var string The event whose own attendee entry is answered: the occurrence, or the series' event for SCOPE_SERIES */
    public string $eventId = '';

    /** @var string THIS_EVENT or SERIES */
    public string $scope = self::SCOPE_THIS_EVENT;

    /** @var string accepted, tentative or declined */
    public string $responseStatus = AgentConnectionCalendarAttendee::RESPONSE_ACCEPTED;

    /** @var string|null A comment for the organizer; null keeps the comment the entry has */
    public ?string $comment = null;

    /** @var bool The provider tells the organizer of the answer (Google: `sendUpdates=all`); false answers silently */
    public bool $notifyOrganizer = true;

    /**
     * @var bool The organizer would be told but the stage recipient rule withheld it (outside production, the organizer
     *     not allow-listed): {@see $notifyOrganizer} is then false and the answer goes out silently
     */
    public bool $isOrganizerNotificationWithheldByStage = false;

    /** @var string|null The version of the answered event as read */
    public ?string $etag = null;

    /** @var string The account's own attendee address as the read event lists it (lower case) */
    public string $selfAddress = '';

    /**
     * The answer of a known kind, or a refusal.
     *
     * @throws AgentConnectionRefusedException
     */
    public static function normalizeResponseStatus(string $responseStatus): string
    {
        $normalizedResponseStatus = strtolower(trim($responseStatus));
        if (!in_array($normalizedResponseStatus, self::RESPONSES, true)) {
            throw new AgentConnectionRefusedException(sprintf(self::UNKNOWN_RESPONSE, mb_substr(trim($responseStatus), 0, 40)));
        }
        return $normalizedResponseStatus;
    }

    /**
     * The connected account's own attendee entry of `$calendarEvent`, the entry an answer changes. Refused when the
     * account is no attendee, or when it organizes the event (an organizer has no invitation).
     *
     * @throws AgentConnectionRefusedException
     */
    public static function requireAnswerableSelfAttendee(AgentConnectionCalendarEvent $calendarEvent, ?string $connectionAddress = null): AgentConnectionCalendarAttendee
    {
        $selfAttendee = $calendarEvent->attendeeDetails?->findSelf();
        $normalizedConnectionAddress = mb_strtolower(trim((string)$connectionAddress));
        $isOrganizedByAccount = ($selfAttendee?->isOrganizer ?? false)
            || ($calendarEvent->organizer !== null && $normalizedConnectionAddress !== '' && mb_strtolower(trim($calendarEvent->organizer)) === $normalizedConnectionAddress);
        if ($isOrganizedByAccount) {
            throw new AgentConnectionRefusedException(sprintf(self::ORGANIZER_OF_EVENT, $calendarEvent->eventId));
        }
        if ($selfAttendee === null) {
            throw new AgentConnectionRefusedException(sprintf(self::NOT_AN_ATTENDEE, $calendarEvent->eventId));
        }
        return $selfAttendee;
    }

    /** A comment as it goes to the provider: one trimmed text, at most {@see MAX_COMMENT_CHARACTERS}; blank = none */
    public static function normalizeComment(?string $comment): ?string
    {
        $trimmedComment = trim((string)$comment);
        return $trimmedComment !== '' ? mb_substr($trimmedComment, 0, self::MAX_COMMENT_CHARACTERS) : null;
    }

    public function isForSeries(): bool
    {
        return $this->scope === self::SCOPE_SERIES;
    }

    /** The provider's `sendUpdates` of the answer: the organizer is told, or nobody */
    public function getSendUpdates(): string
    {
        return $this->notifyOrganizer ? 'all' : 'none';
    }
}
