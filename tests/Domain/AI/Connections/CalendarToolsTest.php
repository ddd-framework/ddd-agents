<?php

declare(strict_types=1);

namespace DDD\Tests\Agents\Domain\AI\Connections;

use DDD\Domain\AI\Entities\Conversations\Messages\AIConversationMessages;
use DDD\Domain\AI\Entities\Connections\AgentConnectionPermission;
use DDD\Domain\AI\Entities\Conversations\Agent\AgentToolCallProvenance;
use DDD\Domain\AI\Entities\Conversations\Agent\Decisions\OwnerConsent\OwnerConsentRequest;
use DDD\Domain\AI\Entities\Conversations\StepConfirmations\AgentStepConfirmation;
use DDD\Domain\AI\Entities\Conversations\Widgets\CalendarAgendaConversationWidget;
use DDD\Domain\AI\Entities\Conversations\Widgets\CalendarEventProposalConversationWidget;
use DDD\Domain\AI\Entities\Conversations\Widgets\CalendarFreeSlotsConversationWidget;
use DDD\Domain\AI\Entities\Conversations\Widgets\ConversationWidget;
use DDD\Domain\AI\Entities\Conversations\Widgets\WidgetBlocks;
use DDD\Domain\AI\Entities\MCPPackages\MCPToolContentTrust;
use DDD\Domain\AI\Entities\MCPPackages\ToolResultUntrustedSegments;
use DDD\Domain\AI\Exceptions\Connections\AgentConnectionApprovalPendingException;
use DDD\Domain\AI\Exceptions\Connections\AgentConnectionRefusedException;
use DDD\Domain\AI\Services\Connections\Adapters\CalendarAgentConnectionAdapter;
use DDD\Domain\AI\Services\Connections\Adapters\Fake\FakeAgentConnectionAdapter;
use DDD\Domain\AI\Services\Connections\AgentConnectionOperation;
use DDD\Domain\AI\Services\Conversations\Agent\AgentStepConfirmationsService;
use DDD\Infrastructure\Base\DateTime\DateTime;
use DDD\Presentation\Mcp\Client\Connections\AgentConnectionsCalendarMCPPackage;
use DDD\Presentation\Mcp\Client\Connections\Dtos\AgentConnectionCalendarAgendaRequestDto;
use DDD\Presentation\Mcp\Client\Connections\Dtos\AgentConnectionCalendarEventCancelRequestDto;
use DDD\Presentation\Mcp\Client\Connections\Dtos\AgentConnectionCalendarEventCreateRequestDto;
use DDD\Presentation\Mcp\Client\Connections\Dtos\AgentConnectionCalendarEventUpdateRequestDto;
use DDD\Presentation\Mcp\Client\Connections\Dtos\AgentConnectionCalendarFreeSlotsRequestDto;
use DDD\Presentation\Mcp\Client\Connections\Dtos\AgentConnectionCalendarRangeRequestDto;
use DDD\Tests\Agents\Support\Connections\CalendarToolsAgentConnectionOperationsService;
use DDD\Tests\Agents\Support\Connections\CalendarToolsTestMCPPackage;
use DDD\Tests\Agents\Support\UnitTestCase;
use ReflectionClass;
use ReflectionMethod;

/**
 * The calendar tools through the FAKE adapter: the agenda across calendars, the free slots to pick, the
 * change and the cancellation of an event with their typed proposal, handed to the gate and bound to the stored step or
 * the approval request; the cancellation always asks; a change made in the calendar meanwhile refuses the step.
 */
class CalendarToolsTest extends UnitTestCase
{
    protected CalendarToolsTestMCPPackage $calendarPackage;

    protected CalendarToolsAgentConnectionOperationsService $operationsService;

    protected function setUp(): void
    {
        FakeAgentConnectionAdapter::reset();
        FakeAgentConnectionAdapter::seed($this->buildWorld('e-1'));
        $this->calendarPackage = new CalendarToolsTestMCPPackage();
        $this->operationsService = $this->calendarPackage->fixtureOperationsService;
    }

    protected function tearDown(): void
    {
        FakeAgentConnectionAdapter::reset();
        parent::tearDown();
    }

