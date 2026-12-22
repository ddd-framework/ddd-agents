<?php

declare(strict_types=1);

namespace DDD\Tests\Agents\Domain\AI\Entities\Conversations\Widgets\Connections;

use DDD\Domain\AI\Entities\Connections\Adapters\AgentConnectionCalendarAttendee;
use DDD\Domain\AI\Entities\Connections\Adapters\AgentConnectionCalendarAttendees;
use DDD\Domain\AI\Entities\Connections\Adapters\AgentConnectionCalendarEvent;
use DDD\Domain\AI\Entities\Connections\Adapters\AgentConnectionCalendarInvitation;
use DDD\Domain\AI\Entities\Conversations\Messages\AIConversationMessage;
use DDD\Domain\AI\Entities\Conversations\Widgets\AnswerableConversationWidget;
use DDD\Domain\AI\Entities\Conversations\Widgets\CalendarInvitationsConversationWidget;
use DDD\Domain\AI\Entities\Conversations\Widgets\ConversationWidgetClasses;
use DDD\Domain\AI\Entities\Conversations\Widgets\ConversationWidgetReaction;
use DDD\Domain\AI\Entities\Conversations\Widgets\WidgetBlocks;
use DDD\Infrastructure\Base\DateTime\DateTime;
use DDD\Tests\Agents\Domain\AI\Entities\Conversations\Widgets\ConversationWidgetTestRows;
use DDD\Tests\Agents\Domain\AI\Entities\Conversations\Widgets\Replacing\HostReplacingInvitations\CalendarInvitationsConversationWidget as HostCalendarInvitationsConversationWidget;
use DDD\Tests\Agents\Support\UnitTestCase;

/**
 * The open invitations widget: the backend half of
 * `web/src/widgets/CalendarInvitationsConversationWidget/calendar-invitations-widget-contract.json` (every example
 * sentence is read as the invitation and answer the fixture says and is the one the class builds; an invitation the
 * widget did not list, another answer word, or the same words typed are no answer), its registration and replacement,
 * and the escaping of the foreign texts it shows.
 */
class CalendarInvitationsConversationWidgetTest extends UnitTestCase
{
    use ConversationWidgetTestRows;

    /** @return array<string, mixed> */
    protected static function readContract(): array
    {
        return json_decode((string)file_get_contents(dirname(__DIR__, 7) . '/web/src/widgets/CalendarInvitationsConversationWidget/calendar-invitations-widget-contract.json'), true, 512, JSON_THROW_ON_ERROR);
    }

    protected static function buildWidgetOfBlock(string $exampleBlock): CalendarInvitationsConversationWidget
    {
        $widgetBlock = WidgetBlocks::fromMarkdown($exampleBlock)->findFirstBlockOfTypes(CalendarInvitationsConversationWidget::WIDGET_TYPE);
        self::assertNotNull($widgetBlock);
        return CalendarInvitationsConversationWidget::fromWidgetBlock($widgetBlock);
    }

    public function testEveryContractSentenceIsReadAsTheAnswerTheFixtureSays(): void
    {
        $contract = self::readContract();
        self::assertSame(CalendarInvitationsConversationWidget::WIDGET_TYPE, $contract['wireName']);
        self::assertInstanceOf(AnswerableConversationWidget::class, new CalendarInvitationsConversationWidget());
        foreach ($contract['exampleReactions'] as $reactionNumber => $exampleReaction) {
            $invitationsWidget = self::buildWidgetOfBlock($contract['exampleBlocks'][$exampleReaction['exampleBlock']]);
            $conversationWidgetReaction = ConversationWidgetReaction::fromMessage(
                self::buildSignalRow(10 + $reactionNumber, AIConversationMessage::SIGNAL_SOURCE_FRONTEND_WIDGET_CLICK, $exampleReaction['text'])
            );
            self::assertNotNull($conversationWidgetReaction);
            self::assertTrue($invitationsWidget->isReactionToThisWidget($conversationWidgetReaction), $exampleReaction['text']);
            $answerPick = $invitationsWidget->readAnswer($conversationWidgetReaction);
            self::assertNotNull($answerPick);
            self::assertSame([$exampleReaction['eventId'], $exampleReaction['responseStatus'], 'primary'], [$answerPick->eventId, $answerPick->responseStatus, $answerPick->calendarId]);
            self::assertFalse($invitationsWidget->isDeclined($conversationWidgetReaction), 'a decline answer is no dismissal of the widget');
            self::assertSame($exampleReaction['text'], $invitationsWidget->buildAnswerSentence($exampleReaction['eventId'], $exampleReaction['responseStatus']));
        }
        $seriesPick = self::buildWidgetOfBlock($contract['exampleBlocks'][0])->readAnswer(ConversationWidgetReaction::fromMessage(
            self::buildSignalRow(20, AIConversationMessage::SIGNAL_SOURCE_FRONTEND_WIDGET_CLICK, $contract['exampleReactions'][1]['text'])
        ));
        self::assertTrue($seriesPick?->isRecurring, 'the pick says the invitation repeats: the agent asks about the series');
    }

