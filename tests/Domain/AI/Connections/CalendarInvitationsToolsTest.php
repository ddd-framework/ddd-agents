<?php

declare(strict_types=1);

namespace DDD\Tests\Agents\Domain\AI\Connections;

use DDD\Domain\AI\Entities\Connections\Adapters\AgentConnectionCalendarInvitationAnswer;
use DDD\Domain\AI\Entities\Connections\AgentConnectionPermission;
use DDD\Domain\AI\Entities\Connections\AgentConnectionStepArguments;
use DDD\Domain\AI\Entities\Connections\AgentConnectionsConfiguration;
use DDD\Domain\AI\Entities\Connections\AgentConnectionToolOperation;
use DDD\Domain\AI\Entities\Conversations\Agent\AgentToolCallProvenance;
use DDD\Domain\AI\Entities\Conversations\Messages\AIConversationMessages;
use DDD\Domain\AI\Entities\Conversations\Widgets\CalendarInvitationsConversationWidget;
use DDD\Domain\AI\Entities\Conversations\Widgets\WidgetBlocks;
use DDD\Domain\AI\Entities\MCPPackages\MCPToolContentTrust;
use DDD\Domain\AI\Entities\MCPPackages\MCPToolEffect;
use DDD\Domain\AI\Exceptions\Connections\AgentConnectionApprovalPendingException;
use DDD\Domain\AI\Exceptions\Connections\AgentConnectionRefusedException;
use DDD\Domain\AI\Services\Connections\Adapters\CalendarAgentConnectionAdapter;
use DDD\Domain\AI\Services\Connections\Adapters\Fake\FakeAgentConnectionAdapter;
use DDD\Domain\AI\Services\Connections\AgentConnectionOperation;
use DDD\Infrastructure\Base\DateTime\DateTime;
use DDD\Presentation\Mcp\Client\Connections\AgentConnectionsCalendarMCPPackage;
use DDD\Presentation\Mcp\Client\Connections\Dtos\AgentConnectionCalendarInvitationAnswerRequestDto;
use DDD\Presentation\Mcp\Client\Connections\Dtos\AgentConnectionCalendarInvitationsRequestDto;
use DDD\Tests\Agents\Support\Connections\CalendarToolsAgentConnectionOperationsService;
use DDD\Tests\Agents\Support\Connections\CalendarToolsTestMCPPackage;
use DDD\Tests\Agents\Support\UnitTestCase;
use ReflectionClass;
use ReflectionMethod;

/**
 * Invitations through the FAKE adapter: the open invitations (own entry needsAction, a series once) shown to answer,
 * and the answer as a CALENDAR write (WRITE_WITH_APPROVAL, nobody reached) handed to the gate, run from the stored step
 * against the account's own attendee entry only; one event or the whole series; refused for an event the account is no
 * attendee of or organizes, and when the event changed since it was read.
 */
class CalendarInvitationsToolsTest extends UnitTestCase
{
    protected CalendarToolsTestMCPPackage $calendarPackage;

    protected CalendarToolsAgentConnectionOperationsService $operationsService;

    protected function setUp(): void
    {
        FakeAgentConnectionAdapter::reset();
        FakeAgentConnectionAdapter::seed($this->buildWorld('i-1'));
        $this->calendarPackage = new CalendarToolsTestMCPPackage();
        $this->operationsService = $this->calendarPackage->fixtureOperationsService;
    }

    protected function tearDown(): void
    {
        FakeAgentConnectionAdapter::reset();
        parent::tearDown();
    }