    /** @return array<string, mixed> */
    protected function buildWorld(string $syncEtag): array
    {
        return [
            'calendars' => [
                ['calendarId' => 'primary', 'name' => 'Owner', 'isPrimary' => true, 'timeZone' => 'Europe/Berlin', 'accessRole' => 'owner', 'color' => '#4285f4'],
                ['calendarId' => 'team@group.calendar.google.com', 'name' => 'Team', 'timeZone' => 'Europe/Berlin', 'accessRole' => 'writer', 'color' => '#0b8043'],
                ['calendarId' => 'holidays@group.calendar.google.com', 'name' => 'Holidays', 'accessRole' => 'freeBusyReader'],
            ],
            'events' => [
                [
                    'eventId' => 'ev-1', 'calendarId' => 'primary', 'title' => 'Weekly sync', 'etag' => $syncEtag,
                    'startsAt' => '2026-12-10T10:00:00+01:00', 'endsAt' => '2026-12-10T11:00:00+01:00', 'location' => 'Room 2',
                    'attendees' => ['owner@example.com', 'sophie@example.com'],
                    'attendeeDetails' => [
                        ['address' => 'owner@example.com', 'name' => 'Owner', 'responseStatus' => 'accepted', 'isOrganizer' => true, 'isSelf' => true],
                        ['address' => 'Sophie@Example.com', 'name' => 'Sophie Martin', 'responseStatus' => 'needsAction'],
                    ],
                ],
                ['eventId' => 'ev-2', 'calendarId' => 'team@group.calendar.google.com', 'title' => 'Release review', 'etag' => 'e-2', 'startsAt' => '2026-12-09T14:00:00+01:00', 'endsAt' => '2026-12-09T15:00:00+01:00'],
                ['eventId' => 'ev-3', 'calendarId' => 'primary', 'title' => 'Offsite', 'etag' => 'e-3', 'isAllDay' => true, 'startsAt' => '2026-12-11', 'endsAt' => '2026-12-12'],
            ],
        ];
    }

    public function testTheAgendaMergesTheReadableCalendarsByStartAndIsShownOnce(): void
    {
        $agendaRequestDto = new AgentConnectionCalendarAgendaRequestDto();
        $agendaRequestDto->fromTime = DateTime::fromString('2026-12-07T00:00:00+01:00');
        $agendaRequestDto->toTime = DateTime::fromString('2026-12-14T00:00:00+01:00');
        $agendaRequestDto->title = "  This   week\n";

        $responseDto = $this->calendarPackage->listAgenda($agendaRequestDto, $this->buildProvenance());

        self::assertSame(['ev-2', 'ev-1', 'ev-3'], $this->findEventIds($responseDto->calendarEvents?->getElements() ?? []));
        self::assertSame(['primary', 'team@group.calendar.google.com'], $this->findCalendarIds($responseDto->calendars?->getElements() ?? []), 'a free/busy-only calendar has no events to list');
        self::assertSame(CalendarToolsTestMCPPackage::AGENDA_SHOWN, $responseDto->buildPlatformNoteForModel(), 'guidance in the platform note, not the screened result');

        $agendaWidgets = $this->operationsService->findAppendedWidgetsOfType(CalendarAgendaConversationWidget::class);
        self::assertCount(1, $agendaWidgets);
        $agendaFields = $this->readWidgetFields($agendaWidgets[0]);
        self::assertSame(['2026-12-06T23:00:00+00:00', '2026-12-13T23:00:00+00:00', 'Europe/Berlin'], [$agendaFields['fromTime'], $agendaFields['toTime'], $agendaFields['timeZone']], 'times in UTC; the zone the web formats them in');
        self::assertSame(['ev-2', 'ev-1', 'ev-3'], array_column($agendaFields['events'], 'eventId'));
        self::assertSame(['Owner', 'Team'], array_column($agendaFields['calendars'], 'name'));
        self::assertSame('This week', $agendaFields['title'], 'the headline in the owner\'s words, one line');
        self::assertSame('#0b8043', $agendaFields['calendars'][1]['color']);
        $syncEvent = $agendaFields['events'][1];
        self::assertSame([2, 'accepted', 'Room 2'], [$syncEvent['attendeeCount'], $syncEvent['selfResponseStatus'], $syncEvent['location']]);
        self::assertSame(['2026-12-11', '2026-12-12', true], [$agendaFields['events'][2]['startsAt'], $agendaFields['events'][2]['endsAt'], $agendaFields['events'][2]['isAllDay']], 'an all-day event is a date');
        self::assertSame(['connectionId' => 31, 'fromTime' => '2026-12-06T23:00:00+00:00', 'toTime' => '2026-12-13T23:00:00+00:00'], $this->operationsService->appendedWidgetMatchingFields[0]);
    }

    public function testAnAgendaOutsideTheReleasedCalendarsIsRefused(): void
    {
        $this->calendarPackage->fixtureAllowedCalendarIds = ['primary'];
        $agendaRequestDto = new AgentConnectionCalendarAgendaRequestDto();
        $agendaRequestDto->fromTime = DateTime::fromString('2026-12-07T00:00:00+01:00');
        $agendaRequestDto->toTime = DateTime::fromString('2026-12-14T00:00:00+01:00');

        self::assertSame(['ev-1', 'ev-3'], $this->findEventIds($this->calendarPackage->listAgenda($agendaRequestDto, $this->buildProvenance())->calendarEvents?->getElements() ?? []), 'by default only the released calendars');

        $agendaRequestDto->calendarIds = ['team@group.calendar.google.com'];
        $this->expectException(AgentConnectionRefusedException::class);
        $this->calendarPackage->listAgenda($agendaRequestDto, $this->buildProvenance());
    }

