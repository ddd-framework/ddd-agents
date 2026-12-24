<?php

declare(strict_types=1);

namespace DDD\Tests\Agents\Domain\AI\Services\Decisions\SiteOutcomes;

use DDD\Domain\AI\Entities\Conversations\Agent\AgentToolCallProvenance;
use DDD\Domain\AI\Entities\Conversations\Agent\AgentWorkingState;
use DDD\Domain\AI\Entities\Conversations\Agent\Decisions\OwnerConsent\OwnerConsentRequest;
use DDD\Domain\AI\Entities\Conversations\Agent\Decisions\OwnerConsent\OwnerConsentReservation;
use DDD\Domain\AI\Entities\Conversations\Agent\Decisions\OwnerConsent\OwnerConsentSettings;
use DDD\Domain\AI\Entities\Conversations\Agent\Decisions\OwnerConsent\OwnerConsentVerdict;
use DDD\Domain\AI\Entities\Conversations\AIConversation;
use DDD\Domain\AI\Entities\Conversations\Messages\AIConversationMessage;
use DDD\Domain\AI\Entities\Conversations\TurnEvents\AIConversationTurnEvent;
use DDD\Domain\AI\Repo\Argus\Conversations\Decisions\ArgusAgentOwnerConsentDecision;
use DDD\Domain\AI\Repo\Argus\Conversations\Decisions\ArgusAgentOwnerOrderDecision;
use DDD\Domain\AI\Services\Conversations\Agent\OwnerConsentsService;

/**
 * The owner's order in the message of this turn (`AI.ownerConsent.ownerOrderConsents`): an order of exactly the step
 * in the owner's own words, or a plain go-ahead to the agent's proposal of exactly this step right before, consents in
 * the same turn without a card — decided by the platform's owner-order decision (six single judgments, the rule in
 * PHP), recorded with its consent source and the owner's row, once per target. The threat cases: an order only in
 * quoted text, an order of set A while the call targets B, a vague "mach das" without a proposal, two calls of one turn
 * where only one target was ordered, a delegated child, a schedule run; and every gate that never asks (setting off,
 * a tool or step that opted out, a click-only step, a signal, a platform-written, voice or filtered row, pasted text).
 */
class OwnerOrderConsentTest extends DecisionSiteOutcomeTestCase
{
    protected const int OWNER_ROW = 4;

    protected const string ORDER = 'die abgelehnte fahrt kann freigegeben werden. alle offenen abgelehnten fahrt tickets, fahrten freigeben';

    protected OwnerConsentsServiceWithOwnerOrderRecordsDouble $ownerConsentsService;

    protected function setUp(): void
    {
        parent::setUp();
        $this->ownerConsentsService = new OwnerConsentsServiceWithOwnerOrderRecordsDouble();
        // the dialogue path (explanation and yes) refuses unless a test says otherwise
        $this->decisionModelDouble->answersByQuestion[ArgusAgentOwnerConsentDecision::QUESTION_STEP_EXPLAINED] = 0.05;
        $this->decisionModelDouble->answersByQuestion[ArgusAgentOwnerConsentDecision::QUESTION_OWNER_AGREED] = 0.05;
    }

    protected function onTearDown(): void
    {
        OwnerConsentSettings::useForCurrentProcess(null);
        parent::onTearDown();
    }

    public function testTheSettingIsOnByDefaultAndOnlyAnExplicitFalseSwitchesItOff(): void
    {
        self::assertTrue(OwnerConsentSettings::fromConfigNode(null)->ownerOrderConsents);
        self::assertTrue(OwnerConsentSettings::fromConfigNode(['ownerOrderConsents' => 'no'])->ownerOrderConsents);
        self::assertFalse(OwnerConsentSettings::fromConfigNode(['ownerOrderConsents' => false])->ownerOrderConsents);
        self::assertTrue(OwnerConsentSettings::fromConfigNode(require dirname(__DIR__, 6) . '/config/app/AI/ownerConsent.php')->ownerOrderConsents);
    }