    /** @return array<string, mixed> */
    protected function buildWorld(string $planningEtag): array
    {
        $invitedAttendees = static fn(string $selfResponse): array => [
            ['address' => 'sophie@example.com', 'name' => 'Sophie Martin', 'responseStatus' => 'accepted', 'isOrganizer' => true],
            ['address' => 'owner@example.com', 'name' => 'Owner', 'responseStatus' => $selfResponse, 'isSelf' => true],
            ['address' => 'max@example.org', 'name' => 'Max', 'responseStatus' => 'needsAction', 'comment' => 'late'],
        ];
        return [
            'calendars' => [['calendarId' => 'primary', 'name' => 'Owner', 'isPrimary' => true, 'timeZone' => 'Europe/Berlin', 'accessRole' => 'owner']],
            'events' => [
                [
                    'eventId' => 'ev-own', 'calendarId' => 'primary', 'title' => 'Own meeting', 'etag' => 'o-1', 'organizer' => 'owner@example.com',
                    'startsAt' => '2026-12-09T10:00:00+01:00', 'endsAt' => '2026-12-09T11:00:00+01:00',
                    'attendees' => ['owner@example.com', 'sophie@example.com'],
                    'attendeeDetails' => [['address' => 'owner@example.com', 'responseStatus' => 'accepted', 'isOrganizer' => true, 'isSelf' => true], ['address' => 'sophie@example.com', 'responseStatus' => 'needsAction']],
                ],
                [
                    'eventId' => 'inv-1', 'calendarId' => 'primary', 'title' => 'Quarterly planning', 'etag' => $planningEtag, 'organizer' => 'sophie@example.com',
                    'startsAt' => '2026-12-10T10:00:00+01:00', 'endsAt' => '2026-12-10T11:30:00+01:00', 'location' => 'Room 4',
                    'attendees' => ['sophie@example.com', 'owner@example.com', 'max@example.org'], 'attendeeDetails' => $invitedAttendees('needsAction'),
                ],
                [
                    'eventId' => 'standup', 'calendarId' => 'primary', 'title' => 'Team stand-up', 'etag' => 's-0', 'organizer' => 'sophie@example.com', 'isRecurring' => true,
                    'startsAt' => '2026-11-02T09:00:00+01:00', 'endsAt' => '2026-11-02T09:15:00+01:00',
                    'attendees' => ['sophie@example.com', 'owner@example.com', 'max@example.org'], 'attendeeDetails' => $invitedAttendees('needsAction'),
                ],
                [
                    'eventId' => 'standup_1', 'recurringEventId' => 'standup', 'isRecurring' => true, 'calendarId' => 'primary', 'title' => 'Team stand-up', 'etag' => 's-1', 'organizer' => 'sophie@example.com',
                    'startsAt' => '2026-12-14T09:00:00+01:00', 'endsAt' => '2026-12-14T09:15:00+01:00',
                    'attendees' => ['sophie@example.com', 'owner@example.com', 'max@example.org'], 'attendeeDetails' => $invitedAttendees('needsAction'),
                ],
                [
                    'eventId' => 'standup_2', 'recurringEventId' => 'standup', 'isRecurring' => true, 'calendarId' => 'primary', 'title' => 'Team stand-up', 'etag' => 's-2', 'organizer' => 'sophie@example.com',
                    'startsAt' => '2026-12-15T09:00:00+01:00', 'endsAt' => '2026-12-15T09:15:00+01:00',
                    'attendees' => ['sophie@example.com', 'owner@example.com', 'max@example.org'], 'attendeeDetails' => $invitedAttendees('needsAction'),
                ],
                [
                    'eventId' => 'acc-1', 'calendarId' => 'primary', 'title' => 'Lunch', 'etag' => 'a-1', 'organizer' => 'sophie@example.com',
                    'startsAt' => '2026-12-11T12:00:00+01:00', 'endsAt' => '2026-12-11T13:00:00+01:00',
                    'attendees' => ['sophie@example.com', 'owner@example.com'], 'attendeeDetails' => $invitedAttendees('accepted'),
                ],
                [
                    'eventId' => 'other-1', 'calendarId' => 'primary', 'title' => 'Shared hold', 'etag' => 'x-1', 'organizer' => 'sophie@example.com',
                    'startsAt' => '2026-12-12T12:00:00+01:00', 'endsAt' => '2026-12-12T13:00:00+01:00',
                    'attendees' => ['sophie@example.com'], 'attendeeDetails' => [['address' => 'sophie@example.com', 'responseStatus' => 'accepted', 'isOrganizer' => true]],
                ],
            ],
        ];
    }