    public function testTheAgendaNamesTheCalendarsItLeavesOut(): void
    {
        $agendaRequestDto = new AgentConnectionCalendarAgendaRequestDto();
        $agendaRequestDto->fromTime = DateTime::fromString('2026-12-07T00:00:00+01:00');
        $agendaRequestDto->toTime = DateTime::fromString('2026-12-14T00:00:00+01:00');

        $this->calendarPackage->listAgenda($agendaRequestDto, $this->buildProvenance());
        $agendaFields = $this->readWidgetFields($this->operationsService->findAppendedWidgetsOfType(CalendarAgendaConversationWidget::class)[0]);
        self::assertSame([['name' => 'Holidays', 'reason' => CalendarAgendaConversationWidget::OMITTED_NO_EVENT_ACCESS]], $agendaFields['omittedCalendars'], 'a released calendar with busy times only');

        FakeAgentConnectionAdapter::reset();
        FakeAgentConnectionAdapter::seed($this->buildWorld('e-1'));
        $this->calendarPackage = new CalendarToolsTestMCPPackage();
        $this->operationsService = $this->calendarPackage->fixtureOperationsService;
        $this->calendarPackage->fixtureAllowedCalendarIds = ['primary'];
        $responseDto = $this->calendarPackage->listAgenda($agendaRequestDto, $this->buildProvenance());
        $agendaFields = $this->readWidgetFields($this->operationsService->findAppendedWidgetsOfType(CalendarAgendaConversationWidget::class)[0]);
        self::assertSame(
            [['name' => 'Team', 'reason' => CalendarAgendaConversationWidget::OMITTED_NOT_RELEASED], ['name' => 'Holidays', 'reason' => CalendarAgendaConversationWidget::OMITTED_NOT_RELEASED]],
            $agendaFields['omittedCalendars'],
            'the calendars outside the release boundary of the space'
        );
        self::assertStringContainsString('Left out (not released here or busy times only): "Team", "Holidays".', (string)$responseDto->note, 'the model knows the agenda is partial');

        $agendaRequestDto->calendarIds = ['primary'];
        FakeAgentConnectionAdapter::reset();
        FakeAgentConnectionAdapter::seed($this->buildWorld('e-1'));
        $this->calendarPackage = new CalendarToolsTestMCPPackage();
        $this->operationsService = $this->calendarPackage->fixtureOperationsService;
        $this->calendarPackage->listAgenda($agendaRequestDto, $this->buildProvenance());
        self::assertArrayNotHasKey('omittedCalendars', $this->readWidgetFields($this->operationsService->findAppendedWidgetsOfType(CalendarAgendaConversationWidget::class)[0]), 'an agenda of named calendars leaves nothing out');
    }

    public function testAnUnattendedReadWritesNoWidget(): void
    {
        $this->operationsService->isFixtureRunUnattended = true;
        $rangeRequestDto = new AgentConnectionCalendarRangeRequestDto();
        $rangeRequestDto->fromTime = DateTime::fromString('2026-12-07T00:00:00+01:00');
        $rangeRequestDto->toTime = DateTime::fromString('2026-12-14T00:00:00+01:00');

        $responseDto = $this->calendarPackage->listCalendarEvents($rangeRequestDto, $this->buildProvenance());

        self::assertSame(['ev-1', 'ev-3'], $this->findEventIds($responseDto->calendarEvents?->getElements() ?? []));
        self::assertSame([], $this->operationsService->appendedWidgets);
        self::assertNull($responseDto->note);
    }

    public function testListCalendarEventsShowsItsOneCalendarAsAnAgenda(): void
    {
        $rangeRequestDto = new AgentConnectionCalendarRangeRequestDto();
        $rangeRequestDto->calendarId = 'team@group.calendar.google.com';
        $rangeRequestDto->fromTime = DateTime::fromString('2026-12-07T00:00:00+01:00');
        $rangeRequestDto->toTime = DateTime::fromString('2026-12-14T00:00:00+01:00');

        $responseDto = $this->calendarPackage->listCalendarEvents($rangeRequestDto, $this->buildProvenance());

        self::assertSame(CalendarToolsTestMCPPackage::AGENDA_SHOWN, $responseDto->buildPlatformNoteForModel());
        $agendaFields = $this->readWidgetFields($this->operationsService->findAppendedWidgetsOfType(CalendarAgendaConversationWidget::class)[0]);
        self::assertSame(['Team'], array_column($agendaFields['calendars'], 'name'));
        self::assertSame(['ev-2'], array_column($agendaFields['events'], 'eventId'));
    }

