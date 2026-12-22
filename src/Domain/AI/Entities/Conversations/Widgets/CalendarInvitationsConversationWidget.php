<?php

declare(strict_types=1);

namespace DDD\Domain\AI\Entities\Conversations\Widgets;

use DDD\Domain\AI\Entities\Connections\Adapters\AgentConnectionCalendarInvitation;
use DDD\Infrastructure\Base\DateTime\DateTime;
use DDD\Infrastructure\Untrusted\UnsafeNameCharacters;

/**
 * The open invitations of the connected account in a range (its own attendee entry answers `needsAction`), read by
 * `listCalendarInvitations` of `agent.connections.calendar` (never by the model): per invitation the event's title,
 * time, place and organizer, a series once with its open occurrences, and the three answers the owner may click
 * (accepted, tentative, declined). A snapshot with its "as of" time, written by the tool only, once per owner message
 * and range, in an attended run.
 *
 * The texts are written by others: title, organizer name and place are stored with their control, text-direction and
 * invisible characters escaped ({@see UnsafeNameCharacters::escapeUnsafeNameCharacters()}), and shown as plain text.
 *
 * The owner's click arrives as a FRONTEND_WIDGET_CLICK signal naming the wire name, the event and the answer
 * ({@see ANSWERED_SENTENCE}); it answers nothing by itself: the agent then calls `answerCalendarInvitation`, whose step
 * the owner confirms. The sentence is a stored contract pinned by `calendar-invitations-widget-contract.json`; never
 * reword it. A host replaces the widget like any package widget (a subclass in its domain widget folder, or
 * `REPLACES_PACKAGE_WIDGET`; its web entry `replacesPackageWidget`).
 */
class CalendarInvitationsConversationWidget extends ConnectionSnapshotConversationWidget implements AnswerableConversationWidget
{
    public const string WIDGET_TYPE = 'CalendarInvitations';

    public const bool AWAITS_OWNER_INPUT = true;

    public const string OWNER_CONTROL = 'answer one invitation: accept, maybe or decline';

    public const string SUMMARY = 'The owner\'s open calendar invitations (not yet answered) with title, time and organizer; the owner answers one with accept, maybe or decline.';

    public const string WHEN_TO_USE = 'Written by listCalendarInvitations only, never by the model. An answer arrives as a signal naming the event and the answer, e.g. `User answered the invitation 7h2kq0 with accepted on the CalendarInvitations widget.`: answer it with answerCalendarInvitation.';

    /** @var int The most invitations one widget lists */
    public const int MAX_INVITATIONS = 25;

    /** @var int The longest title, place or name kept */
    public const int MAX_TEXT_CHARACTERS = 200;

    /** @var string The owner's answer (`%1$s` = the event id as the block carries it, `%2$s` = accepted, tentative or declined). A stored contract. */
    public const string ANSWERED_SENTENCE = 'User answered the invitation %1$s with %2$s on the CalendarInvitations widget.';

    /** @var string The sentence: group 1 the event id, group 2 the answer */
    public const string ANSWERED_SENTENCE_PATTERN = '/^User answered the invitation (\S+) with (accepted|tentative|declined) on the CalendarInvitations widget\.$/';

    /** @var string|null The start of the range read (ISO 8601 with offset) */
    public ?string $fromTime = null;

    /** @var string|null The end of the range read (ISO 8601 with offset) */
    public ?string $toTime = null;

    /** @var string|null The time zone the web shows the times in */
    public ?string $timeZone = null;

    /**
     * @var array[] The open invitations, earliest first, each `{eventId, calendarId, title, startsAt, endsAt, isAllDay,
     *     location?, organizer?, organizerName?, isRecurring, occurrenceCount?, attendeeCount, webLink?}`, at most
     *     {@see MAX_INVITATIONS}
     */
    public array $invitations = [];

    /** @var bool The range holds more open invitations than the widget lists */
    public bool $hasMore = false;

    /** The widget of a range; the invitations are added with {@see addInvitation()}. */
    public static function forRange(DateTime $fromTime, DateTime $toTime, ?string $timeZone): static
    {
        $calendarInvitationsWidget = new static();
        $calendarInvitationsWidget->fromTime = $fromTime->format(DateTime::ATOM);
        $calendarInvitationsWidget->toTime = $toTime->format(DateTime::ATOM);
        $calendarInvitationsWidget->timeZone = $timeZone;
        return $calendarInvitationsWidget;
    }