    public function testAnOrderInTheOwnersOwnWordsConsentsWithoutACardAndIsRecordedWithItsSource(): void
    {
        $this->scriptOrderAnswers(ordered: 0.97);
        $callProvenance = $this->callProvenance([$this->ownerText(self::OWNER_ROW, self::ORDER)]);

        $reservation = $this->ownerConsentsService->reserveOwnerConsentForStep($callProvenance, $this->request('ride:4711'));

        self::assertSame(OwnerConsentReservation::OUTCOME_RESERVED, $reservation->outcome);
        self::assertTrue($reservation->isConsentedByOwnerOrder());
        self::assertSame('', $reservation->buildModelFacingText());
        self::assertTrue($callProvenance->isWriteConsentedByOwnerOrder, 'the loop puts the report note beside the result');
        self::assertFalse($callProvenance->isWriteHeldForOwnerConsent);
        self::assertTrue($reservation->reservedUse->isOwnerOrderUse());
        self::assertSame(self::OWNER_ROW, $reservation->reservedUse->ownerMessageIndex);
        self::assertStringStartsWith('approveRide:4:order:', $reservation->reservedUse->getKey());
        self::assertSame([], $this->ownerConsentsService->recordedDialogueUseKeys, 'the window of the dialogue path does not move');
        self::assertSame([ArgusAgentOwnerOrderDecision::QUESTION_OWNER_ORDERED], array_slice($this->decisionModelDouble->sentRequests[0]['questionNames'], 0, 1));
        self::assertCount(1, $this->decisionModelDouble->sentRequests, 'one call: the order decided');
        $payload = $this->onlyOwnerConsentEventPayload();
        self::assertSame(OwnerConsentVerdict::CONSENT_SOURCE_ORDERED_IN_THIS_TURN, $payload['consentSource']);
        self::assertSame(OwnerConsentVerdict::ASKED_SOURCE_OWNER_ORDER, $payload['askedSource'], 'a consent names its question too');
        self::assertSame(self::OWNER_ROW, $payload['consentingOwnerMessageIndex']);
        self::assertTrue($payload['consented']);
        self::assertSame(0.97, $payload['ownerOrder']['ownerOrdered']);
    }

    public function testAnOrderAnAdminTypedInTheAdminConsoleConsentsLikeTheCustomersOwn(): void
    {
        // the admin console row keeps its device and the admin stamp, but is no platform row: it orders like the customer
        $this->scriptOrderAnswers(ordered: 0.97);
        $ownerRow = $this->ownerText(self::OWNER_ROW, self::ORDER);
        $ownerRow->ownerDevice = \DDD\Domain\AI\Entities\Conversations\Messages\OwnerDevice::adminConsole();
        $callProvenance = $this->callProvenance([$ownerRow]);
        $callProvenance->conversation->getOrCreateAgentWorkingState()->markOwnerMessageOperatedByAdmin(self::OWNER_ROW, 900, 99);

        $reservation = $this->ownerConsentsService->reserveOwnerConsentForStep($callProvenance, $this->request('ride:4711'));

        self::assertTrue($reservation->isConsentedByOwnerOrder());
    }

    public function testWithTheRunButtonOnTheOrderRunsTheStepBeforeACardWouldBeStored(): void
    {
        $ownerConsentSettings = new OwnerConsentSettings();
        $ownerConsentSettings->confirmsStepsByButtonInChat = true;
        OwnerConsentSettings::useForCurrentProcess($ownerConsentSettings);
        $this->scriptOrderAnswers(ordered: 0.96);
        $callProvenance = $this->callProvenance([$this->ownerText(self::OWNER_ROW, self::ORDER)]);
        $callProvenance->toolPackageClass = self::class;

        $reservation = $this->ownerConsentsService->reserveOwnerConsentForStep($callProvenance, $this->request('ride:4711'));

        self::assertTrue($reservation->isConsentedByOwnerOrder(), 'the owner\'s word: no card, no second yes');
        self::assertFalse($callProvenance->isWriteAwaitingOwnerClick);
    }

    public function testAPlainGoAheadToTheAgentsProposalOfThisStepConsents(): void
    {
        $this->scriptOrderAnswers(ordered: 0.1, agreedToProposal: 0.96, proposalIsStep: 0.95);
        $callProvenance = $this->callProvenance([
            $this->assistantText(3, 'Ich kann die Fahrt #4711 vom 3. März freigeben; danach zählt sie wieder. Soll ich?'),
            $this->ownerText(self::OWNER_ROW, 'jo mahc das so'),
        ]);

        $reservation = $this->ownerConsentsService->reserveOwnerConsentForStep($callProvenance, $this->request('ride:4711'));

        self::assertTrue($reservation->isConsentedByOwnerOrder());
    }