    public function testFreeSlotsAreComputedFromTheBusyPeriodsAndOfferedToPick(): void
    {
        $freeSlotsRequestDto = new AgentConnectionCalendarFreeSlotsRequestDto();
        $freeSlotsRequestDto->calendarIds = ['primary', 'team@group.calendar.google.com'];
        $freeSlotsRequestDto->fromTime = DateTime::fromString('2026-12-09T00:00:00+01:00');
        $freeSlotsRequestDto->toTime = DateTime::fromString('2026-12-11T00:00:00+01:00');
        $freeSlotsRequestDto->durationMinutes = 60;
        $freeSlotsRequestDto->dayStartTime = '09:00';
        $freeSlotsRequestDto->dayEndTime = '12:00';

        $responseDto = $this->calendarPackage->findFreeSlots($freeSlotsRequestDto, $this->buildProvenance());

        self::assertSame('Europe/Berlin', $responseDto->timeZone, 'no conversation zone: the primary calendar\'s');
        $slotStarts = [];
        foreach ($responseDto->freeSlots?->getElements() ?? [] as $freeSlot) {
            $slotStarts[] = $freeSlot->startsAt?->format(DATE_ATOM);
        }
        self::assertSame(
            ['2026-12-09T09:00:00+01:00', '2026-12-09T10:00:00+01:00', '2026-12-09T11:00:00+01:00', '2026-12-10T09:00:00+01:00', '2026-12-10T11:00:00+01:00'],
            $slotStarts,
            'the weekly sync blocks 10:00 on the 10th; the review on the 9th lies after the window'
        );
        self::assertStringContainsString('User picked the free slot <startsAt> on the CalendarFreeSlots widget.', (string)$responseDto->buildPlatformNoteForModel(), 'guidance in the platform note');
        self::assertNull($responseDto->note, 'the screened result holds no instruction to the model: such a sentence read as an injection and got a free-slots result removed');

        $freeSlotsWidgets = $this->operationsService->findAppendedWidgetsOfType(CalendarFreeSlotsConversationWidget::class);
        self::assertCount(1, $freeSlotsWidgets);
        $freeSlotsFields = $this->readWidgetFields($freeSlotsWidgets[0]);
        self::assertSame(['Owner', 'Team'], $freeSlotsFields['calendarsConsidered']);
        self::assertSame([60, '09:00', '12:00', 'Europe/Berlin'], [$freeSlotsFields['durationMinutes'], $freeSlotsFields['dayStartTime'], $freeSlotsFields['dayEndTime'], $freeSlotsFields['timeZone']]);
        self::assertSame($slotStarts, array_column($freeSlotsFields['slots'], 'startsAt'));
        self::assertSame([0 => true], array_column($freeSlotsFields['slots'], 'isRecommended'), 'the earliest slot is the recommended one, the others carry no mark');
        self::assertSame([true, false], array_column($freeSlotsFields['busyPeriods'], 'isOwn'), 'the owner\'s calendar apart from the shared team calendar');
        self::assertSame(['Team'], $freeSlotsFields['otherCalendars']);
        self::assertArrayNotHasKey('unreadableCalendars', $freeSlotsFields);
        self::assertSame(['connectionId' => 31, 'fromTime' => '2026-12-08T23:00:00+00:00', 'toTime' => '2026-12-10T23:00:00+00:00', 'durationMinutes' => 60], $this->operationsService->appendedWidgetMatchingFields[0]);
        self::assertSame(0, FakeAgentConnectionAdapter::countRecordedSteps(), 'a read changes nothing');
    }

    public function testFreeSlotsNameACalendarWhoseFreeBusyDidNotAnswer(): void
    {
        $world = $this->buildWorld('e-1');
        $world['unreadableCalendarIds'] = ['max@example.org'];
        FakeAgentConnectionAdapter::seed($world);
        $freeSlotsRequestDto = new AgentConnectionCalendarFreeSlotsRequestDto();
        $freeSlotsRequestDto->calendarIds = ['primary', 'max@example.org'];
        $freeSlotsRequestDto->fromTime = DateTime::fromString('2026-12-10T00:00:00+01:00');
        $freeSlotsRequestDto->toTime = DateTime::fromString('2026-12-11T00:00:00+01:00');
        $freeSlotsRequestDto->durationMinutes = 60;

        $responseDto = $this->calendarPackage->findFreeSlots($freeSlotsRequestDto, $this->buildProvenance());

        self::assertSame(sprintf(CalendarToolsTestMCPPackage::FREE_BUSY_UNREADABLE, 'max@example.org'), $responseDto->note, 'the fact only');
        self::assertStringContainsString('User picked the free slot', (string)$responseDto->buildPlatformNoteForModel(), 'the slots of the readable calendar are still offered');
        self::assertStringContainsString(CalendarToolsTestMCPPackage::FREE_BUSY_UNREADABLE_GUIDANCE, (string)$responseDto->buildPlatformNoteForModel());
        foreach (['Tell the owner', 'createCalendarEvent', 'User picked'] as $instructionWords) {
            self::assertStringNotContainsString($instructionWords, (string)$responseDto->note, 'no instruction to the model in the screened result');
        }
        $freeSlotsFields = $this->readWidgetFields($this->operationsService->findAppendedWidgetsOfType(CalendarFreeSlotsConversationWidget::class)[0]);
        self::assertSame(['max@example.org'], $freeSlotsFields['unreadableCalendars']);
        self::assertSame(['Owner'], $freeSlotsFields['calendarsConsidered']);

        $freeSlotsRequestDto->calendarIds = ['max@example.org'];
        $this->expectException(AgentConnectionRefusedException::class);
        $this->calendarPackage->findFreeSlots($freeSlotsRequestDto, $this->buildProvenance());
    }

