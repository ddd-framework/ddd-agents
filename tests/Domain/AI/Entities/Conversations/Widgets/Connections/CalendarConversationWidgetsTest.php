<?php

declare(strict_types=1);

namespace DDD\Tests\Agents\Domain\AI\Entities\Conversations\Widgets\Connections;

use DDD\Domain\AI\Entities\Connections\Adapters\AgentConnectionBusyPeriod;
use DDD\Domain\AI\Entities\Connections\Adapters\AgentConnectionBusyPeriods;
use DDD\Domain\AI\Entities\Connections\Adapters\AgentConnectionCalendar;
use DDD\Domain\AI\Entities\Connections\Adapters\AgentConnectionCalendarAttendee;
use DDD\Domain\AI\Entities\Connections\Adapters\AgentConnectionCalendarAttendees;
use DDD\Domain\AI\Entities\Connections\Adapters\AgentConnectionCalendarEvent;
use DDD\Domain\AI\Entities\Connections\Adapters\AgentConnectionCalendarFreeSlotQuery;
use DDD\Domain\AI\Entities\Connections\AgentConnection;
use DDD\Domain\AI\Entities\Conversations\Messages\AIConversationMessage;
use DDD\Domain\AI\Entities\Conversations\Widgets\AnswerableConversationWidget;
use DDD\Domain\AI\Entities\Conversations\Widgets\CalendarAgendaConversationWidget;
use DDD\Domain\AI\Entities\Conversations\Widgets\CalendarEventProposalConversationWidget;
use DDD\Domain\AI\Entities\Conversations\Widgets\CalendarFreeSlotsConversationWidget;
use DDD\Domain\AI\Entities\Conversations\Widgets\ConversationWidget;
use DDD\Domain\AI\Entities\Conversations\Widgets\ConversationWidgetReaction;
use DDD\Domain\AI\Entities\Conversations\Widgets\WidgetBlocks;
use DDD\Infrastructure\Base\DateTime\DateTime;
use DDD\Tests\Agents\Domain\AI\Entities\Conversations\Widgets\ConversationWidgetTestRows;
use DDD\Tests\Agents\Support\UnitTestCase;

/**
 * The calendar widgets: the backend half of
 * `web/src/widgets/CalendarFreeSlotsConversationWidget/calendar-free-slots-widget-contract.json` (every example sentence
 * is read as the slot the fixture says and is the one the class builds; a slot the widget did not offer, or the same
 * words typed, is no answer), the agenda's caps and fields, and the event proposal of each change kind.
 */
class CalendarConversationWidgetsTest extends UnitTestCase
{
    use ConversationWidgetTestRows;

    /** @return array<string, mixed> */
    protected static function readContract(): array
    {
        return json_decode((string)file_get_contents(dirname(__DIR__, 7) . '/web/src/widgets/CalendarFreeSlotsConversationWidget/calendar-free-slots-widget-contract.json'), true, 512, JSON_THROW_ON_ERROR);
    }

    protected static function buildFreeSlotsOfBlock(string $exampleBlock): CalendarFreeSlotsConversationWidget
    {
        $widgetBlock = WidgetBlocks::fromMarkdown($exampleBlock)->findFirstBlockOfTypes(CalendarFreeSlotsConversationWidget::WIDGET_TYPE);
        self::assertNotNull($widgetBlock);
        return CalendarFreeSlotsConversationWidget::fromWidgetBlock($widgetBlock);
    }

