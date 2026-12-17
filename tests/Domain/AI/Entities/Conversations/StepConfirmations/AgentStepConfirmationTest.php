<?php

declare(strict_types=1);

namespace DDD\Tests\Agents\Domain\AI\Entities\Conversations\StepConfirmations;

use DDD\Domain\AI\Entities\Conversations\Agent\AgentToolCallProvenance;
use DDD\Domain\AI\Entities\Conversations\Agent\Decisions\OwnerConsent\OwnerConsentRequest;
use DDD\Domain\AI\Entities\Conversations\Agent\Decisions\OwnerConsent\OwnerConsentReservation;
use DDD\Domain\AI\Entities\Conversations\Agent\Decisions\OwnerConsent\OwnerConsentVerdict;
use DDD\Domain\AI\Entities\Conversations\StepConfirmations\AgentStepConfirmation;
use DDD\Domain\AI\Entities\Conversations\Widgets\OwnerStepConfirmationConversationWidget;
use DDD\Domain\AI\Services\Conversations\Agent\AgentStepConfirmationsService;
use DDD\Domain\AI\Services\Conversations\Agent\OwnerConsentsService;
use DDD\Infrastructure\Base\DateTime\DateTime;
use DDD\Tests\Agents\Support\UnitTestCase;

/**
 * The owner's click on one step: the stored step is identified by a hash over the
 * tool and its arguments that does not depend on the order of their keys; only an open step that has not expired runs;
 * the model reads that nothing happened yet and the step waits for the click; the widget carries only the step and its
 * hash and is written by tools only.
 */
class AgentStepConfirmationTest extends UnitTestCase
{
    public function testTheHashIgnoresTheOrderOfKeysAndChangesWithTheStep(): void
    {
        $hash = AgentStepConfirmation::computeContentHash('replyToSupportTicket', ['supportTicketId' => 7, 'reply' => ['text' => 'Hi', 'language' => 'de']]);

        self::assertSame($hash, AgentStepConfirmation::computeContentHash('replyToSupportTicket', ['reply' => ['language' => 'de', 'text' => 'Hi'], 'supportTicketId' => 7]));
        self::assertNotSame($hash, AgentStepConfirmation::computeContentHash('replyToSupportTicket', ['supportTicketId' => 7, 'reply' => ['text' => 'Hi!', 'language' => 'de']]));
        self::assertNotSame($hash, AgentStepConfirmation::computeContentHash('closeSupportTicket', ['supportTicketId' => 7, 'reply' => ['text' => 'Hi', 'language' => 'de']]));
        self::assertNotSame(
            AgentStepConfirmation::computeContentHash('mergeRides', ['rideIds' => [1, 2]]),
            AgentStepConfirmation::computeContentHash('mergeRides', ['rideIds' => [2, 1]]),
            'the order of a list is part of the step'
        );
    }

    public function testOnlyAnOpenStepThatHasNotExpiredRuns(): void
    {
        $agentStepConfirmation = new AgentStepConfirmation();
        $agentStepConfirmation->expiresAt = (new DateTime())->modify('+1 hour');
        self::assertTrue($agentStepConfirmation->isOpen());

        $agentStepConfirmation->expiresAt = (new DateTime())->modify('-1 minute');
        self::assertFalse($agentStepConfirmation->isOpen());

        $agentStepConfirmation->expiresAt = (new DateTime())->modify('+1 hour');
        $agentStepConfirmation->status = AgentStepConfirmation::STATUS_SUPERSEDED;
        self::assertFalse($agentStepConfirmation->isOpen());
    }

    public function testTheStoredArgumentsAreReadBackAsTheyWereStored(): void
    {
        $agentStepConfirmation = new AgentStepConfirmation();
        $agentStepConfirmation->toolArgumentsJson = (string)json_encode(['supportTicketId' => 7, 'text' => 'Grüße']);

        self::assertSame(['supportTicketId' => 7, 'text' => 'Grüße'], $agentStepConfirmation->getToolArguments());
    }