    public function testANewEventNamesWhatItOverlapsByTitleInTheOwnCalendarAndAsBusyInAnother(): void
    {
        $this->operationsService->isFixtureRunUnattended = true;
        $this->operationsService->fixtureLevel = AgentConnectionPermission::LEVEL_SEND_WITH_APPROVAL;
        $createRequestDto = new AgentConnectionCalendarEventCreateRequestDto();
        $createRequestDto->title = 'Tasting';
        $createRequestDto->startsAt = DateTime::fromString('2026-12-10T10:30:00+01:00');
        $createRequestDto->endsAt = DateTime::fromString('2026-12-10T11:30:00+01:00');
        $createRequestDto->attendees = ['lena@example.org'];

        $this->runUntilApprovalRequest($createRequestDto);

        $proposalFields = $this->readWidgetFields($this->operationsService->findAppendedWidgetsOfType(CalendarEventProposalConversationWidget::class)[0]);
        self::assertSame([['title' => 'Weekly sync', 'startsAt' => '2026-12-10T09:00:00+00:00', 'endsAt' => '2026-12-10T10:00:00+00:00']], $proposalFields['conflicts']);
        self::assertSame([['address' => 'lena@example.org', 'isNew' => true, 'isExternal' => true]], $proposalFields['attendees'], 'another domain than the account\'s');

        $createRequestDto->calendarId = 'team@group.calendar.google.com';
        $createRequestDto->startsAt = DateTime::fromString('2026-12-09T14:30:00+01:00');
        $createRequestDto->endsAt = DateTime::fromString('2026-12-09T15:30:00+01:00');
        $this->runUntilApprovalRequest($createRequestDto);
        $teamProposalFields = $this->readWidgetFields($this->operationsService->findAppendedWidgetsOfType(CalendarEventProposalConversationWidget::class)[1]);
        self::assertSame([['startsAt' => '2026-12-09T13:00:00+00:00', 'endsAt' => '2026-12-09T14:00:00+00:00']], $teamProposalFields['conflicts'], 'a calendar not the account\'s own shows a busy time, no title');
    }

    public function testAMovedEventIsNotItsOwnConflict(): void
    {
        $this->operationsService->isFixtureRunUnattended = true;
        $this->operationsService->fixtureLevel = AgentConnectionPermission::LEVEL_SEND_WITH_APPROVAL;
        $updateRequestDto = new AgentConnectionCalendarEventUpdateRequestDto();
        $updateRequestDto->eventId = 'ev-1';
        $updateRequestDto->startsAt = DateTime::fromString('2026-12-10T10:30:00+01:00');
        $updateRequestDto->endsAt = DateTime::fromString('2026-12-10T11:30:00+01:00');

        $this->runUntilApprovalRequest($updateRequestDto);

        $proposalFields = $this->readWidgetFields($this->operationsService->findAppendedWidgetsOfType(CalendarEventProposalConversationWidget::class)[0]);
        self::assertArrayNotHasKey('conflicts', $proposalFields);
    }

