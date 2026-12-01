<?php

declare(strict_types=1);

namespace DDD\Tests\Agents\Voice\Domain\AI\Services\Voice\SessionWorker;

use DDD\Domain\AI\Entities\Voice\Calls\AgentVoiceCall;
use DDD\Domain\AI\Services\Voice\AgentVoiceSessionContextsService;
use DDD\Infrastructure\Base\DateTime\DateTime;
use DDD\Infrastructure\Services\DDDService;

/**
 * The rescue of a silent opening, from the watcher tick (every 2 s): while neither side has spoken, the call's opening
 * order goes out again, unconditional — at the second tick as `session.instructions.append`, at the fourth as
 * `session.commentary.append` — and never after the model or the caller spoke, never from a worker that attached to a
 * call that has run for a while. The conditional request before it ("If you have NOT opened the call yet …") left
 * gpt-live-1 silent in 12 of 12 measured sessions.
 */
class AgentLiveVoiceSessionOpeningRequestTest extends AgentLiveVoiceSessionWorkerTestCase
{
    public function testASilentOpeningGetsTheOpeningOrderAgainAtTheSecondTick(): void
    {
        $worker = $this->buildWorkerWithConversation();
        $sidebandWebSocket = new RecordingSidebandWebSocket();
        $worker->setWorkerState('sessionStartedReceived', true);
        $agentVoiceCall = static::buildYoungCall();

        $this->runWatcherTicks($worker, $agentVoiceCall, $sidebandWebSocket, 1);
        static::assertSame([], $sidebandWebSocket->findSentClientEventsOfType('session.instructions.append'));

        $this->runWatcherTicks($worker, $agentVoiceCall, $sidebandWebSocket, 1);

        $openingRequests = $sidebandWebSocket->findSentClientEventsOfTypeWithoutEventIds('session.instructions.append');
        static::assertCount(1, $openingRequests);
        static::assertNull($openingRequests[0]['delegation_id']);
        static::assertStringStartsWith('Start of the call: you speak first, right now', $openingRequests[0]['content']);
        static::assertStringNotContainsString('If you have NOT opened', $openingRequests[0]['content'], 'gpt-live-1 follows the "say nothing" half');
        static::assertSame(
            $this->getVoiceSessionContextsService()->buildOpeningRequestInstruction($agentVoiceCall),
            $openingRequests[0]['content'],
            'word for word the opening row the session was created with'
        );
        static::assertSame([], $sidebandWebSocket->findSentClientEventsOfType('session.commentary.append'));
    }

    public function testAStillSilentLineGetsTheOrderOnceMoreAsCommentaryAndThenNothing(): void
    {
        $worker = $this->buildWorkerWithConversation();
        $sidebandWebSocket = new RecordingSidebandWebSocket();
        $worker->setWorkerState('sessionStartedReceived', true);
        $agentVoiceCall = static::buildYoungCall();

        $this->runWatcherTicks($worker, $agentVoiceCall, $sidebandWebSocket, 3);
        static::assertSame([], $sidebandWebSocket->findSentClientEventsOfType('session.commentary.append'));

        $this->runWatcherTicks($worker, $agentVoiceCall, $sidebandWebSocket, 6);

        static::assertCount(1, $sidebandWebSocket->findSentClientEventsOfType('session.instructions.append'));
        $commentaryRequests = $sidebandWebSocket->findSentClientEventsOfTypeWithoutEventIds('session.commentary.append');
        static::assertCount(1, $commentaryRequests, 'two requests per call at most');
        static::assertNull($commentaryRequests[0]['delegation_id']);
        static::assertStringStartsWith('Start of the call: you speak first, right now', $commentaryRequests[0]['content']);
        static::assertCount(1, $worker->findVoiceLogLinesContaining('opening still silent'));
    }

    public function testNoSecondRequestOnceTheModelOpenedTheCall(): void
    {
        $worker = $this->buildWorkerWithConversation();
        $sidebandWebSocket = new RecordingSidebandWebSocket();
        $worker->setWorkerState('sessionStartedReceived', true);
        $agentVoiceCall = static::buildYoungCall();

        $this->runWatcherTicks($worker, $agentVoiceCall, $sidebandWebSocket, 2);
        $worker->receiveSessionEvent($agentVoiceCall, $sidebandWebSocket, static::buildTranscriptDelta('assistant', 'Hey, I am here. What is this about?', 4000, 6000));
        $this->runWatcherTicks($worker, $agentVoiceCall, $sidebandWebSocket, 5);

        static::assertCount(1, $sidebandWebSocket->findSentClientEventsOfType('session.instructions.append'));
        static::assertSame([], $sidebandWebSocket->findSentClientEventsOfType('session.commentary.append'));
    }