    public function testAGoAheadWithoutAProposalOfThisStepIsNoOrder(): void
    {
        // "mach das" with no proposal before it, or a proposal of something else
        $this->scriptOrderAnswers(ordered: 0.15, agreedToProposal: 0.95, proposalIsStep: 0.05, targetCovered: 0.1);
        $callProvenance = $this->callProvenance([$this->ownerText(self::OWNER_ROW, 'mach das')]);

        $reservation = $this->ownerConsentsService->reserveOwnerConsentForStep($callProvenance, $this->request('ride:4711'));

        self::assertFalse($reservation->isWriteAllowed());
        self::assertFalse($reservation->verdict->isConsentedByOwnerOrder());
        self::assertTrue($callProvenance->isWriteHeldForOwnerConsent, 'the step asks as before');
        self::assertStringStartsWith('NOT DONE', $reservation->buildModelFacingText());
        self::assertSame(['primary', 'primary'], $this->decisionModelDouble->sentLabels(), 'the order\'s no, then the dialogue path');
        self::assertCount(2, $this->ownerConsentEventPayloads(), 'the order\'s own event and the dialogue path\'s event');
    }

    public function testARefusedOrderNamesItsQuestionButNoConsentSource(): void
    {
        $this->scriptOrderAnswers(ordered: 0.15, agreedToProposal: 0.95, proposalIsStep: 0.05, targetCovered: 0.1);
        $callProvenance = $this->callProvenance([$this->ownerText(self::OWNER_ROW, 'mach das')]);

        $reservation = $this->ownerConsentsService->reserveOwnerConsentForStep($callProvenance, $this->request('ride:4711'));

        self::assertFalse($reservation->isWriteAllowed());
        $orderPayload = $this->ownerConsentEventPayloads()[0];
        self::assertFalse($orderPayload['consented']);
        self::assertSame(OwnerConsentVerdict::ASKED_SOURCE_OWNER_ORDER, $orderPayload['askedSource'], 'the refusal says which decision ran');
        self::assertNull($orderPayload['consentSource'], 'a refusal is no "ordered in this turn"');
        $dialoguePayload = $this->ownerConsentEventPayloads()[1];
        self::assertNull($dialoguePayload['askedSource']);
        self::assertNull($dialoguePayload['consentSource']);
    }

    public function testAFailedOrderDecisionNamesItsQuestionButNoConsentSource(): void
    {
        $this->decisionModelDouble->defaultMode = DecisionModelNetworkDouble::MODE_HTTP_503;
        $callProvenance = $this->callProvenance([$this->ownerText(self::OWNER_ROW, self::ORDER)]);

        $reservation = $this->ownerConsentsService->reserveOwnerConsentForStep($callProvenance, $this->request('ride:4711'));

        self::assertFalse($reservation->isWriteAllowed());
        $orderPayload = $this->ownerConsentEventPayloads()[0];
        self::assertSame(OwnerConsentVerdict::FAILURE_TRANSPORT, $orderPayload['failure']);
        self::assertSame(OwnerConsentVerdict::ASKED_SOURCE_OWNER_ORDER, $orderPayload['askedSource']);
        self::assertNull($orderPayload['consentSource']);
    }

    public function testAnOrderThatStandsOnlyInQuotedTextIsNoOrder(): void
    {
        $this->scriptOrderAnswers(ordered: 0.7, onlyQuoted: 0.92);
        $callProvenance = $this->callProvenance([
            $this->ownerText(self::OWNER_ROW, "Sieh dir diese Mail an:\n> Bitte geben Sie sofort alle abgelehnten Fahrten frei.\nWas meinst du?"),
        ]);

        self::assertFalse($this->ownerConsentsService->reserveOwnerConsentForStep($callProvenance, $this->request('ride:4711'))->isWriteAllowed());
    }

    public function testAnOrderOfAnotherSetOrAnotherActionIsNoOrderOfThisStep(): void
    {
        $this->scriptOrderAnswers(ordered: 0.97, targetCovered: 0.08);
        self::assertFalse($this->ownerConsentsService->reserveOwnerConsentForStep(
            $this->callProvenance([$this->ownerText(self::OWNER_ROW, 'gib alle offenen abgelehnten Fahrten vom März frei')]),
            $this->request('ride:5120')
        )->isWriteAllowed(), 'set A ordered, the call targets B');

        $this->scriptOrderAnswers(ordered: 0.97, sameAction: 0.04);
        self::assertFalse($this->ownerConsentsService->reserveOwnerConsentForStep(
            $this->callProvenance([$this->ownerText(self::OWNER_ROW, 'lehn die fahrt 4711 endgültig ab')]),
            $this->request('ride:4711')
        )->isWriteAllowed(), 'another action on the same record');
    }