    public function testEveryContractSentenceIsReadAsTheSlotTheFixtureSays(): void
    {
        $contract = self::readContract();
        self::assertSame(CalendarFreeSlotsConversationWidget::WIDGET_TYPE, $contract['wireName']);
        self::assertInstanceOf(AnswerableConversationWidget::class, new CalendarFreeSlotsConversationWidget());
        foreach ($contract['exampleReactions'] as $reactionNumber => $exampleReaction) {
            $calendarFreeSlots = self::buildFreeSlotsOfBlock($contract['exampleBlocks'][$exampleReaction['exampleBlock']]);
            $conversationWidgetReaction = ConversationWidgetReaction::fromMessage(
                self::buildSignalRow(10 + $reactionNumber, AIConversationMessage::SIGNAL_SOURCE_FRONTEND_WIDGET_CLICK, $exampleReaction['text'])
            );
            self::assertNotNull($conversationWidgetReaction);
            self::assertTrue($calendarFreeSlots->isReactionToThisWidget($conversationWidgetReaction), $exampleReaction['text']);
            $calendarSlotPick = $calendarFreeSlots->readAnswer($conversationWidgetReaction);
            self::assertNotNull($calendarSlotPick);
            self::assertSame([$exampleReaction['slotStartsAt'], $exampleReaction['slotEndsAt']], [$calendarSlotPick->startsAt, $calendarSlotPick->endsAt]);
            self::assertFalse($calendarFreeSlots->isDeclined($conversationWidgetReaction));
            self::assertSame($exampleReaction['text'], $calendarFreeSlots->buildPickSentence($exampleReaction['slotStartsAt']));
        }
    }

    public function testASlotTheWidgetDidNotOfferOrTypedWordsAreNoAnswer(): void
    {
        $contract = self::readContract();
        foreach ($contract['foreignReactions'] as $foreignReaction) {
            $calendarFreeSlots = self::buildFreeSlotsOfBlock($contract['exampleBlocks'][$foreignReaction['exampleBlock']]);
            $conversationWidgetReaction = ConversationWidgetReaction::fromMessage(
                self::buildSignalRow(30, AIConversationMessage::SIGNAL_SOURCE_FRONTEND_WIDGET_CLICK, $foreignReaction['text'])
            );
            self::assertNotNull($conversationWidgetReaction);
            self::assertFalse($calendarFreeSlots->isReactionToThisWidget($conversationWidgetReaction), $foreignReaction['why']);
            self::assertNull($calendarFreeSlots->readAnswer($conversationWidgetReaction));
        }
        $calendarFreeSlots = self::buildFreeSlotsOfBlock($contract['exampleBlocks'][0]);
        $typedReaction = ConversationWidgetReaction::fromMessage(self::buildOwnerTextRow(31, $contract['exampleReactions'][0]['text']));
        self::assertNotNull($typedReaction);
        self::assertFalse($calendarFreeSlots->isReactionToThisWidget($typedReaction), 'only the widget click counts, not the same words typed');
    }