    public function testTheOpenInvitationsListEachSeriesOnceAndAreShownToAnswer(): void
    {
        $invitationsRequestDto = new AgentConnectionCalendarInvitationsRequestDto();
        $invitationsRequestDto->fromTime = DateTime::fromString('2026-12-07T00:00:00+01:00');
        $invitationsRequestDto->toTime = DateTime::fromString('2026-12-21T00:00:00+01:00');

        $responseDto = $this->calendarPackage->listCalendarInvitations($invitationsRequestDto, $this->buildProvenance());

        $invitations = $responseDto->calendarInvitations?->getElements() ?? [];
        self::assertSame(['inv-1', 'standup_1'], array_map(static fn(object $invitation): string => $invitation->eventId, $invitations), 'own, answered and uninvited events are no invitation');
        self::assertSame([1, 2], array_map(static fn(object $invitation): int => $invitation->occurrenceCount, $invitations), 'a series once, with its open occurrences');
        self::assertSame(['sophie@example.com', 'Sophie Martin', true], [$invitations[1]->organizer, $invitations[1]->organizerName, $invitations[1]->isRecurring]);
        self::assertSame('2 open invitation(s) in this range.', $responseDto->note, 'facts only in the screened result');
        self::assertStringContainsString('User answered the invitation <eventId> with <answer> on the CalendarInvitations widget.', (string)$responseDto->buildPlatformNoteForModel());

        $invitationsWidgets = $this->operationsService->findAppendedWidgetsOfType(CalendarInvitationsConversationWidget::class);
        self::assertCount(1, $invitationsWidgets);
        $widgetFields = WidgetBlocks::fromMarkdown($invitationsWidgets[0]->buildWidgetBlock())->findFirstBlockOfTypes('CalendarInvitations')?->getFieldsAsArray() ?? [];
        self::assertSame(['inv-1', 'standup_1'], array_column($widgetFields['invitations'], 'eventId'));
        self::assertSame(2, $widgetFields['invitations'][1]['occurrenceCount']);
        self::assertSame(['Work calendar', 31, 'Europe/Berlin'], [$widgetFields['connection'], $widgetFields['connectionId'], $widgetFields['timeZone']]);
        self::assertSame(0, FakeAgentConnectionAdapter::countRecordedSteps(), 'a read changes nothing');

        $this->operationsService->isFixtureRunUnattended = true;
        $this->calendarPackage->listCalendarInvitations($invitationsRequestDto, $this->buildProvenance());
        self::assertCount(1, $this->operationsService->findAppendedWidgetsOfType(CalendarInvitationsConversationWidget::class), 'an unattended read writes no widget');
    }

