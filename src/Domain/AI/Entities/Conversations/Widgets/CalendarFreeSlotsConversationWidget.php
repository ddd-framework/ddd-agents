<?php

declare(strict_types=1);

namespace DDD\Domain\AI\Entities\Conversations\Widgets;

use DDD\Domain\AI\Entities\Connections\Adapters\AgentConnectionBusyPeriods;
use DDD\Domain\AI\Entities\Connections\Adapters\AgentConnectionCalendarFreeSlotQuery;
use DDD\Domain\AI\Entities\Connections\Adapters\AgentConnectionCalendarFreeSlots;
use DDD\Infrastructure\Base\DateTime\DateTime;

/**
 * Free times of a length across the calendars considered (the owner's and colleagues' free/busy), computed by
 * `findFreeSlots` of `agent.connections.calendar` (never by the model): per day a timeline of the busy periods (the
 * owner's own calendars apart from colleagues') and the free slots as pills the owner picks one of. A calendar whose
 * free/busy could not be read is named: the slots do not consider it. A snapshot with its "as of" time, written by the tool only, once per
 * owner message and range, in an attended run.
 *
 * The pick arrives as a FRONTEND_WIDGET_CLICK signal naming the wire name and the slot's start exactly as the block
 * carries it ({@see PICKED_SENTENCE}); it is no approval of an event: the agent proposes the event for that slot next.
 * The sentence is a stored contract pinned by `calendar-free-slots-widget-contract.json`; never reword it.
 */
class CalendarFreeSlotsConversationWidget extends ConnectionSnapshotConversationWidget implements AnswerableConversationWidget
{
    public const string WIDGET_TYPE = 'CalendarFreeSlots';

    public const bool AWAITS_OWNER_INPUT = true;

    public const string OWNER_CONTROL = 'pick one free slot';

    public const string SUMMARY = 'Free times of a given length across the owner\'s and colleagues\' calendars, per day with the busy periods; the owner picks one slot.';

    public const string WHEN_TO_USE = 'Written by findFreeSlots only, never by the model. The pick arrives as a signal naming the slot, e.g. `User picked the free slot 2026-12-08T13:00:00+01:00 on the CalendarFreeSlots widget.`: propose the event for that slot with createCalendarEvent.';

    /** @var int The most slots one widget offers */
    public const int MAX_SLOTS = AgentConnectionCalendarFreeSlotQuery::MAX_SLOTS;

    /** @var int The most busy periods one widget draws */
    public const int MAX_BUSY_PERIODS = 60;

    /** @var int The most calendars one widget names */
    public const int MAX_CALENDARS = 20;

    /** @var string The owner's pick (`%s` = the slot's start as the block carries it). A stored contract. */
    public const string PICKED_SENTENCE = 'User picked the free slot %s on the CalendarFreeSlots widget.';

    /** @var string The sentence: group 1 the slot's start */
    public const string PICKED_SENTENCE_PATTERN = '/^User picked the free slot (\S+) on the CalendarFreeSlots widget\.$/';

    /** @var string|null The start of the range searched (ISO 8601 with offset) */
    public ?string $fromTime = null;

    /** @var string|null The end of the range searched (ISO 8601 with offset) */
    public ?string $toTime = null;

    /** @var int|null The length of a slot in minutes */
    public ?int $durationMinutes = null;

    /** @var string|null The time zone of the day window and the slots */
    public ?string $timeZone = null;

    /** @var string|null The day window's start (`HH:MM`) */
    public ?string $dayStartTime = null;

    /** @var string|null The day window's end (`HH:MM`) */
    public ?string $dayEndTime = null;

    /** @var string[] The calendars considered, by name (a colleague by address), at most {@see MAX_CALENDARS} */
    public array $calendarsConsidered = [];

    /** @var string[] Of the calendars considered, the ones that are not the account's own (colleagues), by name */
    public array $otherCalendars = [];

    /** @var string[] The calendars asked for whose free/busy could not be read, by name: the slots do not consider them */
    public array $unreadableCalendars = [];

    /**
     * @var array[] The busy periods, merged per side, each `{startsAt, endsAt, isOwn}` (`isOwn`: the account's own
     * calendars; false: colleagues'), at most {@see MAX_BUSY_PERIODS}
     */
    public array $busyPeriods = [];

    /**
     * @var array[] The free slots, earliest first, each `{startsAt, endsAt, isRecommended?}`, at most {@see MAX_SLOTS};
     *     the earliest carries `isRecommended` (the web outlines it as the suggestion)
     */
    public array $slots = [];

    /** The widget of a query; the calendars, busy periods and slots are added with the adders. */
    public static function forQuery(AgentConnectionCalendarFreeSlotQuery $freeSlotQuery): static
    {
        $calendarFreeSlotsWidget = new static();
        $calendarFreeSlotsWidget->fromTime = $freeSlotQuery->fromTime?->format(DateTime::ATOM);
        $calendarFreeSlotsWidget->toTime = $freeSlotQuery->toTime?->format(DateTime::ATOM);
        $calendarFreeSlotsWidget->durationMinutes = $freeSlotQuery->durationMinutes;
        $calendarFreeSlotsWidget->timeZone = $freeSlotQuery->timeZone;
        $calendarFreeSlotsWidget->dayStartTime = $freeSlotQuery->dayStartTime;
        $calendarFreeSlotsWidget->dayEndTime = $freeSlotQuery->dayEndTime;
        return $calendarFreeSlotsWidget;
    }