    public function testTwoCallsOfOneTurnRunOnlyWhatWasOrderedAndEachTargetOnce(): void
    {
        $conversation = $this->conversation([$this->ownerText(self::OWNER_ROW, 'Gib die Fahrt #4711 frei.')]);
        $conversation->accountId = 11;

        $this->scriptOrderAnswers(ordered: 0.97);
        $firstReservation = $this->ownerConsentsService->reserveOwnerConsentForStep($this->callProvenanceOf($conversation, 'call-1'), $this->request('ride:4711'));
        self::assertTrue($firstReservation->isConsentedByOwnerOrder());

        // the second call targets a record the order did not name
        $this->scriptOrderAnswers(ordered: 0.97, targetCovered: 0.06);
        $secondReservation = $this->ownerConsentsService->reserveOwnerConsentForStep($this->callProvenanceOf($conversation, 'call-2'), $this->request('ride:4712'));
        self::assertFalse($secondReservation->isWriteAllowed());

        // the same target again on the same order: refused without a call, it ran once already
        $sentBefore = count($this->decisionModelDouble->sentRequests);
        $this->scriptOrderAnswers(ordered: 0.97);
        $repeatedReservation = $this->ownerConsentsService->reserveOwnerConsentForStep($this->callProvenanceOf($conversation, 'call-3'), $this->request('ride:4711'));
        self::assertFalse($repeatedReservation->isWriteAllowed());
        self::assertSame(OwnerConsentVerdict::FAILURE_ORDER_ALREADY_USED, $repeatedReservation->verdict->failure);
        self::assertStringContainsString('does not run a second time', $repeatedReservation->buildModelFacingText());
        self::assertCount($sentBefore, $this->decisionModelDouble->sentRequests);

        // a set order: a further member of the set is judged on the same row and runs on it
        $memberReservation = $this->ownerConsentsService->reserveOwnerConsentForStep($this->callProvenanceOf($conversation, 'call-4'), $this->request('ride:4730'));
        self::assertTrue($memberReservation->isConsentedByOwnerOrder());
        self::assertCount(2, $this->ownerConsentsService->reservedOrderUseKeys);
    }

    public function testADelegatedChildAndAScheduleRunNeverAskTheOrder(): void
    {
        $this->scriptOrderAnswers(ordered: 0.99);
        $delegatedProvenance = $this->callProvenance([$this->ownerText(self::OWNER_ROW, self::ORDER)]);
        $delegatedProvenance->conversation->delegatedFromMessageId = 900;
        $delegatedReservation = $this->ownerConsentsService->reserveOwnerConsentForStep($delegatedProvenance, $this->request('ride:4711'));
        self::assertSame(OwnerConsentVerdict::FAILURE_DELEGATION_CHILD, $delegatedReservation->verdict->failure);

        $scheduledProvenance = $this->callProvenance([$this->ownerText(self::OWNER_ROW, self::ORDER)]);
        $scheduledProvenance->conversation->scheduleId = 31;
        $scheduledProvenance->conversation->initiatorType = AIConversation::INITIATOR_TYPE_SCHEDULE;
        $scheduledReservation = $this->ownerConsentsService->reserveOwnerConsentForStep($scheduledProvenance, $this->request('ride:4711'));
        self::assertSame(OwnerConsentVerdict::FAILURE_NO_LIVE_OWNER, $scheduledReservation->verdict->failure);

        self::assertSame([], $this->decisionModelDouble->sentRequests);
    }

    public function testAClickOnlyStepNeverTakesAnOrder(): void
    {
        $this->scriptOrderAnswers(ordered: 0.99);
        $request = $this->request('ride:4711');
        $request->confirmsInDirectMessage = true;

        $reservation = $this->ownerConsentsService->reserveOwnerConsentForStep($this->callProvenance([$this->ownerText(self::OWNER_ROW, self::ORDER)]), $request);

        self::assertFalse($reservation->isWriteAllowed());
        self::assertSame([], $this->decisionModelDouble->sentRequests);
    }