    public function testTheAnswerIsACalendarWriteOfTheOwnEntryThatWaitsForAYesAndRunsTheStoredStep(): void
    {
        $toolOperation = (new ReflectionMethod(AgentConnectionsCalendarMCPPackage::class, 'answerCalendarInvitation'))->getAttributes(AgentConnectionToolOperation::class)[0]->newInstance();
        self::assertSame(AgentConnectionPermission::LEVEL_WRITE_WITH_APPROVAL, $toolOperation->getNeededLevel(), 'offered from the CALENDAR write level');
        $toolEffect = (new ReflectionMethod(AgentConnectionsCalendarMCPPackage::class, 'answerCalendarInvitation'))->getAttributes(MCPToolEffect::class)[0]->newInstance();
        self::assertSame(MCPToolEffect::WRITE, $toolEffect->effect);
        self::assertTrue(MCPToolContentTrust::isUntrustedToolMethod(new ReflectionClass(AgentConnectionsCalendarMCPPackage::class), new ReflectionMethod(AgentConnectionsCalendarMCPPackage::class, 'answerCalendarInvitation')), 'it reads a foreign event first');

        $agentConnectionOperation = $this->runUntilApprovalRequest($this->buildAnswerRequest('inv-1', 'Accepted', comment: '  Glad to join  '));

        self::assertSame(AgentConnectionPermission::LEVEL_WRITE_WITH_APPROVAL, $this->operationsService->neededLevels[array_key_last($this->operationsService->neededLevels)]);
        self::assertSame([], $agentConnectionOperation->recipients, 'the answer reaches no new address');
        self::assertSame([], $agentConnectionOperation->stepArguments->getRecipients());
        $invitationAnswer = $agentConnectionOperation->stepArguments->calendarInvitationAnswer;
        self::assertSame(['inv-1', 'accepted', 'Glad to join', 'i-1', 'owner@example.com', AgentConnectionCalendarInvitationAnswer::SCOPE_THIS_EVENT, true],
            [$invitationAnswer?->eventId, $invitationAnswer?->responseStatus, $invitationAnswer?->comment, $invitationAnswer?->etag, $invitationAnswer?->selfAddress, $invitationAnswer?->scope, $invitationAnswer?->notifyOrganizer]);
        self::assertStringStartsWith('Answer the invitation "Quarterly planning"', $agentConnectionOperation->approvalSummary);
        self::assertStringContainsString("Answer: accepted\nFor: this event", $agentConnectionOperation->approvalContent);
        self::assertSame(0, FakeAgentConnectionAdapter::countRecordedSteps(), 'nothing answered before the yes');

        // the approved request runs exactly the stored step
        $storedOperation = clone $agentConnectionOperation;
        $storedOperation->stepArguments = AgentConnectionStepArguments::fromStoredJson($agentConnectionOperation->stepArguments->toStoredJson());
        self::assertSame('inv-1', $this->operationsService->executeStep($storedOperation)->externalId);
        self::assertSame('CALENDAR:ANSWER', FakeAgentConnectionAdapter::$recordedSteps?->first()?->operation);
        $answeredEvent = (new FakeAgentConnectionAdapter())->getCalendarEvent('primary', 'inv-1');
        self::assertSame(['accepted', 'Glad to join'], [$answeredEvent?->attendeeDetails?->findSelf()?->responseStatus, $answeredEvent?->attendeeDetails?->findSelf()?->comment]);
        self::assertSame(['needsAction', 'late'], [$answeredEvent?->attendeeDetails?->findByAddress('max@example.org')?->responseStatus, $answeredEvent?->attendeeDetails?->findByAddress('max@example.org')?->comment], 'no other attendee is touched');
        self::assertSame(['Quarterly planning', 'Room 4'], [$answeredEvent?->title, $answeredEvent?->location], 'the event itself is not touched');
        self::assertSame('needsAction', (new FakeAgentConnectionAdapter())->getCalendarEvent('primary', 'standup_1')?->getSelfResponseStatus());
    }