    public function testTheFreeSlotsBlockCarriesTheQueryTheBusyPeriodsAndTheSlotsWithinTheirCaps(): void
    {
        $freeSlotQuery = AgentConnectionCalendarFreeSlotQuery::newInstance();
        $freeSlotQuery->fromTime = DateTime::fromString('2026-12-08T00:00:00+01:00');
        $freeSlotQuery->toTime = DateTime::fromString('2026-12-09T00:00:00+01:00');
        $freeSlotQuery->durationMinutes = 30;
        $freeSlotQuery->timeZone = 'Europe/Berlin';
        $calendarFreeSlots = CalendarFreeSlotsConversationWidget::forQuery($freeSlotQuery)->applyConnection(self::buildConnection())->stampReadAt();
        self::assertTrue($calendarFreeSlots->addCalendarConsidered('Anna'));
        self::assertFalse($calendarFreeSlots->addCalendarConsidered('Anna'), 'named once');
        $busyPeriods = new AgentConnectionBusyPeriods();
        for ($hour = 0; $hour < CalendarFreeSlotsConversationWidget::MAX_BUSY_PERIODS + 5; $hour++) {
            $busyPeriod = new AgentConnectionBusyPeriod();
            $busyPeriod->calendarId = 'primary';
            $busyPeriod->startsAt = DateTime::fromTimestamp(1_796_000_000 + $hour * 7200);
            $busyPeriod->endsAt = DateTime::fromTimestamp(1_796_000_000 + $hour * 7200 + 1800);
            $busyPeriods->add($busyPeriod);
        }
        $calendarFreeSlots->addBusyPeriods($busyPeriods);

        $fields = self::readFields($calendarFreeSlots);
        self::assertSame(
            ['type', 'connectionId', 'connection', 'connectionAddress', 'provider', 'fromTime', 'toTime', 'durationMinutes', 'timeZone', 'dayStartTime', 'dayEndTime', 'calendarsConsidered', 'busyPeriods', 'slots', 'readAt'],
            array_keys($fields)
        );
        self::assertCount(CalendarFreeSlotsConversationWidget::MAX_BUSY_PERIODS, $fields['busyPeriods']);
        self::assertSame([30, '08:00', '18:00', 'Europe/Berlin', ['Anna']], [$fields['durationMinutes'], $fields['dayStartTime'], $fields['dayEndTime'], $fields['timeZone'], $fields['calendarsConsidered']]);
        self::assertSame([true], array_values(array_unique(array_column($fields['busyPeriods'], 'isOwn'))), 'the own side by default');
        self::assertTrue(CalendarFreeSlotsConversationWidget::AWAITS_OWNER_INPUT);
        self::assertTrue(CalendarFreeSlotsConversationWidget::IS_WRITTEN_BY_TOOLS_ONLY);
    }

    public function testTheFreeSlotsBlockKeepsColleaguesApartAndNamesUnreadableCalendars(): void
    {
        $freeSlotQuery = AgentConnectionCalendarFreeSlotQuery::newInstance();
        $freeSlotQuery->durationMinutes = 60;
        $calendarFreeSlots = CalendarFreeSlotsConversationWidget::forQuery($freeSlotQuery);
        $calendarFreeSlots->addCalendarConsidered('Anna');
        $calendarFreeSlots->addCalendarConsidered('sophie@example.com', false);
        $calendarFreeSlots->addUnreadableCalendar('max@example.org');
        $calendarFreeSlots->addUnreadableCalendar('max@example.org');
        $colleagueBusy = new AgentConnectionBusyPeriods();
        $busyPeriod = new AgentConnectionBusyPeriod();
        $busyPeriod->startsAt = DateTime::fromString('2026-12-08T10:00:00+01:00');
        $busyPeriod->endsAt = DateTime::fromString('2026-12-08T11:00:00+01:00');
        $colleagueBusy->add($busyPeriod);
        $calendarFreeSlots->addBusyPeriods($colleagueBusy, false);

        $fields = self::readFields($calendarFreeSlots);
        self::assertSame(['Anna', 'sophie@example.com'], $fields['calendarsConsidered']);
        self::assertSame(['sophie@example.com'], $fields['otherCalendars']);
        self::assertSame(['max@example.org'], $fields['unreadableCalendars']);
        self::assertSame([['startsAt' => '2026-12-08T09:00:00+00:00', 'endsAt' => '2026-12-08T10:00:00+00:00', 'isOwn' => false]], $fields['busyPeriods']);

        $ownOnly = self::readFields(CalendarFreeSlotsConversationWidget::forQuery($freeSlotQuery));
        self::assertArrayNotHasKey('otherCalendars', $ownOnly);
        self::assertArrayNotHasKey('unreadableCalendars', $ownOnly);
    }