    /** Lists one open invitation, its foreign texts escaped; past the cap it marks {@see $hasMore} instead. */
    public function addInvitation(AgentConnectionCalendarInvitation $calendarInvitation): bool
    {
        if (count($this->invitations) >= self::MAX_INVITATIONS) {
            $this->hasMore = true;
            return false;
        }
        $this->invitations[] = static::withoutNullWidgetFields([
            'eventId' => $calendarInvitation->eventId,
            'calendarId' => $calendarInvitation->calendarId,
            'title' => static::escapeForeignText($calendarInvitation->title) ?? '',
            'startsAt' => static::formatInvitationTime($calendarInvitation, $calendarInvitation->startsAt),
            'endsAt' => static::formatInvitationTime($calendarInvitation, $calendarInvitation->endsAt),
            'isAllDay' => $calendarInvitation->isAllDay,
            'location' => static::escapeForeignText($calendarInvitation->location),
            'organizer' => static::escapeForeignText($calendarInvitation->organizer),
            'organizerName' => static::escapeForeignText($calendarInvitation->organizerName),
            'isRecurring' => $calendarInvitation->isRecurring,
            'occurrenceCount' => $calendarInvitation->occurrenceCount > 1 ? $calendarInvitation->occurrenceCount : null,
            'attendeeCount' => $calendarInvitation->attendeeCount,
            'webLink' => $calendarInvitation->webLink,
        ]);
        return true;
    }

    /** A time as the block carries it: a date for an all-day event, else ISO 8601 with offset; null without one */
    public static function formatInvitationTime(AgentConnectionCalendarInvitation $calendarInvitation, ?DateTime $time): ?string
    {
        if ($time === null) {
            return null;
        }
        return $calendarInvitation->isAllDay ? $time->format('Y-m-d') : $time->format(DateTime::ATOM);
    }

    /** A text written by others as the block keeps it: one line, unsafe characters escaped, cut; blank = none */
    public static function escapeForeignText(?string $text): ?string
    {
        $singleLineText = trim(preg_replace('/\s+/u', ' ', (string)$text) ?? '');
        if ($singleLineText === '') {
            return null;
        }
        return UnsafeNameCharacters::escapeUnsafeNameCharacters(mb_substr($singleLineText, 0, self::MAX_TEXT_CHARACTERS));
    }

    /** @return string[] The event ids of the invitations, in order, as the block carries them */
    public function getInvitationEventIds(): array
    {
        return array_values(array_map('strval', array_column($this->invitations, 'eventId')));
    }

    /** The sentence the component sends for an answer. */
    public function buildAnswerSentence(string $eventId, string $responseStatus): string
    {
        return sprintf(self::ANSWERED_SENTENCE, $eventId, $responseStatus);
    }

    /** A widget click whose sentence answers one of THIS widget's invitations. */
    public function isReactionToThisWidget(ConversationWidgetReaction $conversationWidgetReaction): bool
    {
        return $this->readAnswer($conversationWidgetReaction) !== null;
    }

    /** The answer a click sentence carries, when it names one of this widget's invitations; null otherwise. */
    public function readAnswer(ConversationWidgetReaction $conversationWidgetReaction): ?CalendarInvitationAnswerPick
    {
        if (!$conversationWidgetReaction->isWidgetClickSignal()) {
            return null;
        }
        if (preg_match(self::ANSWERED_SENTENCE_PATTERN, trim($conversationWidgetReaction->text), $sentenceMatch) !== 1) {
            return null;
        }
        foreach ($this->invitations as $invitation) {
            if ((string)($invitation['eventId'] ?? '') !== $sentenceMatch[1]) {
                continue;
            }
            $invitationAnswerPick = new CalendarInvitationAnswerPick();
            $invitationAnswerPick->eventId = $sentenceMatch[1];
            $invitationAnswerPick->calendarId = (string)($invitation['calendarId'] ?? 'primary');
            $invitationAnswerPick->responseStatus = $sentenceMatch[2];
            $invitationAnswerPick->isRecurring = (bool)($invitation['isRecurring'] ?? false);
            $invitationAnswerPick->reactionIndexInConversation = $conversationWidgetReaction->indexInConversation;
            return $invitationAnswerPick;
        }
        return null;
    }

    /** A decline is one of the three answers, never a dismissal of the widget. */
    public function isDeclined(ConversationWidgetReaction $conversationWidgetReaction): bool
    {
        return false;
    }

    protected function getSnapshotFields(): array
    {
        return [
            'fromTime' => $this->fromTime,
            'toTime' => $this->toTime,
            'timeZone' => $this->timeZone,
            'invitations' => array_values(array_slice($this->invitations, 0, self::MAX_INVITATIONS)),
            'hasMore' => $this->hasMore,
        ];
    }
}