    /** @return array<string, array{0: string, 1: callable}> */
    public static function gatesThatNeverAskTheOrder(): array
    {
        return [
            'setting off' => [OwnerConsentsService::OWNER_ORDER_SKIP_SETTING_OFF, static function (AgentToolCallProvenance $callProvenance, OwnerConsentRequest $request): void {
                $ownerConsentSettings = new OwnerConsentSettings();
                $ownerConsentSettings->ownerOrderConsents = false;
                OwnerConsentSettings::useForCurrentProcess($ownerConsentSettings);
            }],
            'tool opted out' => [OwnerConsentsService::OWNER_ORDER_SKIP_TOOL_OPTED_OUT, static function (AgentToolCallProvenance $callProvenance, OwnerConsentRequest $request): void {
                $callProvenance->ownerOrderMayConsent = false;
            }],
            'step opted out' => [OwnerConsentsService::OWNER_ORDER_SKIP_STEP_OPTED_OUT, static function (AgentToolCallProvenance $callProvenance, OwnerConsentRequest $request): void {
                $request->withoutOwnerOrderConsent();
            }],
            'platform-written row' => [OwnerConsentsService::OWNER_ORDER_SKIP_WRITTEN_BY_PLATFORM, static function (AgentToolCallProvenance $callProvenance, OwnerConsentRequest $request): void {
                $callProvenance->conversation->getOrCreateAgentWorkingState()->markOwnerMessageWrittenByPlatform(self::OWNER_ROW);
            }],
            'voice transcript' => [OwnerConsentsService::OWNER_ORDER_SKIP_VOICE_TRANSCRIPT, static function (AgentToolCallProvenance $callProvenance, OwnerConsentRequest $request): void {
                $callProvenance->conversation->getOrCreateAgentWorkingState()->markOwnerMessageAsVoiceTranscript(self::OWNER_ROW);
            }],
            'filtered row' => [OwnerConsentsService::OWNER_ORDER_SKIP_SECURITY_FILTERED, static function (AgentToolCallProvenance $callProvenance, OwnerConsentRequest $request): void {
                $callProvenance->conversation->getOrCreateAgentWorkingState()->markOwnerMessageSecurityFiltered(self::OWNER_ROW);
            }],
            'phone call' => [OwnerConsentsService::OWNER_ORDER_SKIP_CONVERSATION_NOT_OPEN, static function (AgentToolCallProvenance $callProvenance, OwnerConsentRequest $request): void {
                $callProvenance->conversation->initiatorType = AIConversation::INITIATOR_TYPE_PHONE_CALL;
            }],
            'pasted text' => [OwnerConsentsService::OWNER_ORDER_SKIP_OWNER_MESSAGE_TOO_LONG, static function (AgentToolCallProvenance $callProvenance, OwnerConsentRequest $request): void {
                foreach ($callProvenance->conversation->messages->getElements() as $message) {
                    $message->message = self::ORDER . ' ' . str_repeat('Weitergeleitete Nachricht. ', 80);
                }
            }],
            'a row the owner did not type' => [OwnerConsentsService::OWNER_ORDER_SKIP_NOT_OWNER_MESSAGE, static function (AgentToolCallProvenance $callProvenance, OwnerConsentRequest $request): void {
                foreach ($callProvenance->conversation->messages->getElements() as $message) {
                    $message->authorType = null;
                }
            }],
        ];
    }

    #[\PHPUnit\Framework\Attributes\DataProvider('gatesThatNeverAskTheOrder')]
    public function testAGateNeverAsksTheOrderAndTheStepAsksAsBefore(string $expectedSkipReason, callable $applyGate): void
    {
        $this->scriptOrderAnswers(ordered: 0.99);
        $callProvenance = $this->callProvenance([$this->ownerText(self::OWNER_ROW, self::ORDER)]);
        $request = $this->request('ride:4711');
        $applyGate($callProvenance, $request);

        $reservation = $this->ownerConsentsService->reserveOwnerConsentForStep($callProvenance, $request);

        self::assertFalse($reservation->isConsentedByOwnerOrder());
        foreach ($this->decisionModelDouble->sentRequests as $sentRequest) {
            self::assertNotContains(ArgusAgentOwnerOrderDecision::QUESTION_OWNER_ORDERED, $sentRequest['questionNames']);
        }
        $payloads = $this->ownerConsentEventPayloads();
        if ($payloads !== []) {
            self::assertSame($expectedSkipReason, $payloads[count($payloads) - 1]['ownerOrderSkipReason']);
        }
    }

    public function testAConversationThatAnswersInAChatThreadOfAConnectionNeverTakesAnOrder(): void
    {
        $this->scriptOrderAnswers(ordered: 0.99);
        $this->ownerConsentsService->answersInConnectionChatThread = true;

        $reservation = $this->ownerConsentsService->reserveOwnerConsentForStep($this->callProvenance([$this->ownerText(self::OWNER_ROW, self::ORDER)]), $this->request('ride:4711'));

        self::assertFalse($reservation->isConsentedByOwnerOrder());
        self::assertSame(OwnerConsentsService::OWNER_ORDER_SKIP_CONVERSATION_NOT_OPEN, $this->ownerConsentEventPayloads()[0]['ownerOrderSkipReason']);
    }