    public function testTheAgendaNamesItsCalendarsOnceAndStopsAtItsCap(): void
    {
        $calendarAgenda = CalendarAgendaConversationWidget::forRange(DateTime::fromString('2026-12-07T00:00:00+01:00'), DateTime::fromString('2026-12-14T00:00:00+01:00'), 'Europe/Berlin')
            ->applyConnection(self::buildConnection())
            ->stampReadAt();
        $ownCalendar = AgentConnectionCalendar::newInstance();
        $ownCalendar->calendarId = 'primary';
        $ownCalendar->name = 'Anna';
        $ownCalendar->color = '#4285f4';
        self::assertTrue($calendarAgenda->addCalendar($ownCalendar));
        self::assertFalse($calendarAgenda->addCalendar($ownCalendar));

        $syncEvent = self::buildEvent('ev-1', 'Weekly sync <b>agenda</b>');
        $syncEvent->conferenceLink = 'https://meet.google.com/abc-defg-hij';
        $syncEvent->webLink = 'https://www.google.com/calendar/event?eid=ev1';
        self::assertTrue($calendarAgenda->addEvent($syncEvent));
        for ($eventNumber = 2; $eventNumber <= CalendarAgendaConversationWidget::MAX_EVENTS; $eventNumber++) {
            $calendarAgenda->addEvent(self::buildEvent('ev-' . $eventNumber, 'Event ' . $eventNumber));
        }
        self::assertFalse($calendarAgenda->hasMore);
        self::assertFalse($calendarAgenda->addEvent(self::buildEvent('ev-too-many', 'One too many')));
        self::assertTrue($calendarAgenda->hasMore);

        $fields = self::readFields($calendarAgenda);
        self::assertSame(['type', 'connectionId', 'connection', 'connectionAddress', 'provider', 'fromTime', 'toTime', 'timeZone', 'calendars', 'events', 'hasMore', 'readAt'], array_keys($fields));
        self::assertSame([['calendarId' => 'primary', 'name' => 'Anna', 'color' => '#4285f4']], $fields['calendars']);
        self::assertCount(CalendarAgendaConversationWidget::MAX_EVENTS, $fields['events']);
        self::assertSame(
            [
                'eventId' => 'ev-1', 'calendarId' => 'primary', 'title' => 'Weekly sync <b>agenda</b>',
                'startsAt' => '2026-12-10T09:00:00+00:00', 'endsAt' => '2026-12-10T10:00:00+00:00', 'isAllDay' => false,
                'attendeeCount' => 2, 'selfResponseStatus' => 'accepted',
                'conferenceLink' => 'https://meet.google.com/abc-defg-hij', 'webLink' => 'https://www.google.com/calendar/event?eid=ev1',
            ],
            $fields['events'][0],
            'the title stays as the provider wrote it: the web shows it as plain text'
        );
        self::assertTrue(CalendarAgendaConversationWidget::IS_WRITTEN_BY_TOOLS_ONLY);
    }

    public function testAnAllDayEventCarriesDates(): void
    {
        $offsiteEvent = self::buildEvent('ev-3', 'Offsite');
        $offsiteEvent->isAllDay = true;
        $offsiteEvent->startsAt = DateTime::fromString('2026-12-11T00:00:00+00:00');
        $offsiteEvent->endsAt = DateTime::fromString('2026-12-12T00:00:00+00:00');
        self::assertSame(['2026-12-11', '2026-12-12'], [
            CalendarAgendaConversationWidget::formatEventTime($offsiteEvent, $offsiteEvent->startsAt),
            CalendarAgendaConversationWidget::formatEventTime($offsiteEvent, $offsiteEvent->endsAt),
        ]);
        self::assertNull(CalendarAgendaConversationWidget::formatEventTime($offsiteEvent, null));
    }