    public function testTheModelReadsThatNothingHappenedYetAndTheStepWaitsForTheClick(): void
    {
        $request = OwnerConsentRequest::forAction('replyToSupportTicket', 'send', 'Reply to ticket #7', 'The customer gets the reply by mail', 'ticket:7');

        $verdict = OwnerConsentVerdict::awaitingOwnerClick(41, true);

        self::assertFalse($verdict->consented);
        self::assertSame(OwnerConsentVerdict::FAILURE_AWAITING_OWNER_CLICK, $verdict->failure);
        self::assertFalse($verdict->isUncheckable(), 'a stored step is no "call again once"');
        $modelText = $verdict->buildModelFacingText($request);
        self::assertStringStartsWith('NOT DONE YET', $modelText);
        self::assertStringContainsString('#41', $modelText);
        self::assertStringContainsString('Reply to ticket #7', $modelText);
        self::assertStringContainsString('do not call this tool again for it in this turn', $modelText);
        self::assertStringContainsString('asks to see the step again, call show_owner_step with the step\'s number (or this tool again with exactly the same arguments)', $modelText, 'a later turn may show the waiting step again');
        self::assertStringContainsString('The button is the question', $modelText, 'no second "Shall I …?" beside the button');

        $shownAgainVerdict = OwnerConsentVerdict::awaitingOwnerClick(41, true);
        $shownAgainVerdict->isWaitingStepShownAgain = true;
        $shownAgainText = $shownAgainVerdict->buildModelFacingText($request);
        self::assertStringStartsWith('NOT DONE YET', $shownAgainText);
        self::assertStringContainsString('nothing new was stored: this step (#41)', $shownAgainText);
        self::assertStringContainsString('its widget is shown again now in this reply', $shownAgainText);
        self::assertStringNotContainsString('stored exactly as you called it', $shownAgainText);

        $reservation = OwnerConsentReservation::notReserved($request, $verdict);
        self::assertTrue($reservation->isAwaitingOwnerClick(), 'a tool adds no question of its own to a stored step');
        self::assertFalse(OwnerConsentReservation::notReserved($request, OwnerConsentVerdict::failed(OwnerConsentVerdict::FAILURE_UNPARSABLE))->isAwaitingOwnerClick());
    }

    public function testAStepWaitingForTheClickMarksTheCallSoTheChatShowsNoSecondCard(): void
    {
        $request = OwnerConsentRequest::forAction('setSupportTicketStatus', 'SUPPORT_TICKET_STATUS', 'set support ticket #13390 from OPEN to SOLVED', 'no message is sent', 'supportTicket:13390:SOLVED');
        $awaitingClick = $this->reserveWith(OwnerConsentReservation::notReserved($request, OwnerConsentVerdict::awaitingOwnerClick(41, true)), $request);
        self::assertTrue($awaitingClick->isWriteHeldForOwnerConsent, 'the answer contract still asks, never reports it as done');
        self::assertTrue($awaitingClick->isWriteAwaitingOwnerClick, 'the widget is the question');

        $askedInChat = $this->reserveWith(OwnerConsentReservation::notReserved($request, OwnerConsentVerdict::failed(OwnerConsentVerdict::FAILURE_NO_OWNER_ROW)), $request);
        self::assertTrue($askedInChat->isWriteHeldForOwnerConsent);
        self::assertFalse($askedInChat->isWriteAwaitingOwnerClick, 'without the widget the chat card asks');
    }

    protected function reserveWith(OwnerConsentReservation $scriptedReservation, OwnerConsentRequest $request): AgentToolCallProvenance
    {
        $ownerConsentsService = new class($scriptedReservation) extends OwnerConsentsService {
            public function __construct(protected OwnerConsentReservation $scriptedReservation)
            {
            }

            protected function findOwnerConsentReservationForStep(?AgentToolCallProvenance $callProvenance, OwnerConsentRequest $request): OwnerConsentReservation
            {
                return $this->scriptedReservation;
            }
        };
        $callProvenance = AgentToolCallProvenance::forDirectCallWithoutAgent();
        $ownerConsentsService->reserveOwnerConsentForStep($callProvenance, $request);
        return $callProvenance;
    }

    public function testTheWidgetCarriesOnlyTheStepAndItsHashAndIsWrittenByToolsOnly(): void
    {
        $widget = OwnerStepConfirmationConversationWidget::forStep(41, 'abc');

        self::assertTrue(OwnerStepConfirmationConversationWidget::IS_WRITTEN_BY_TOOLS_ONLY);
        self::assertSame(41, $widget->stepConfirmationId);
        self::assertSame('abc', $widget->contentHash);
    }

    public function testTheOwnerReadsTheTextOfTheResultNotItsWireFormat(): void
    {
        $mcpResponse = '{"content":[{"type":"text","text":"Saved support ticket #1.\\nstatus: was OPEN, now CLOSED"}],"isError":false}';
        self::assertSame("Saved support ticket #1.\nstatus: was OPEN, now CLOSED", AgentStepConfirmationsService::readResultText($mcpResponse));
        self::assertSame('the stored step does not match its hash', AgentStepConfirmationsService::readResultText('the stored step does not match its hash'));
        self::assertSame('{"content":[]}', AgentStepConfirmationsService::readResultText('{"content":[]}'));
    }
}