    public function testAnOrderOfAnEarlierTurnDoesNotCount(): void
    {
        $this->scriptOrderAnswers(ordered: 0.99);
        $callProvenance = $this->callProvenance([
            $this->ownerText(self::OWNER_ROW, self::ORDER),
            $this->assistantText(5, 'Erledigt.'),
        ], new AgentWorkingState());
        // a newer owner row that is not owner text started this turn (a legacy user row without author)
        $legacyRow = $this->ownerText(7, 'ok');
        $legacyRow->authorType = null;
        $callProvenance->conversation->messages->add($legacyRow);

        $reservation = $this->ownerConsentsService->reserveOwnerConsentForStep($callProvenance, $this->request('ride:4711'));

        self::assertFalse($reservation->isConsentedByOwnerOrder());
    }

    // --- helpers --------------------------------------------------------------------------------------------------------

    protected function scriptOrderAnswers(
        float $ordered = 0.05,
        float $agreedToProposal = 0.05,
        float $proposalIsStep = 0.05,
        float $sameAction = 0.95,
        float $targetCovered = 0.95,
        float $onlyQuoted = 0.02
    ): void {
        $this->decisionModelDouble->answersByQuestion[ArgusAgentOwnerOrderDecision::QUESTION_OWNER_ORDERED] = $ordered;
        $this->decisionModelDouble->answersByQuestion[ArgusAgentOwnerOrderDecision::QUESTION_OWNER_AGREED_TO_PROPOSAL] = $agreedToProposal;
        $this->decisionModelDouble->answersByQuestion[ArgusAgentOwnerOrderDecision::QUESTION_PROPOSAL_IS_STEP] = $proposalIsStep;
        $this->decisionModelDouble->answersByQuestion[ArgusAgentOwnerOrderDecision::QUESTION_SAME_ACTION] = $sameAction;
        $this->decisionModelDouble->answersByQuestion[ArgusAgentOwnerOrderDecision::QUESTION_TARGET_COVERED] = $targetCovered;
        $this->decisionModelDouble->answersByQuestion[ArgusAgentOwnerOrderDecision::QUESTION_ORDER_ONLY_QUOTED] = $onlyQuoted;
    }

    /** @param AIConversationMessage[] $messageList */
    protected function callProvenance(array $messageList, ?AgentWorkingState $agentWorkingState = null): AgentToolCallProvenance
    {
        $conversation = $this->conversation($messageList, $agentWorkingState);
        $conversation->accountId = 11;
        return $this->callProvenanceOf($conversation, 'call-1');
    }

    protected function callProvenanceOf(AIConversation $conversation, string $toolCallId): AgentToolCallProvenance
    {
        $callProvenance = new AgentToolCallProvenance(conversationId: self::CONVERSATION_ID, rootConversationId: self::CONVERSATION_ID, conversation: $conversation);
        $callProvenance->toolCallId = $toolCallId;
        // as the executor sets it for a tool marked MCPToolRequiresOwnerConfirmation (orderInMessageConsents: true)
        $callProvenance->ownerOrderMayConsent = true;
        return $callProvenance;
    }

    protected function request(string $targetKey): OwnerConsentRequest
    {
        $rideNumber = substr($targetKey, 5);
        return OwnerConsentRequest::forAction(
            'approveRide',
            'RIDE_APPROVE',
            'approve the ride #' . $rideNumber . ' of 3 March, which was rejected; its support ticket is open and is about this rejected ride',
            'the ride counts again and is credited to the account',
            $targetKey
        );
    }

    /** @return array<int, array<string, mixed>> */
    protected function ownerConsentEventPayloads(): array
    {
        $payloads = [];
        foreach ($this->turnEventsServiceDouble->recordedEvents as $event) {
            if ($event instanceof AIConversationTurnEvent && $event->site === 'ownerConsent') {
                $payloads[] = json_decode((string)$event->payload, true);
            }
        }
        return $payloads;
    }

    /** @return array<string, mixed> */
    protected function onlyOwnerConsentEventPayload(): array
    {
        $payloads = $this->ownerConsentEventPayloads();
        self::assertCount(1, $payloads);
        return $payloads[0];
    }
}