    public function testTheProposalOfEachChangeKind(): void
    {
        self::assertSame(['CREATE', 'UPDATE', 'DELETE'], CalendarEventProposalConversationWidget::CHANGE_KINDS);

        $newEvent = self::buildEvent('', 'Kick-off');
        $newEvent->attendeeDetails = null;
        $newEvent->attendees = ['sophie@example.com'];
        $newEvent->description = str_repeat('x', CalendarEventProposalConversationWidget::MAX_DESCRIPTION_CHARACTERS + 50);
        $createFields = self::readFields(CalendarEventProposalConversationWidget::forEvent(CalendarEventProposalConversationWidget::CHANGE_CREATE, $newEvent)->applyConnection(self::buildConnection())->withCalendarName('Anna'));
        self::assertSame(['CREATE', 'Anna', 'Work calendar', 'GOOGLE'], [$createFields['changeKind'], $createFields['calendarName'], $createFields['connection'], $createFields['provider']]);
        self::assertArrayNotHasKey('eventId', $createFields);
        self::assertArrayNotHasKey('before', $createFields);
        self::assertSame([['address' => 'sophie@example.com', 'isNew' => true, 'isExternal' => false]], $createFields['attendees'], 'the account\'s own domain is internal');
        self::assertSame(CalendarEventProposalConversationWidget::MAX_DESCRIPTION_CHARACTERS, mb_strlen($createFields['description']));

        $eventBefore = self::buildEvent('ev-1', 'Weekly sync');
        $changedEvent = clone $eventBefore;
        $changedEvent->location = 'Room 5';
        $changedEvent->attendees = ['anna@example.com', 'sophie@example.com', 'max@example.org'];
        $updateProposal = CalendarEventProposalConversationWidget::forEvent(CalendarEventProposalConversationWidget::CHANGE_UPDATE, $changedEvent, $eventBefore, ['location', 'attendees']);
        $updateFields = self::readFields($updateProposal->stampReadAt());
        self::assertSame(['location', 'attendees'], $updateFields['changedFields']);
        self::assertSame(['sophie@example.com', 'max@example.org'], array_column($updateFields['attendees'], 'address'), 'the connected account itself is never listed');
        self::assertSame([false, true], array_column($updateFields['attendees'], 'isNew'));
        self::assertSame('Weekly sync', $updateFields['before']['title']);
        self::assertArrayNotHasKey('location', $updateFields['before'], 'the event had no place');
        self::assertSame('Room 5', $updateFields['location']);

        $cancelFields = self::readFields(CalendarEventProposalConversationWidget::forEvent(CalendarEventProposalConversationWidget::CHANGE_DELETE, $eventBefore));
        self::assertSame(['DELETE', 'Weekly sync', '2026-12-10T09:00:00+00:00'], [$cancelFields['changeKind'], $cancelFields['before']['title'], $cancelFields['before']['startsAt']], 'a cancel shows the event as it is');
        self::assertArrayNotHasKey('changedFields', $cancelFields);
        self::assertSame([false], array_column($cancelFields['attendees'], 'isNew'));
        self::assertTrue((new CalendarEventProposalConversationWidget())->bindToStep(4, 'hash')->isBound());
    }

    public function testAttendeesOutsideTheAccountsDomainAreMarkedExternal(): void
    {
        $calendarEvent = self::buildEvent('', 'Tasting');
        $calendarEvent->attendeeDetails = null;
        $calendarEvent->attendees = ['lena@example.org', 'sophie@example.com', 'max@team.example.com'];

        $companyFields = self::readFields(CalendarEventProposalConversationWidget::forEvent(CalendarEventProposalConversationWidget::CHANGE_CREATE, $calendarEvent)->markExternalAttendees('Anna@Example.com'));
        self::assertSame([true, false, false], array_column($companyFields['attendees'], 'isExternal'), 'another domain is external, the own domain and its subdomains are not');

        $personalFields = self::readFields(CalendarEventProposalConversationWidget::forEvent(CalendarEventProposalConversationWidget::CHANGE_CREATE, $calendarEvent)->markExternalAttendees('anna.weber@gmail.com'));
        self::assertSame([true, true, true], array_column($personalFields['attendees'], 'isExternal'), 'a personal account has no organisation: everyone else is external');

        $unknownFields = self::readFields(CalendarEventProposalConversationWidget::forEvent(CalendarEventProposalConversationWidget::CHANGE_CREATE, $calendarEvent)->markExternalAttendees(null));
        self::assertSame([], array_column($unknownFields['attendees'], 'isExternal'), 'without the account\'s address nothing is marked');
    }