    public function testOutsideProductionTheOrganizerIsToldOnlyWhenTheStageRuleLetsTheAddressThrough(): void
    {
        $this->calendarPackage->fixtureConnection->provider = 'GOOGLE';

        $this->useStage(isProduction: false, allowedRecipients: ['someone@example.com']);
        $withheldOperation = $this->runUntilApprovalRequest($this->buildAnswerRequest('inv-1', 'accepted'));
        $withheldAnswer = $withheldOperation->stepArguments->calendarInvitationAnswer;
        self::assertSame([false, true, 'none'], [$withheldAnswer?->notifyOrganizer, $withheldAnswer?->isOrganizerNotificationWithheldByStage, $withheldAnswer?->getSendUpdates()], 'organizer not allow-listed: answered silently');
        self::assertSame([], $withheldOperation->recipients, 'still a write of the own entry, never refused for the organizer');
        self::assertStringContainsString(AgentConnectionCalendarInvitationAnswer::ORGANIZER_NOT_TOLD_BY_STAGE_RULE, $withheldOperation->approvalContent, 'the step says why the organizer is not told');

        $this->useStage(isProduction: false, allowedRecipients: ['Sophie@Example.com']);
        $allowListedAnswer = $this->runUntilApprovalRequest($this->buildAnswerRequest('inv-1', 'accepted'))->stepArguments->calendarInvitationAnswer;
        self::assertSame([true, false, 'all'], [$allowListedAnswer?->notifyOrganizer, $allowListedAnswer?->isOrganizerNotificationWithheldByStage, $allowListedAnswer?->getSendUpdates()], 'an allow-listed organizer is told');

        $this->useStage(isProduction: false, allowedRecipients: [], allowsEveryRecipient: true);
        self::assertSame('all', $this->runUntilApprovalRequest($this->buildAnswerRequest('inv-1', 'accepted'))->stepArguments->calendarInvitationAnswer?->getSendUpdates(), 'nonProductionAllowsEveryRecipient');

        $this->useStage(isProduction: true, allowedRecipients: []);
        $productionOperation = $this->runUntilApprovalRequest($this->buildAnswerRequest('inv-1', 'accepted'));
        self::assertSame(['all', false], [$productionOperation->stepArguments->calendarInvitationAnswer?->getSendUpdates(), $productionOperation->stepArguments->calendarInvitationAnswer?->isOrganizerNotificationWithheldByStage], 'production is unchanged');
        self::assertStringContainsString('The organizer is told.', $productionOperation->approvalContent);

        $this->useStage(isProduction: false, allowedRecipients: ['sophie@example.com']);
        $silentRequest = $this->buildAnswerRequest('inv-1', 'accepted');
        $silentRequest->notifyOrganizer = false;
        $silentAnswer = $this->runUntilApprovalRequest($silentRequest)->stepArguments->calendarInvitationAnswer;
        self::assertSame(['none', false], [$silentAnswer?->getSendUpdates(), $silentAnswer?->isOrganizerNotificationWithheldByStage], 'an explicit notifyOrganizer false wins');
    }

    public function testAFakeConnectionTellsTheOrganizerOutsideProductionAndTheResultNamesAWithheldNotification(): void
    {
        $this->useStage(isProduction: false, allowedRecipients: []);
        $fakeAnswer = $this->runUntilApprovalRequest($this->buildAnswerRequest('inv-1', 'accepted'))->stepArguments->calendarInvitationAnswer;
        self::assertSame('all', $fakeAnswer?->getSendUpdates(), 'the FAKE provider is outside the stage rule, as for every send');

        $this->calendarPackage->fixtureConnection->provider = 'GOOGLE';
        $this->operationsService->isFixtureCoveredByRule = true;
        $this->operationsService->isFixtureOutsideEvalRun = true;
        $this->operationsService->fixtureLevel = AgentConnectionPermission::LEVEL_SEND_BY_RULE;
        $responseDto = $this->calendarPackage->answerCalendarInvitation($this->buildAnswerRequest('inv-1', 'declined'), $this->buildProvenance());
        self::assertStringContainsString(AgentConnectionCalendarInvitationAnswer::ORGANIZER_NOT_TOLD_BY_STAGE_RULE, (string)$responseDto->note);
        self::assertSame('declined', (new FakeAgentConnectionAdapter())->getCalendarEvent('primary', 'inv-1')?->getSelfResponseStatus(), 'the own entry is still answered');
    }