    public function testAChangeTellsTheOtherAttendeesRunsTheChangedFieldsAndBindsItsProposalToTheStep(): void
    {
        $updateRequestDto = new AgentConnectionCalendarEventUpdateRequestDto();
        $updateRequestDto->eventId = 'ev-1';
        $updateRequestDto->startsAt = DateTime::fromString('2026-12-10T15:00:00+01:00');

        $responseDto = $this->calendarPackage->updateCalendarEvent($updateRequestDto, $this->buildProvenance());

        $agentConnectionOperation = $this->operationsService->outwardOperations[0];
        self::assertSame(['sophie@example.com'], $agentConnectionOperation->recipients, 'the connected account itself is never told');
        self::assertSame(AgentConnectionPermission::LEVEL_SEND_WITH_APPROVAL, $this->operationsService->neededLevels[array_key_last($this->operationsService->neededLevels)]);
        self::assertSame(['startsAt', 'endsAt'], $agentConnectionOperation->stepArguments->fieldNames, 'a new start keeps the length');
        self::assertStringContainsString("Before:\n", $agentConnectionOperation->approvalContent);

        self::assertSame(1, FakeAgentConnectionAdapter::countRecordedSteps());
        $recordedStep = FakeAgentConnectionAdapter::$recordedSteps?->first();
        self::assertSame('CALENDAR:UPDATE', $recordedStep?->operation);
        self::assertSame(['startsAt', 'endsAt'], $recordedStep?->getPayload()['fieldNames']);
        $changedEvent = (new FakeAgentConnectionAdapter())->getCalendarEvent('primary', 'ev-1');
        self::assertSame(['2026-12-10T14:00:00+00:00', '2026-12-10T15:00:00+00:00'], [$changedEvent?->startsAt?->format(DATE_ATOM), $changedEvent?->endsAt?->format(DATE_ATOM)]);
        self::assertSame('Event changed; the attendees are told.', $responseDto->note);

        $proposalWidget = $agentConnectionOperation->stepProposalWidget;
        self::assertInstanceOf(CalendarEventProposalConversationWidget::class, $proposalWidget);
        $stepConfirmation = AgentStepConfirmation::newInstance();
        $stepConfirmation->id = 52;
        $stepConfirmation->contentHash = $agentConnectionOperation->getContentHash();
        $shownWidget = (new AgentStepConfirmationsService())->buildStepWidget($stepConfirmation, (new OwnerConsentRequest())->withStepProposalWidget($proposalWidget));
        self::assertInstanceOf(CalendarEventProposalConversationWidget::class, $shownWidget);
        $proposalFields = $this->readWidgetFields($shownWidget);
        self::assertSame([52, $agentConnectionOperation->getContentHash(), 'UPDATE'], [$proposalFields['stepConfirmationId'], $proposalFields['contentHash'], $proposalFields['changeKind']]);
        self::assertSame(['Work calendar', 'FAKE', 'Owner', 'ev-1'], [$proposalFields['connection'], $proposalFields['provider'], $proposalFields['calendarName'], $proposalFields['eventId']]);
        self::assertSame(['2026-12-10T14:00:00+00:00', '2026-12-10T15:00:00+00:00'], [$proposalFields['startsAt'], $proposalFields['endsAt']]);
        self::assertSame(['title' => 'Weekly sync', 'startsAt' => '2026-12-10T09:00:00+00:00', 'endsAt' => '2026-12-10T10:00:00+00:00', 'isAllDay' => false, 'location' => 'Room 2'], $proposalFields['before']);
        self::assertSame(['startsAt', 'endsAt'], $proposalFields['changedFields']);
        self::assertSame([['address' => 'sophie@example.com', 'name' => 'Sophie Martin', 'isNew' => false, 'isExternal' => false]], $proposalFields['attendees']);
        self::assertTrue($proposalFields['notifyAttendees']);
        self::assertArrayHasKey('readAt', $proposalFields);
    }

    public function testAChangeWithoutTellingTheAttendeesReachesNobodyAndANewAttendeeIsMarked(): void
    {
        $updateRequestDto = new AgentConnectionCalendarEventUpdateRequestDto();
        $updateRequestDto->eventId = 'ev-1';
        $updateRequestDto->title = 'Weekly sync (moved)';
        $updateRequestDto->notifyAttendees = false;
        $this->calendarPackage->updateCalendarEvent($updateRequestDto, $this->buildProvenance());
        self::assertSame([], $this->operationsService->outwardOperations[0]->recipients);
        self::assertSame(AgentConnectionPermission::LEVEL_WRITE_WITH_APPROVAL, $this->operationsService->neededLevels[array_key_last($this->operationsService->neededLevels)]);

        $addAttendeeRequestDto = new AgentConnectionCalendarEventUpdateRequestDto();
        $addAttendeeRequestDto->eventId = 'ev-1';
        $addAttendeeRequestDto->attendees = ['sophie@example.com', 'Max@Example.org'];
        $this->calendarPackage->updateCalendarEvent($addAttendeeRequestDto, $this->buildProvenance());
        $addAttendeeOperation = $this->operationsService->outwardOperations[1];
        self::assertSame(['sophie@example.com', 'max@example.org', 'owner@example.com'], $addAttendeeOperation->stepArguments->calendarEvent?->attendees, 'the account itself stays on the event');
        self::assertSame(['sophie@example.com', 'max@example.org'], $addAttendeeOperation->recipients);
        $proposalFields = $this->readWidgetFields($addAttendeeOperation->stepProposalWidget);
        self::assertSame([false, true], array_column($proposalFields['attendees'], 'isNew'));
    }

