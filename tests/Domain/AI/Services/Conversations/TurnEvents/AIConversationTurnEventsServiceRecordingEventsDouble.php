<?php

declare(strict_types=1);

namespace DDD\Tests\Agents\Domain\AI\Services\Conversations\TurnEvents;

use DDD\Domain\AI\Entities\Conversations\AIConversation;
use DDD\Domain\AI\Services\Conversations\OutboundCalls\AgentOutboundCallCountsService;
use DDD\Domain\AI\Services\Conversations\TurnEvents\AIConversationTurnEventsService;

/** The turn events service recording the events it would write, with the test's counts service; no database. */
class AIConversationTurnEventsServiceRecordingEventsDouble extends AIConversationTurnEventsService
{
    /** @var array<int, array<string, mixed>> kind, site, initiatorMessageIndex, subject, payload of each event */
    public array $recordedEvents = [];

    public ?AgentOutboundCallCountsServiceWithFixedCallsDouble $agentOutboundCallCountsService = null;

    public function recordEventOfConversation(
        AIConversation $conversation,
        string $kind,
        ?string $site,
        ?int $initiatorMessageIndex,
        ?string $subject,
        ?string $requestId,
        array $payload,
        ?string $runToken = null,
        ?int $elapsedMs = null,
        ?string $arm = null,
        ?string $subjectFallback = null
    ): void {
        $this->recordedEvents[] = ['kind' => $kind, 'site' => $site, 'initiatorMessageIndex' => $initiatorMessageIndex, 'subject' => $subject, 'payload' => $payload];
    }

    protected function getAgentOutboundCallCountsService(): AgentOutboundCallCountsService
    {
        return $this->agentOutboundCallCountsService ?? new AgentOutboundCallCountsServiceWithFixedCallsDouble();
    }
}