    public function testNoRequestOnceTheAgentHasSpoken(): void
    {
        $worker = $this->buildWorkerWithConversation();
        $sidebandWebSocket = new RecordingSidebandWebSocket();
        $worker->setWorkerState('sessionStartedReceived', true);
        $worker->setWorkerState('agentHasSpoken', true);

        $this->runWatcherTicks($worker, static::buildYoungCall(), $sidebandWebSocket, 6);

        static::assertSame([], $sidebandWebSocket->findSentClientEventsOfType('session.instructions.append'));
        static::assertSame([], $sidebandWebSocket->findSentClientEventsOfType('session.commentary.append'));
    }

    public function testNoRequestOnceTheCallerHasSpoken(): void
    {
        $worker = $this->buildWorkerWithConversation();
        $sidebandWebSocket = new RecordingSidebandWebSocket();
        $worker->setWorkerState('sessionStartedReceived', true);
        $agentVoiceCall = static::buildYoungCall();

        $worker->receiveSessionEvent($agentVoiceCall, $sidebandWebSocket, static::buildTranscriptDelta('user', 'Hallo?', 1000, 1500));
        $this->runWatcherTicks($worker, $agentVoiceCall, $sidebandWebSocket, 6);

        static::assertSame([], $sidebandWebSocket->findSentClientEventsOfType('session.instructions.append'), 'the model answers the caller');
        static::assertSame([], $sidebandWebSocket->findSentClientEventsOfType('session.commentary.append'));
    }

    public function testAWorkerThatAttachedToAnOlderCallSendsNoRequest(): void
    {
        $worker = $this->buildWorkerWithConversation();
        $sidebandWebSocket = new RecordingSidebandWebSocket();
        $worker->setWorkerState('sessionStartedReceived', true);
        $agentVoiceCall = static::buildRunningCall();
        $agentVoiceCall->startedAt = DateTime::fromTimestamp(time() - 60);

        $this->runWatcherTicks($worker, $agentVoiceCall, $sidebandWebSocket, 6);

        static::assertSame([], $sidebandWebSocket->findSentClientEventsOfType('session.instructions.append'), 'the model may have opened before this worker listened');
        static::assertSame([], $sidebandWebSocket->findSentClientEventsOfType('session.commentary.append'));
    }

    public function testNoRequestBeforeTheSessionStarted(): void
    {
        $worker = $this->buildWorkerWithConversation();
        $sidebandWebSocket = new RecordingSidebandWebSocket();

        $this->runWatcherTicks($worker, static::buildYoungCall(), $sidebandWebSocket, 3);

        static::assertSame([], $sidebandWebSocket->findSentClientEventsOfType('session.instructions.append'));
    }

    public function testACallTheAgentStartedIsOpenedWithItsOwnOrder(): void
    {
        $agentVoiceCall = static::buildYoungCall();
        $agentVoiceCall->direction = AgentVoiceCall::DIRECTION_OUTBOUND;

        $openingRequestText = $this->getVoiceSessionContextsService()->buildOpeningRequestInstruction($agentVoiceCall);

        static::assertStringStartsWith('Start of the call: you speak first, right now', $openingRequestText);
        static::assertStringContainsString('say why you are calling', $openingRequestText);
    }

    /** A running call that started three seconds ago: the worker attached right after the session's creation. */
    protected static function buildYoungCall(): AgentVoiceCall
    {
        $agentVoiceCall = static::buildRunningCall();
        $agentVoiceCall->direction = AgentVoiceCall::DIRECTION_INBOUND;
        $agentVoiceCall->startedAt = DateTime::fromTimestamp(time() - 3);

        return $agentVoiceCall;
    }

    protected function getVoiceSessionContextsService(): AgentVoiceSessionContextsService
    {
        /** @var AgentVoiceSessionContextsService $agentVoiceSessionContextsService */
        $agentVoiceSessionContextsService = DDDService::instance()->getService(AgentVoiceSessionContextsService::class);

        return $agentVoiceSessionContextsService;
    }

    protected function runWatcherTicks(
        StagedAgentLiveVoiceSessionsService $worker,
        AgentVoiceCall $agentVoiceCall,
        RecordingSidebandWebSocket $sidebandWebSocket,
        int $tickCount
    ): void {
        for ($tickNumber = 0; $tickNumber < $tickCount; $tickNumber++) {
            $worker->runWatcherTickOn($agentVoiceCall, $sidebandWebSocket);
        }
    }
}