    public function testNothingToChangeAndAMissingEventAreRefused(): void
    {
        $unchangedRequestDto = new AgentConnectionCalendarEventUpdateRequestDto();
        $unchangedRequestDto->eventId = 'ev-1';
        $unchangedRequestDto->title = 'Weekly sync';
        $unchangedRequestDto->location = 'Room 2';
        try {
            $this->calendarPackage->updateCalendarEvent($unchangedRequestDto, $this->buildProvenance());
            self::fail('an unchanged event is refused');
        } catch (AgentConnectionRefusedException $refused) {
            self::assertStringContainsString('Nothing to change', $refused->getMessage());
            self::assertSame(['Weekly sync'], ToolResultUntrustedSegments::findSegmentsInText($refused->getMessage()), 'the foreign title is marked');
        }

        $missingRequestDto = new AgentConnectionCalendarEventCancelRequestDto();
        $missingRequestDto->eventId = 'ev-gone';
        try {
            $this->calendarPackage->cancelCalendarEvent($missingRequestDto, $this->buildProvenance());
            self::fail('a missing event is refused');
        } catch (AgentConnectionRefusedException $refused) {
            self::assertStringContainsString('has no event ev-gone', $refused->getMessage());
        }
        self::assertSame([], $this->operationsService->outwardOperations);
        self::assertSame(0, FakeAgentConnectionAdapter::countRecordedSteps());
    }

    public function testAnApprovedChangeIsRefusedWhenTheEventChangedInTheCalendarMeanwhile(): void
    {
        $this->operationsService->isFixtureRunUnattended = true;
        $this->operationsService->fixtureLevel = AgentConnectionPermission::LEVEL_SEND_WITH_APPROVAL;
        $updateRequestDto = new AgentConnectionCalendarEventUpdateRequestDto();
        $updateRequestDto->eventId = 'ev-1';
        $updateRequestDto->location = 'Room 5';
        $agentConnectionOperation = $this->runUntilApprovalRequest($updateRequestDto);

        FakeAgentConnectionAdapter::seed($this->buildWorld('e-1-changed-by-someone'));

        $this->expectException(AgentConnectionRefusedException::class);
        $this->expectExceptionMessage('changed in the calendar since it was read');
        $this->operationsService->executeStep($agentConnectionOperation);
    }

    public function testAnApprovedCancellationIsRefusedWhenTheEventChangedInTheCalendarMeanwhile(): void
    {
        $this->operationsService->isFixtureRunUnattended = true;
        $cancelRequestDto = new AgentConnectionCalendarEventCancelRequestDto();
        $cancelRequestDto->eventId = 'ev-1';
        try {
            $this->calendarPackage->cancelCalendarEvent($cancelRequestDto, $this->buildProvenance());
            self::fail('a cancellation waits for a person');
        } catch (AgentConnectionApprovalPendingException) {
            self::assertTrue(true);
        }
        $agentConnectionOperation = $this->operationsService->outwardOperations[0];
        self::assertSame('e-1', $agentConnectionOperation->stepArguments->calendarEvent?->etag, 'the step carries the etag it was approved on');

        FakeAgentConnectionAdapter::seed($this->buildWorld('e-1-changed-by-someone'));

        try {
            $this->operationsService->executeStep($agentConnectionOperation);
            self::fail('a changed event is not cancelled blindly');
        } catch (AgentConnectionRefusedException $refused) {
            self::assertSame(sprintf(CalendarAgentConnectionAdapter::EVENT_CHANGED_SINCE_READ, 'ev-1', 'cancel'), $refused->getMessage());
        }
        self::assertSame(0, FakeAgentConnectionAdapter::countRecordedSteps(), 'nothing cancelled');
        self::assertNotNull((new FakeAgentConnectionAdapter())->getCalendarEvent('primary', 'ev-1'));
    }

    public function testTheChangeAndTheCancelAreMarkedAsReturningUntrustedContent(): void
    {
        foreach (['updateCalendarEvent', 'cancelCalendarEvent'] as $toolName) {
            $toolMethod = new ReflectionMethod(AgentConnectionsCalendarMCPPackage::class, $toolName);
            self::assertTrue(MCPToolContentTrust::isUntrustedToolMethod(new ReflectionClass(AgentConnectionsCalendarMCPPackage::class), $toolMethod), $toolName . ' reads a foreign event first');
        }
    }