    /** @param string[] $allowedRecipients */
    protected function useStage(bool $isProduction, array $allowedRecipients, ?bool $allowsEveryRecipient = null): void
    {
        $configuration = [
            'stageEnvironmentVariable' => '',
            'productionStage' => $isProduction ? AgentConnectionsConfiguration::DEFAULT_STAGE : 'prod',
            'nonProductionAllowedRecipients' => $allowedRecipients,
        ];
        if ($allowsEveryRecipient !== null) {
            $configuration['nonProductionAllowsEveryRecipient'] = $allowsEveryRecipient;
        }
        $this->operationsService->fixtureConfiguration = AgentConnectionsConfiguration::fromArray($configuration);
    }

    public function testAnEventOfOtherStepsKeepsItsStoredFormAndContentHash(): void
    {
        $stepArguments = AgentConnectionStepArguments::newInstance();
        self::assertStringNotContainsString('calendarInvitationAnswer', $stepArguments->toStoredJson(), 'a null answer is left out: the hash of every other step stays');
    }

    public function testTheWholeSeriesAnswersTheSeriesEventAndOneOccurrenceOnlyItself(): void
    {
        $seriesOperation = $this->runUntilApprovalRequest($this->buildAnswerRequest('standup_1', 'declined', AgentConnectionCalendarInvitationAnswer::SCOPE_SERIES));
        self::assertSame(['standup', 's-0'], [$seriesOperation->stepArguments->calendarInvitationAnswer?->eventId, $seriesOperation->stepArguments->calendarInvitationAnswer?->etag], 'the series\' event, at the version read');
        self::assertStringContainsString('every occurrence of the series', $seriesOperation->approvalSummary);
        $this->operationsService->executeStep($seriesOperation);
        $fakeAdapter = new FakeAgentConnectionAdapter();
        foreach (['standup', 'standup_1', 'standup_2'] as $seriesEventId) {
            self::assertSame('declined', $fakeAdapter->getCalendarEvent('primary', $seriesEventId)?->getSelfResponseStatus(), $seriesEventId);
        }

        FakeAgentConnectionAdapter::reset();
        FakeAgentConnectionAdapter::seed($this->buildWorld('i-1'));
        $occurrenceOperation = $this->runUntilApprovalRequest($this->buildAnswerRequest('standup_2', 'tentative'));
        self::assertSame('standup_2', $occurrenceOperation->stepArguments->calendarInvitationAnswer?->eventId);
        $this->operationsService->executeStep($occurrenceOperation);
        $fakeAdapter = new FakeAgentConnectionAdapter();
        self::assertSame(['needsAction', 'needsAction', 'tentative'], [
            $fakeAdapter->getCalendarEvent('primary', 'standup')?->getSelfResponseStatus(),
            $fakeAdapter->getCalendarEvent('primary', 'standup_1')?->getSelfResponseStatus(),
            $fakeAdapter->getCalendarEvent('primary', 'standup_2')?->getSelfResponseStatus(),
        ]);
    }

    public function testASeriesScopeOfASingleEventAndAnOccurrenceScopeOfTheSeriesEventAreRefused(): void
    {
        $this->assertRefused($this->buildAnswerRequest('inv-1', 'accepted', AgentConnectionCalendarInvitationAnswer::SCOPE_SERIES), sprintf(AgentConnectionsCalendarMCPPackage::INVITATION_NOT_IN_SERIES, 'inv-1'));
        $this->assertRefused($this->buildAnswerRequest('standup', 'accepted'), sprintf(AgentConnectionsCalendarMCPPackage::INVITATION_IS_SERIES, 'standup'));
        $this->assertRefused($this->buildAnswerRequest('inv-1', 'accepted', 'ALL'), sprintf(AgentConnectionsCalendarMCPPackage::INVITATION_UNKNOWN_SCOPE, 'ALL'));
        $this->assertRefused($this->buildAnswerRequest('inv-1', 'maybe'), sprintf(AgentConnectionCalendarInvitationAnswer::UNKNOWN_RESPONSE, 'maybe'));
    }