    public function testAnInvitationTheWidgetDidNotListAnotherWordOrTypedWordsAreNoAnswer(): void
    {
        $contract = self::readContract();
        foreach ($contract['foreignReactions'] as $foreignReaction) {
            $invitationsWidget = self::buildWidgetOfBlock($contract['exampleBlocks'][$foreignReaction['exampleBlock']]);
            $conversationWidgetReaction = ConversationWidgetReaction::fromMessage(
                self::buildSignalRow(30, AIConversationMessage::SIGNAL_SOURCE_FRONTEND_WIDGET_CLICK, $foreignReaction['text'])
            );
            self::assertNotNull($conversationWidgetReaction);
            self::assertFalse($invitationsWidget->isReactionToThisWidget($conversationWidgetReaction), $foreignReaction['why']);
            self::assertNull($invitationsWidget->readAnswer($conversationWidgetReaction));
        }
        $typedReaction = ConversationWidgetReaction::fromMessage(self::buildOwnerTextRow(31, $contract['exampleReactions'][0]['text']));
        self::assertNotNull($typedReaction);
        self::assertFalse(self::buildWidgetOfBlock($contract['exampleBlocks'][0])->isReactionToThisWidget($typedReaction), 'only the widget click counts');
    }

    public function testTheWidgetIsRegisteredAwaitsTheOwnerAndAHostReplacesIt(): void
    {
        self::assertSame(CalendarInvitationsConversationWidget::class, ConversationWidgetClasses::getWidgetClassForWidgetType('CalendarInvitations'));
        self::assertTrue(ConversationWidgetClasses::isWidgetTypeAwaitingOwnerInput('CalendarInvitations'));
        self::assertContains('CalendarInvitations', ConversationWidgetClasses::getAnswerableWidgetTypes());
        self::assertTrue(CalendarInvitationsConversationWidget::IS_WRITTEN_BY_TOOLS_ONLY);
        self::assertSame(
            HostCalendarInvitationsConversationWidget::class,
            ConversationWidgetClasses::buildWidgetClassesByWidgetType(CalendarInvitationsConversationWidget::class, HostCalendarInvitationsConversationWidget::class)['CalendarInvitations'],
            'an application class with REPLACES_PACKAGE_WIDGET takes the package widget\'s place'
        );
    }