    public function testACancellationAlwaysAsksEvenUnderARuleAndShowsItsProposalBoundToTheRequest(): void
    {
        $this->operationsService->isFixtureRunUnattended = true;
        $cancelRequestDto = new AgentConnectionCalendarEventCancelRequestDto();
        $cancelRequestDto->eventId = 'ev-1';

        try {
            $this->calendarPackage->cancelCalendarEvent($cancelRequestDto, $this->buildProvenance());
            self::fail('a cancellation waits for a person even under SEND_BY_RULE');
        } catch (AgentConnectionApprovalPendingException) {
            self::assertTrue(true);
        }
        self::assertSame('approvalRequest', $this->operationsService->recordedOutcomes[array_key_last($this->operationsService->recordedOutcomes)]);
        self::assertSame(0, FakeAgentConnectionAdapter::countRecordedSteps(), 'nothing cancelled yet');

        $agentConnectionOperation = $this->operationsService->outwardOperations[0];
        self::assertSame(AgentConnectionPermission::LEVEL_SEND_WITH_APPROVAL, $this->operationsService->neededLevels[array_key_last($this->operationsService->neededLevels)]);
        $proposalWidgets = $this->operationsService->findAppendedWidgetsOfType(CalendarEventProposalConversationWidget::class);
        self::assertCount(1, $proposalWidgets);
        $proposalFields = $this->readWidgetFields($proposalWidgets[0]);
        self::assertSame([CalendarToolsAgentConnectionOperationsService::APPROVAL_REQUEST_ID, $agentConnectionOperation->getContentHash(), 'DELETE'], [$proposalFields['approvalRequestId'], $proposalFields['contentHash'], $proposalFields['changeKind']]);
        self::assertArrayNotHasKey('stepConfirmationId', $proposalFields);
        self::assertSame('Weekly sync', $proposalFields['before']['title']);
        self::assertNull($agentConnectionOperation->stepProposalWidget?->approvalRequestId, 'the operation keeps its unbound proposal');

        // the approved request runs exactly the stored step
        $sendResult = $this->operationsService->executeStep($agentConnectionOperation);
        self::assertSame('ev-1', $sendResult->externalId);
        self::assertSame(['CALENDAR:DELETE', true], [FakeAgentConnectionAdapter::$recordedSteps?->first()?->operation, FakeAgentConnectionAdapter::$recordedSteps?->first()?->getPayload()['notifyAttendees']]);
        self::assertNull((new FakeAgentConnectionAdapter())->getCalendarEvent('primary', 'ev-1'));
    }

    public function testACreatedEventHandsItsProposalToTheGate(): void
    {
        $this->operationsService->isFixtureRunUnattended = true;
        $this->operationsService->fixtureLevel = AgentConnectionPermission::LEVEL_SEND_WITH_APPROVAL;
        $createRequestDto = new AgentConnectionCalendarEventCreateRequestDto();
        $createRequestDto->title = 'Kick-off';
        $createRequestDto->startsAt = DateTime::fromString('2026-12-10T09:00:00+01:00');
        $createRequestDto->endsAt = DateTime::fromString('2026-12-10T10:00:00+01:00');
        $createRequestDto->attendees = ['Sophie@Example.com'];

        $agentConnectionOperation = $this->runUntilApprovalRequest($createRequestDto);

        self::assertSame(['sophie@example.com'], $agentConnectionOperation->recipients);
        $proposalFields = $this->readWidgetFields($this->operationsService->findAppendedWidgetsOfType(CalendarEventProposalConversationWidget::class)[0]);
        self::assertSame(['CREATE', 'Kick-off', 'Owner', '2026-12-10T08:00:00+00:00'], [$proposalFields['changeKind'], $proposalFields['title'], $proposalFields['calendarName'], $proposalFields['startsAt']]);
        self::assertSame([['address' => 'sophie@example.com', 'isNew' => true, 'isExternal' => false]], $proposalFields['attendees']);
        self::assertArrayNotHasKey('before', $proposalFields);
        self::assertArrayNotHasKey('readAt', $proposalFields, 'a new event was not read');
    }

    protected function runUntilApprovalRequest(AgentConnectionCalendarEventUpdateRequestDto|AgentConnectionCalendarEventCreateRequestDto $requestDto): AgentConnectionOperation
    {
        try {
            if ($requestDto instanceof AgentConnectionCalendarEventUpdateRequestDto) {
                $this->calendarPackage->updateCalendarEvent($requestDto, $this->buildProvenance());
            } else {
                $this->calendarPackage->createCalendarEvent($requestDto, $this->buildProvenance());
            }
            self::fail('the step waits for an approval');
        } catch (AgentConnectionApprovalPendingException) {
            self::assertSame(0, FakeAgentConnectionAdapter::countRecordedSteps());
        }
        return $this->operationsService->outwardOperations[array_key_last($this->operationsService->outwardOperations)];
    }

    protected function buildProvenance(): AgentToolCallProvenance
    {
        return new AgentToolCallProvenance(conversationId: 500, rootConversationId: 500, conversationMessages: new AIConversationMessages());
    }

    /** @return array<string, mixed> */
    protected function readWidgetFields(?ConversationWidget $conversationWidget): array
    {
        self::assertNotNull($conversationWidget);
        return WidgetBlocks::fromMarkdown($conversationWidget->buildWidgetBlock())->findFirstBlockOfTypes($conversationWidget::WIDGET_TYPE)?->getFieldsAsArray() ?? [];
    }

    /**
     * @param array<int, object> $calendarEvents
     * @return string[]
     */
    protected function findEventIds(array $calendarEvents): array
    {
        return array_values(array_map(static fn(object $calendarEvent): string => (string)$calendarEvent->eventId, $calendarEvents));
    }

    /**
     * @param array<int, object> $calendars
     * @return string[]
     */
    protected function findCalendarIds(array $calendars): array
    {
        return array_values(array_map(static fn(object $calendar): string => (string)$calendar->calendarId, $calendars));
    }
}