    public function testTheProposalNamesWhatItsTimeOverlaps(): void
    {
        $eventProposal = CalendarEventProposalConversationWidget::forEvent(CalendarEventProposalConversationWidget::CHANGE_CREATE, self::buildEvent('', 'Tasting'));
        $eventProposal->addConflict('Flour delivery', '2026-12-15T10:30:00+01:00', '2026-12-15T11:00:00+01:00');
        $eventProposal->addConflict(null, '2026-12-15T10:00:00+01:00', '2026-12-15T10:15:00+01:00');
        for ($conflictIndex = 0; $conflictIndex < CalendarEventProposalConversationWidget::MAX_CONFLICTS; ++$conflictIndex) {
            $eventProposal->addConflict('More', '2026-12-15T10:00:00+01:00', '2026-12-15T10:15:00+01:00');
        }
        $proposalFields = self::readFields($eventProposal);
        self::assertCount(CalendarEventProposalConversationWidget::MAX_CONFLICTS, $proposalFields['conflicts']);
        self::assertSame(['title' => 'Flour delivery', 'startsAt' => '2026-12-15T10:30:00+01:00', 'endsAt' => '2026-12-15T11:00:00+01:00'], $proposalFields['conflicts'][0]);
        self::assertSame(['startsAt' => '2026-12-15T10:00:00+01:00', 'endsAt' => '2026-12-15T10:15:00+01:00'], $proposalFields['conflicts'][1], 'a busy time without a title to show');
        self::assertArrayNotHasKey('conflicts', self::readFields(CalendarEventProposalConversationWidget::forEvent(CalendarEventProposalConversationWidget::CHANGE_CREATE, self::buildEvent('', 'Free'))));
    }

    protected static function buildConnection(): AgentConnection
    {
        $agentConnection = AgentConnection::newInstance();
        $agentConnection->id = 31;
        $agentConnection->displayName = 'Work calendar';
        $agentConnection->externalAddress = 'anna@example.com';
        $agentConnection->provider = 'GOOGLE';
        $agentConnection->status = AgentConnection::STATUS_CONNECTED;
        return $agentConnection;
    }

    protected static function buildEvent(string $eventId, string $title): AgentConnectionCalendarEvent
    {
        $calendarEvent = AgentConnectionCalendarEvent::newInstance();
        $calendarEvent->eventId = $eventId;
        $calendarEvent->calendarId = 'primary';
        $calendarEvent->title = $title;
        $calendarEvent->startsAt = DateTime::fromString('2026-12-10T10:00:00+01:00');
        $calendarEvent->endsAt = DateTime::fromString('2026-12-10T11:00:00+01:00');
        $calendarEvent->attendees = ['anna@example.com', 'sophie@example.com'];
        $attendeeDetails = new AgentConnectionCalendarAttendees();
        $selfAttendee = AgentConnectionCalendarAttendee::of('anna@example.com', 'Anna', AgentConnectionCalendarAttendee::RESPONSE_ACCEPTED);
        $selfAttendee->isSelf = true;
        $otherAttendee = AgentConnectionCalendarAttendee::of('sophie@example.com', 'Sophie Martin', AgentConnectionCalendarAttendee::RESPONSE_NEEDS_ACTION);
        $attendeeDetails->add($selfAttendee, $otherAttendee);
        $calendarEvent->attendeeDetails = $attendeeDetails;
        return $calendarEvent;
    }

    /** @return array<string, mixed> */
    protected static function readFields(ConversationWidget $conversationWidget): array
    {
        $widgetBlock = WidgetBlocks::fromMarkdown($conversationWidget->buildWidgetBlock())->findFirstBlockOfTypes($conversationWidget::WIDGET_TYPE);
        self::assertNotNull($widgetBlock);
        return $widgetBlock->getFieldsAsArray();
    }
}