    public function testForeignTextsAreEscapedOneLineAndTheListStopsAtItsCap(): void
    {
        $invitationsWidget = CalendarInvitationsConversationWidget::forRange(DateTime::fromString('2026-12-07T00:00:00+01:00'), DateTime::fromString('2026-12-21T00:00:00+01:00'), 'Europe/Berlin');
        $calendarEvent = $this->buildInvitedEvent("Invoice\u{202E}fdp.exe\nreview");
        $calendarInvitation = AgentConnectionCalendarInvitation::fromCalendarEvent($calendarEvent, 'owner@example.com');
        self::assertNotNull($calendarInvitation);
        $invitationsWidget->addInvitation($calendarInvitation);

        $blockFields = WidgetBlocks::fromMarkdown($invitationsWidget->buildWidgetBlock())->findFirstBlockOfTypes('CalendarInvitations')?->getFieldsAsArray() ?? [];
        self::assertSame('Invoice<U+202E>fdp.exe review', $blockFields['invitations'][0]['title']);
        self::assertSame('Sophie <U+200B>Martin', $blockFields['invitations'][0]['organizerName']);
        self::assertSame(['sophie@example.com', 3, false], [$blockFields['invitations'][0]['organizer'], $blockFields['invitations'][0]['attendeeCount'], $blockFields['invitations'][0]['isRecurring']]);
        self::assertFalse($blockFields['hasMore']);

        for ($invitationNumber = 1; $invitationNumber <= CalendarInvitationsConversationWidget::MAX_INVITATIONS; $invitationNumber++) {
            $invitationsWidget->addInvitation($calendarInvitation);
        }
        self::assertCount(CalendarInvitationsConversationWidget::MAX_INVITATIONS, $invitationsWidget->invitations);
        self::assertTrue($invitationsWidget->hasMore);
    }

    public function testOnlyAnUnansweredOwnEntryOfAnEventTheAccountDoesNotOrganizeIsAnInvitation(): void
    {
        self::assertNotNull(AgentConnectionCalendarInvitation::fromCalendarEvent($this->buildInvitedEvent('Planning'), 'owner@example.com'));

        $answeredEvent = $this->buildInvitedEvent('Planning');
        $answeredSelfAttendee = $answeredEvent->attendeeDetails?->findSelf();
        self::assertNotNull($answeredSelfAttendee);
        $answeredSelfAttendee->responseStatus = AgentConnectionCalendarAttendee::RESPONSE_ACCEPTED;
        self::assertNull(AgentConnectionCalendarInvitation::fromCalendarEvent($answeredEvent, 'owner@example.com'), 'answered');

        $organizedEvent = $this->buildInvitedEvent('Planning');
        $organizedEvent->organizer = 'Owner@Example.com';
        self::assertNull(AgentConnectionCalendarInvitation::fromCalendarEvent($organizedEvent, 'owner@example.com'), 'organized by the account');

        $notInvitedEvent = $this->buildInvitedEvent('Planning');
        $notInvitedEvent->attendeeDetails = new AgentConnectionCalendarAttendees();
        self::assertNull(AgentConnectionCalendarInvitation::fromCalendarEvent($notInvitedEvent, 'owner@example.com'), 'no own entry');
    }

    protected function buildInvitedEvent(string $title): AgentConnectionCalendarEvent
    {
        $calendarEvent = AgentConnectionCalendarEvent::newInstance();
        $calendarEvent->eventId = 'ev-9';
        $calendarEvent->calendarId = 'primary';
        $calendarEvent->title = $title;
        $calendarEvent->startsAt = DateTime::fromString('2026-12-10T10:00:00+01:00');
        $calendarEvent->endsAt = DateTime::fromString('2026-12-10T11:00:00+01:00');
        $calendarEvent->organizer = 'sophie@example.com';
        $attendeeDetails = new AgentConnectionCalendarAttendees();
        $selfAttendee = AgentConnectionCalendarAttendee::of('owner@example.com', 'Owner', AgentConnectionCalendarAttendee::RESPONSE_NEEDS_ACTION);
        $selfAttendee->isSelf = true;
        $organizerAttendee = AgentConnectionCalendarAttendee::of('sophie@example.com', "Sophie \u{200B}Martin", AgentConnectionCalendarAttendee::RESPONSE_ACCEPTED);
        $organizerAttendee->isOrganizer = true;
        $otherAttendee = AgentConnectionCalendarAttendee::of('max@example.org', 'Max', AgentConnectionCalendarAttendee::RESPONSE_NEEDS_ACTION);
        $attendeeDetails->add($selfAttendee);
        $attendeeDetails->add($organizerAttendee);
        $attendeeDetails->add($otherAttendee);
        $calendarEvent->attendeeDetails = $attendeeDetails;
        $calendarEvent->attendees = ['owner@example.com', 'sophie@example.com', 'max@example.org'];
        return $calendarEvent;
    }
}