    public function testAnEventTheAccountIsNoAttendeeOfOrOrganizesHasNoInvitationToAnswer(): void
    {
        $this->assertRefused($this->buildAnswerRequest('other-1', 'accepted'), sprintf(AgentConnectionCalendarInvitationAnswer::NOT_AN_ATTENDEE, 'other-1'));
        $this->assertRefused($this->buildAnswerRequest('ev-own', 'declined'), sprintf(AgentConnectionCalendarInvitationAnswer::ORGANIZER_OF_EVENT, 'ev-own'));
    }

    public function testTheSameAnswerAgainChangesNothing(): void
    {
        $responseDto = $this->calendarPackage->answerCalendarInvitation($this->buildAnswerRequest('acc-1', 'accepted'), $this->buildProvenance());

        self::assertSame(sprintf(AgentConnectionsCalendarMCPPackage::INVITATION_ALREADY_ANSWERED, 'accepted'), $responseDto->note);
        self::assertSame([], $this->operationsService->outwardOperations);
    }

    public function testAnApprovedAnswerIsRefusedWhenTheEventChangedInTheCalendarMeanwhile(): void
    {
        $agentConnectionOperation = $this->runUntilApprovalRequest($this->buildAnswerRequest('inv-1', 'accepted'));

        FakeAgentConnectionAdapter::seed($this->buildWorld('i-1-moved-by-the-organizer'));

        try {
            $this->operationsService->executeStep($agentConnectionOperation);
            self::fail('an answer to a changed event is refused');
        } catch (AgentConnectionRefusedException $refused) {
            self::assertSame(sprintf(CalendarAgentConnectionAdapter::EVENT_CHANGED_SINCE_READ, 'inv-1', 'answer'), $refused->getMessage());
        }
        self::assertSame(0, FakeAgentConnectionAdapter::countRecordedSteps());
    }

    protected function assertRefused(AgentConnectionCalendarInvitationAnswerRequestDto $requestDto, string $expectedMessage): void
    {
        try {
            $this->calendarPackage->answerCalendarInvitation($requestDto, $this->buildProvenance());
            self::fail('refused: ' . $expectedMessage);
        } catch (AgentConnectionRefusedException $refused) {
            self::assertSame($expectedMessage, $refused->getMessage());
        }
        self::assertSame([], $this->operationsService->outwardOperations, 'refused before any step reaches the gate');
        self::assertSame(0, FakeAgentConnectionAdapter::countRecordedSteps());
    }

    protected function runUntilApprovalRequest(AgentConnectionCalendarInvitationAnswerRequestDto $requestDto): AgentConnectionOperation
    {
        $this->operationsService->isFixtureRunUnattended = true;
        $this->operationsService->isFixtureCoveredByRule = false;
        $this->operationsService->fixtureLevel = AgentConnectionPermission::LEVEL_WRITE_WITH_APPROVAL;
        try {
            $this->calendarPackage->answerCalendarInvitation($requestDto, $this->buildProvenance());
            self::fail('the answer waits for an approval');
        } catch (AgentConnectionApprovalPendingException) {
            self::assertSame('approvalRequest', $this->operationsService->recordedOutcomes[array_key_last($this->operationsService->recordedOutcomes)]);
        }
        return $this->operationsService->outwardOperations[array_key_last($this->operationsService->outwardOperations)];
    }

    protected function buildAnswerRequest(string $eventId, string $response, string $scope = AgentConnectionCalendarInvitationAnswer::SCOPE_THIS_EVENT, ?string $comment = null): AgentConnectionCalendarInvitationAnswerRequestDto
    {
        $answerRequestDto = new AgentConnectionCalendarInvitationAnswerRequestDto();
        $answerRequestDto->eventId = $eventId;
        $answerRequestDto->response = $response;
        $answerRequestDto->scope = $scope;
        $answerRequestDto->comment = $comment;
        return $answerRequestDto;
    }

    protected function buildProvenance(): AgentToolCallProvenance
    {
        return new AgentToolCallProvenance(conversationId: 500, rootConversationId: 500, conversationMessages: new AIConversationMessages());
    }
}