    /**
     * Names one calendar considered (`$isOwn` false: a colleague's); a name already named or one past the cap is left
     * out.
     */
    public function addCalendarConsidered(string $calendarName, bool $isOwn = true): bool
    {
        $calendarName = trim($calendarName);
        if ($calendarName === '' || count($this->calendarsConsidered) >= self::MAX_CALENDARS || in_array($calendarName, $this->calendarsConsidered, true)) {
            return false;
        }
        $this->calendarsConsidered[] = $calendarName;
        if (!$isOwn) {
            $this->otherCalendars[] = $calendarName;
        }
        return true;
    }

    /** Names a calendar whose free/busy could not be read (once, up to the cap). */
    public function addUnreadableCalendar(string $calendarName): void
    {
        $calendarName = trim($calendarName);
        if ($calendarName !== '' && count($this->unreadableCalendars) < self::MAX_CALENDARS && !in_array($calendarName, $this->unreadableCalendars, true)) {
            $this->unreadableCalendars[] = $calendarName;
        }
    }

    /**
     * Adds the busy periods of one side (merged ones: the widget draws them as they are; `$isOwn` false: colleagues'),
     * up to the cap.
     */
    public function addBusyPeriods(AgentConnectionBusyPeriods $busyPeriods, bool $isOwn = true): void
    {
        foreach ($busyPeriods->getElements() as $busyPeriod) {
            if (count($this->busyPeriods) >= self::MAX_BUSY_PERIODS) {
                return;
            }
            if ($busyPeriod->startsAt === null || $busyPeriod->endsAt === null) {
                continue;
            }
            $this->busyPeriods[] = ['startsAt' => $busyPeriod->startsAt->format(DateTime::ATOM), 'endsAt' => $busyPeriod->endsAt->format(DateTime::ATOM), 'isOwn' => $isOwn];
        }
    }

    /** Adds the free slots, up to the cap; the earliest slot of the widget is the recommended one. */
    public function addSlots(AgentConnectionCalendarFreeSlots $freeSlots): void
    {
        foreach ($freeSlots->getElements() as $freeSlot) {
            if (count($this->slots) >= self::MAX_SLOTS) {
                return;
            }
            if ($freeSlot->startsAt === null || $freeSlot->endsAt === null) {
                continue;
            }
            $slot = ['startsAt' => $freeSlot->startsAt->format(DateTime::ATOM), 'endsAt' => $freeSlot->endsAt->format(DateTime::ATOM)];
            if ($this->slots === []) {
                $slot['isRecommended'] = true;
            }
            $this->slots[] = $slot;
        }
    }

    /** @return string[] The starts of the slots, in order, as the block carries them */
    public function getSlotStarts(): array
    {
        return array_values(array_map('strval', array_column($this->slots, 'startsAt')));
    }

    /** The sentence the component sends for a pick. */
    public function buildPickSentence(string $slotStartsAt): string
    {
        return sprintf(self::PICKED_SENTENCE, $slotStartsAt);
    }

    /** A widget click whose sentence picks one of THIS widget's slots. */
    public function isReactionToThisWidget(ConversationWidgetReaction $conversationWidgetReaction): bool
    {
        return $this->readAnswer($conversationWidgetReaction) !== null;
    }

    /** The pick a click sentence carries, when it names one of this widget's slots; null otherwise. */
    public function readAnswer(ConversationWidgetReaction $conversationWidgetReaction): ?CalendarSlotPick
    {
        if (!$conversationWidgetReaction->isWidgetClickSignal()) {
            return null;
        }
        if (preg_match(self::PICKED_SENTENCE_PATTERN, trim($conversationWidgetReaction->text), $sentenceMatch) !== 1) {
            return null;
        }
        foreach ($this->slots as $slot) {
            if ((string)($slot['startsAt'] ?? '') !== $sentenceMatch[1]) {
                continue;
            }
            $calendarSlotPick = new CalendarSlotPick();
            $calendarSlotPick->startsAt = $sentenceMatch[1];
            $calendarSlotPick->endsAt = isset($slot['endsAt']) ? (string)$slot['endsAt'] : null;
            $calendarSlotPick->reactionIndexInConversation = $conversationWidgetReaction->indexInConversation;
            return $calendarSlotPick;
        }
        return null;
    }

    /** The widget has no decline: the owner names another time in words instead. */
    public function isDeclined(ConversationWidgetReaction $conversationWidgetReaction): bool
    {
        return false;
    }

    protected function getSnapshotFields(): array
    {
        return [
            'fromTime' => $this->fromTime,
            'toTime' => $this->toTime,
            'durationMinutes' => $this->durationMinutes,
            'timeZone' => $this->timeZone,
            'dayStartTime' => $this->dayStartTime,
            'dayEndTime' => $this->dayEndTime,
            'calendarsConsidered' => array_values(array_slice($this->calendarsConsidered, 0, self::MAX_CALENDARS)),
            'otherCalendars' => $this->otherCalendars !== [] ? array_values($this->otherCalendars) : null,
            'unreadableCalendars' => $this->unreadableCalendars !== [] ? array_values($this->unreadableCalendars) : null,
            'busyPeriods' => array_values(array_slice($this->busyPeriods, 0, self::MAX_BUSY_PERIODS)),
            'slots' => array_values(array_slice($this->slots, 0, self::MAX_SLOTS)),
        ];
    }
}
