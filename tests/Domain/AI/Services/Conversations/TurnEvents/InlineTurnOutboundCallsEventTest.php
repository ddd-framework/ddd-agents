<?php

declare(strict_types=1);

namespace DDD\Tests\Agents\Domain\AI\Services\Conversations\TurnEvents;

use DDD\Domain\AI\Entities\Conversations\Agent\AgentRun;
use DDD\Domain\AI\Entities\Conversations\AIConversation;
use DDD\Domain\AI\Entities\Conversations\Messages\AIConversationMessage;
use DDD\Domain\AI\Entities\Conversations\Messages\AIConversationMessages;
use DDD\Domain\AI\Entities\Conversations\TurnEvents\AIConversationTurnEvent;
use DDD\Tests\Agents\Support\UnitTestCase;

/**
 * A turn driven inline (`app:agent:chat`, an evaluation, the HTTP sync drive) writes no `turnEnd`; its calls of outside
 * services land in an `outboundCalls` event keyed on the turn's initiator, which `app:agent:inspect --outbound-calls`
 * reads beside the `turnEnd` of worker turns.
 */
class InlineTurnOutboundCallsEventTest extends UnitTestCase
{
    protected const array DRIVE_CALLS = ['clouddrive' => ['calls' => 3, 'memoHits' => 1, 'routes' => ['GET /spaces/{id}/resolve' => 2]]];

    public function testAnInlineTurnWithOutsideCallsRecordsThemUnderTheTurnsInitiator(): void
    {
        $aIConversationTurnEventsService = $this->buildService(self::DRIVE_CALLS);

        $aIConversationTurnEventsService->recordOutboundCallsEventOfSyncRun(AgentRun::forTurnEntry(), $this->buildConversation(42));

        self::assertSame([[
            'kind' => AIConversationTurnEvent::KIND_OUTBOUND_CALLS,
            'site' => 'turn',
            'initiatorMessageIndex' => 4,
            'subject' => 'sync',
            'payload' => ['outboundCalls' => self::DRIVE_CALLS],
        ]], $aIConversationTurnEventsService->recordedEvents);
    }

    public function testNothingIsRecordedWithoutCallsOrForATransientConversation(): void
    {
        $withoutCalls = $this->buildService(null);
        $withoutCalls->recordOutboundCallsEventOfSyncRun(AgentRun::forTurnEntry(), $this->buildConversation(42));
        self::assertSame([], $withoutCalls->recordedEvents);

        $transient = $this->buildService(self::DRIVE_CALLS);
        $transient->recordOutboundCallsEventOfSyncRun(AgentRun::forTurnEntry(), $this->buildConversation(null));
        self::assertSame([], $transient->recordedEvents);
    }

    public function testTheKindIsAlwaysOnTelemetryAndNoTurnEnd(): void
    {
        self::assertContains(AIConversationTurnEvent::KIND_OUTBOUND_CALLS, AIConversationTurnEvent::KINDS);
        self::assertContains(AIConversationTurnEvent::KIND_OUTBOUND_CALLS, AIConversationTurnEvent::ALWAYS_ON_KINDS);
        self::assertNotSame(AIConversationTurnEvent::KIND_TURN_END, AIConversationTurnEvent::KIND_OUTBOUND_CALLS);
    }

    /** @param array<string, mixed>|null $outboundCalls */
    protected function buildService(?array $outboundCalls): AIConversationTurnEventsServiceRecordingEventsDouble
    {
        /** @var AIConversationTurnEventsServiceRecordingEventsDouble $aIConversationTurnEventsService */
        $aIConversationTurnEventsService = self::instantiateWithoutConstructor(AIConversationTurnEventsServiceRecordingEventsDouble::class);
        $aIConversationTurnEventsService->agentOutboundCallCountsService = new AgentOutboundCallCountsServiceWithFixedCallsDouble();
        $aIConversationTurnEventsService->agentOutboundCallCountsService->outboundCalls = $outboundCalls;
        return $aIConversationTurnEventsService;
    }

    protected function buildConversation(?int $conversationId): AIConversation
    {
        $conversation = AIConversation::newInstance();
        if ($conversationId !== null) {
            $conversation->id = $conversationId;
        }
        $conversation->messages = new AIConversationMessages();
        $ownerMessage = new AIConversationMessage();
        $ownerMessage->indexInConversation = 4;
        $ownerMessage->role = AIConversationMessage::ROLE_USER;
        $ownerMessage->authorType = AIConversationMessage::AUTHOR_USER;
        $ownerMessage->message = 'Find the contract in the drive';
        $conversation->messages->add($ownerMessage);
        return $conversation;
    }
}
