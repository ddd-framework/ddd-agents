<?php

declare(strict_types=1);

namespace DDD\Tests\Agents\Domain\AI\Entities\Conversations\TraceEvents;

use DDD\Domain\AI\Entities\Conversations\TraceEvents\AIConversationTraceEvent;
use DDD\Tests\Agents\Support\UnitTestCase;

/**
 * The bounded payload of a trace event ({@see AIConversationTraceEvent::setPayloadArray()}): an oversized payload is
 * kept as the first bytes of its JSON text under `cut`, beside the correlation ids, as valid JSON within
 * {@see AIConversationTraceEvent::PAYLOAD_MAX_BYTES}. Call 32 (2026-12-02) stored a `session.started` whose cut text was
 * the cut document of the attempt before, nested in itself one escaping level per attempt.
 */
class AIConversationTraceEventPayloadTest extends UnitTestCase
{
    public function testAnOversizedPayloadFullOfEscapesIsCutFromItsOwnTextNeverNested(): void
    {
        // a briefing as `session.started` carries it: quotes, backslashes and line breaks, each escaped twice once cut
        $instructions = str_repeat("You are \"Rudi\".\nSay \\\"du\\\" — never \"Sie\".\n", 400);
        $payload = ['type' => 'session.started', 'session' => ['id' => 'live_u1_session', 'model' => 'gpt-live-1', 'instructions' => $instructions]];

        $traceEvent = AIConversationTraceEvent::create(
            source: AIConversationTraceEvent::SOURCE_VOICE_PROVIDER,
            eventType: 'session.started',
            eventKey: 'call:32:session.started:pevent_1',
            payload: $payload,
            correlationIds: ['delegationId' => null]
        );

        static::assertTrue($traceEvent->truncated);
        static::assertSame(strlen((string)json_encode($payload, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE)), $traceEvent->originalLength);
        static::assertLessThanOrEqual(AIConversationTraceEvent::PAYLOAD_MAX_BYTES, strlen((string)$traceEvent->payload));
        $storedDocument = $traceEvent->getPayloadArray();
        static::assertSame(['correlationIds', 'cut'], array_keys($storedDocument));
        static::assertStringStartsWith('{"type":"session.started","session":{"id":"live_u1_session","model":"gpt-live-1"', $storedDocument['cut']);
        static::assertStringNotContainsString('correlationIds', $storedDocument['cut'], 'the cut text is the payload, not an earlier cut document');
        static::assertGreaterThan(1000, strlen($storedDocument['cut']));
    }

    public function testTheCorrelationIdsStayReadableBesideTheCut(): void
    {
        $traceEvent = AIConversationTraceEvent::create(
            source: AIConversationTraceEvent::SOURCE_VOICE_PROVIDER,
            eventType: 'session.delegation.created',
            eventKey: 'call:32:session.delegation.created:pevent_2',
            payload: ['text' => str_repeat('"quoted" ', 3000)],
            correlationIds: ['delegationId' => 'item_1']
        );

        $storedDocument = $traceEvent->getPayloadArray();
        static::assertSame(['delegationId' => 'item_1'], $storedDocument['correlationIds']);
        static::assertStringStartsWith('{"correlationIds":{"delegationId":"item_1"},"text":"\"quoted\" ', $storedDocument['cut']);
        static::assertLessThanOrEqual(AIConversationTraceEvent::PAYLOAD_MAX_BYTES, strlen((string)$traceEvent->payload));
    }

    public function testAPayloadWithinTheLimitIsKeptWhole(): void
    {
        $traceEvent = AIConversationTraceEvent::create(
            source: AIConversationTraceEvent::SOURCE_VOICE_WORKER,
            eventType: 'provider.sideband_closed',
            eventKey: 'call:32:provider.sideband_closed:w1:1',
            payload: ['closeCode' => 1006]
        );

        static::assertFalse($traceEvent->truncated);
        static::assertSame(['closeCode' => 1006], $traceEvent->getPayloadArray());
    }
}
