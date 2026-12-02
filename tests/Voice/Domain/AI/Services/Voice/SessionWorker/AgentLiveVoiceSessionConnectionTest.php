<?php

declare(strict_types=1);

namespace DDD\Tests\Agents\Voice\Domain\AI\Services\Voice\SessionWorker;

use DDD\Domain\AI\Entities\Conversations\TraceEvents\AIConversationTraceEvent;
use DDD\Domain\AI\Entities\Voice\Calls\AgentVoiceCall;
use DDD\Domain\AI\Exceptions\Voice\LiveSessionGoneException;
use DDD\Domain\AI\Services\Voice\SessionWorker\AgentLiveVoiceSessionsService;
use DDD\Infrastructure\Base\DateTime\DateTime;
use DDD\Tests\Agents\Voice\Support\AgentVoiceCallFixtures;
use DDD\Infrastructure\Exceptions\InternalErrorException;
use LogicException;
use RuntimeException;

/**
 * The sideband connection: three connect attempts one second apart, then the call ends FAILED and the attach throws
 * (so Messenger retries visibly); a session the provider reports as gone is not tried again and ends with
 * {@see LiveSessionGoneException}; an opened sideband gets the fast check, the watcher and the two socket handlers; a
 * normal close of the socket, the provider's `session.closed` and a silent sideband end the call; a LOST socket (a close
 * without `session.closed`, e.g. 1006) or a stalled one is re-attached once, then the call ends as
 * {@see AgentVoiceCall::END_REASON_PROVIDER_CONNECTION_LOST} — never as a completed call.
 *
 * The connect itself is the WebSocket client's real connector ({@see \DDD\Domain\AI\Services\Voice\SessionWorker\AgentLiveVoiceSessionsService::buildSidebandWebSocketConnector()}
 * is not replaced): the scripted adapter gives an address the client refuses at once, without a network. A connect
 * that gives up already on its first attempt ends the attach without entering the loop (a stop before `run()` is lost).
 */
class AgentLiveVoiceSessionConnectionTest extends AgentLiveVoiceSessionWorkerTestCase
{
    public function testThreeConnectAttemptsThenTheCallEndsFailed(): void
    {
        $worker = $this->buildWorkerWithConversation();
        $agentVoiceCall = static::buildRunningCall();
        $worker->voiceProviderAdapter->sidebandWebSocketUrls = ['invalid-scheme://attempt-1', 'invalid-scheme://attempt-2', 'invalid-scheme://attempt-3'];

        try {
            $worker->attachToCallSession($agentVoiceCall, async: false);
            static::fail('The attach was expected to throw.');
        } catch (InternalErrorException $connectFailure) {
            static::assertSame(
                'The sideband connect to the provider scriptedLive failed for session live_session_seven after 3 attempts: Cannot connect to invalid URL (invalid-scheme://attempt-3)',
                $connectFailure->getMessage()
            );
        }

        static::assertSame([static::PROVIDER_SESSION_ID, static::PROVIDER_SESSION_ID, static::PROVIDER_SESSION_ID], $worker->voiceProviderAdapter->sidebandWebSocketUrlRequests);
        static::assertSame([1.0, 1.0], $this->scriptedEventLoop->firedOneShotTimerIntervals, 'a retry one second after each failed attempt');
        static::assertSame([
            'LIVE live_session_seven sideband connect attempt 1 failed: Cannot connect to invalid URL (invalid-scheme://attempt-1) — retrying',
            'LIVE live_session_seven sideband connect attempt 2 failed: Cannot connect to invalid URL (invalid-scheme://attempt-2) — retrying',
        ], $worker->findVoiceLogLinesContaining('sideband connect attempt'));
        static::assertSame([['callId' => static::CALL_ID, 'endReason' => AgentVoiceCall::END_REASON_FAILED]], $worker->agentVoiceCallsService->persistedCallEnds);
        static::assertSame([['conversationId' => static::CONVERSATION_ID, 'async' => true]], $worker->agentMemoriesService->curationRequests);
        static::assertSame(1, $this->scriptedEventLoop->runCount);
        static::assertSame(1, $this->scriptedEventLoop->stopCount);
        static::assertSame([SIGTERM], $this->scriptedEventLoop->removedSignals, 'the drain listener leaves the loop with the call');
        static::assertSame([], $this->scriptedEventLoop->signalListeners);
    }

    public function testAGoneSessionIsNotTriedAgain(): void
    {
        $worker = $this->buildWorkerWithConversation();
        $worker->voiceProviderAdapter->sidebandWebSocketUrls = ['invalid-scheme://attempt-1', 'invalid-scheme://' . RecordingVoiceProviderAdapter::SESSION_GONE_MARKER];

        try {
            $worker->attachToCallSession(static::buildRunningCall(), async: false);
            static::fail('The attach was expected to throw.');
        } catch (LiveSessionGoneException $sessionGone) {
            static::assertSame(
                'Session live_session_seven is gone at the provider scriptedLive — nothing to attach to: Cannot connect to invalid URL (invalid-scheme://session-gone)',
                $sessionGone->getMessage()
            );
        }

        static::assertCount(2, $worker->voiceProviderAdapter->sidebandWebSocketUrlRequests, 'no third attempt after the provider said the session is gone');
        static::assertSame([1.0], $this->scriptedEventLoop->firedOneShotTimerIntervals);
        static::assertSame([], $this->scriptedEventLoop->getWaitingOneShotTimerIntervals(), 'no retry is waiting');
        static::assertSame([['callId' => static::CALL_ID, 'endReason' => AgentVoiceCall::END_REASON_FAILED]], $worker->agentVoiceCallsService->persistedCallEnds);
    }

    public function testAConnectThatGivesUpAtOnceEndsTheAttachWithoutTheLoop(): void
    {
        $worker = $this->buildWorkerWithConversation();
        $worker->voiceProviderAdapter->sidebandWebSocketUrls = ['invalid-scheme://' . RecordingVoiceProviderAdapter::SESSION_GONE_MARKER];
        $terminationSignalHandlerBeforeTheAttach = pcntl_signal_get_handler(SIGTERM);

        try {
            $worker->attachToCallSession(static::buildRunningCall(), async: false);
            static::fail('The attach was expected to throw.');
        } catch (LiveSessionGoneException $sessionGone) {
            static::assertSame(
                'Session live_session_seven is gone at the provider scriptedLive — nothing to attach to: Cannot connect to invalid URL (invalid-scheme://session-gone)',
                $sessionGone->getMessage()
            );
        }

        static::assertSame(0, $this->scriptedEventLoop->runCount, 'the loop is not entered: it would wait for ever');
        static::assertTrue($worker->getWorkerState('eventLoopStopRequested'));
        static::assertSame([], $this->scriptedEventLoop->signalListeners, 'no SIGTERM listener is left on the loop');
        static::assertSame([SIGTERM], $this->scriptedEventLoop->removedSignals);
        static::assertSame($terminationSignalHandlerBeforeTheAttach, pcntl_signal_get_handler(SIGTERM));
        static::assertSame([], $worker->aIUsageEnvelopesService->openedEnvelopes, 'no envelope without the loop');
        static::assertSame([], $worker->aIUsageEnvelopesService->closedEnvelopes);
        static::assertCount(1, $this->leaseAndCounterCache->lockReleaseRequests, 'the lease is released');
        static::assertSame([['callId' => static::CALL_ID, 'endReason' => AgentVoiceCall::END_REASON_FAILED]], $worker->agentVoiceCallsService->persistedCallEnds);
    }

    public function testATransientFailureIsRetriedAndAGoneOneIsNot(): void
    {
        $worker = $this->buildWorkerWithConversation();
        $worker->setWorkerState('attachedAgentVoiceCall', static::buildRunningCall());
        $worker->setWorkerState('sidebandConnectAttemptCount', 1);

        $worker->retryOrGiveUpSidebandConnect(new RuntimeException('connection reset'));
        static::assertSame([1.0], $this->scriptedEventLoop->getWaitingOneShotTimerIntervals());
        static::assertNull($worker->getWorkerState('sidebandConnectFailure'));

        $sessionGoneFailure = new RuntimeException('the provider answered 404: ' . RecordingVoiceProviderAdapter::SESSION_GONE_MARKER);
        $worker->retryOrGiveUpSidebandConnect($sessionGoneFailure);
        static::assertSame([1.0], $this->scriptedEventLoop->getWaitingOneShotTimerIntervals(), 'no second retry');
        static::assertSame($sessionGoneFailure, $worker->getWorkerState('sidebandConnectFailure'));
        static::assertSame(1, $this->scriptedEventLoop->stopCount);
    }

    public function testTheThirdFailedAttemptGivesUp(): void
    {
        $worker = $this->buildWorkerWithConversation();
        $worker->setWorkerState('attachedAgentVoiceCall', static::buildRunningCall());
        $worker->setWorkerState('sidebandConnectAttemptCount', 3);
        $thirdFailure = new RuntimeException('connection reset');

        $worker->retryOrGiveUpSidebandConnect($thirdFailure);

        static::assertSame([], $this->scriptedEventLoop->getWaitingOneShotTimerIntervals());
        static::assertSame($thirdFailure, $worker->getWorkerState('sidebandConnectFailure'));
        static::assertSame(1, $this->scriptedEventLoop->stopCount);
    }

    public function testAnOpenedSidebandGetsTheTimersAndTheSocketHandlers(): void
    {
        $worker = $this->buildWorkerWithConversation();
        $worker->setWorkerState('attachedAgentVoiceCall', static::buildRunningCall());
        $sidebandWebSocket = new RecordingSidebandWebSocket();

        $worker->continueWithConnectedSideband($sidebandWebSocket);

        static::assertSame([0.5, 2.0], $this->scriptedEventLoop->getPeriodicTimerIntervals());
        static::assertSame(1, $sidebandWebSocket->countListeners('message'));
        static::assertSame(1, $sidebandWebSocket->countListeners('close'));
        static::assertSame($sidebandWebSocket, $worker->getWorkerState('sidebandWebSocketConnection'));
        $attachedEvents = $worker->aIConversationTraceEventsService->findRecordedEventsOfType('worker.attached');
        static::assertCount(1, $attachedEvents, 'written at once, not on the next tick');
        static::assertSame('call:7:worker.attached:' . $worker->getWorkerState('traceWorkerToken'), $attachedEvents[0]->eventKey);
        static::assertSame(AIConversationTraceEvent::SOURCE_VOICE_WORKER, $attachedEvents[0]->source);
    }

    public function testANormalCloseOfTheSocketHangsUpAndEndsTheCallCompleted(): void
    {
        $worker = $this->buildWorkerWithConversation();
        $worker->setWorkerState('usageEventReceived', true);
        $worker->setWorkerState('attachedAgentVoiceCall', static::buildRunningCall());

        $worker->finishCallAfterSidebandClosed(1000);

        static::assertSame([static::PROVIDER_SESSION_ID], $worker->voiceProviderAdapter->hungUpProviderSessionIds);
        static::assertSame([['callId' => static::CALL_ID, 'endReason' => AgentVoiceCall::END_REASON_COMPLETED]], $worker->agentVoiceCallsService->persistedCallEnds);
        static::assertSame(['LIVE live_session_seven sideband closed (code 1000)'], $worker->findVoiceLogLinesContaining('sideband closed'));
        static::assertSame([], static::findTraceEvents($worker, AgentLiveVoiceSessionsService::TRACE_EVENT_TYPE_PROVIDER_SIDEBAND_CLOSED));
        static::assertSame(1, $this->scriptedEventLoop->stopCount);
    }

    /**
     * The incident of call 32 (2026-12-02): the socket died with 1006 right after the silence guard wrote to it. A
     * close without `session.closed` is a LOST connection — re-attached once, never a completed call.
     */
    public function testALostSocketIsReattachedOnceInsteadOfEndingTheCall(): void
    {
        $worker = $this->buildWorkerWithConversation();
        $worker->setWorkerState('attachedAgentVoiceCall', static::buildRunningCall());
        $worker->setWorkerState('sidebandWebSocketConnector', $worker->runWorkerStep('buildSidebandWebSocketConnector', $this->scriptedEventLoop));
        $lostSidebandWebSocket = new RecordingSidebandWebSocket();
        $worker->continueWithConnectedSideband($lostSidebandWebSocket);

        $worker->finishCallAfterSidebandClosed(1006);

        static::assertSame([], $worker->agentVoiceCallsService->persistedCallEnds, 'the call goes on');
        static::assertSame([], $worker->voiceProviderAdapter->hungUpProviderSessionIds);
        static::assertSame(0, $this->scriptedEventLoop->stopCount);
        static::assertSame([1.0], $this->scriptedEventLoop->getWaitingOneShotTimerIntervals(), 'one re-attach a second later');
        static::assertTrue($worker->getWorkerState('sidebandReconnecting'));
        static::assertTrue($worker->getWorkerState('sidebandReconnectAttempted'));
        static::assertSame(2, $worker->getWorkerState('sidebandConnectAttemptCount'), 'one attempt left');
        static::assertNull($worker->getWorkerState('sidebandWebSocketConnection'));
        static::assertNull($worker->getWorkerState('watcherTimer'));
        static::assertSame(0, $lostSidebandWebSocket->countListeners('close'), 'the lost socket ends nothing any more');
        static::assertSame(['LIVE live_session_seven connection to the provider lost (closed with code 1006) — re-attaching once'], $worker->findVoiceLogLinesContaining('connection to the provider lost'));
        static::assertCount(1, static::findTraceEvents($worker, AgentLiveVoiceSessionsService::TRACE_EVENT_TYPE_PROVIDER_SIDEBAND_CLOSED));
        static::assertCount(1, static::findTraceEvents($worker, AgentLiveVoiceSessionsService::TRACE_EVENT_TYPE_PROVIDER_RECONNECTING));

        $reattachedSidebandWebSocket = new RecordingSidebandWebSocket();
        $worker->continueWithConnectedSideband($reattachedSidebandWebSocket);

        static::assertFalse($worker->getWorkerState('sidebandReconnecting'));
        static::assertSame($reattachedSidebandWebSocket, $worker->getWorkerState('sidebandWebSocketConnection'));
        static::assertSame(1, $reattachedSidebandWebSocket->countListeners('close'));
        static::assertSame(['LIVE live_session_seven sideband re-attached after the lost connection'], $worker->findVoiceLogLinesContaining('re-attached'));
        static::assertCount(1, static::findTraceEvents($worker, AgentLiveVoiceSessionsService::TRACE_EVENT_TYPE_PROVIDER_RECONNECTED));

        $worker->finishCallAfterSidebandClosed(1006);

        static::assertSame([['callId' => static::CALL_ID, 'endReason' => AgentVoiceCall::END_REASON_PROVIDER_CONNECTION_LOST]], $worker->agentVoiceCallsService->persistedCallEnds, 'lost twice: the call ends');
        static::assertSame([static::PROVIDER_SESSION_ID], $worker->voiceProviderAdapter->hungUpProviderSessionIds);
        static::assertCount(1, static::findTraceEvents($worker, AgentLiveVoiceSessionsService::TRACE_EVENT_TYPE_PROVIDER_CONNECTION_LOST));
        static::assertSame(1, $this->scriptedEventLoop->stopCount);
    }

    public function testALostSocketWithoutAConnectorEndsTheCallAsAConnectionLost(): void
    {
        $worker = $this->buildWorkerWithConversation();
        $worker->setWorkerState('usageEventReceived', true);
        $worker->setWorkerState('attachedAgentVoiceCall', static::buildRunningCall());

        $worker->finishCallAfterSidebandClosed(1006);

        static::assertSame([static::PROVIDER_SESSION_ID], $worker->voiceProviderAdapter->hungUpProviderSessionIds);
        static::assertSame([['callId' => static::CALL_ID, 'endReason' => AgentVoiceCall::END_REASON_PROVIDER_CONNECTION_LOST]], $worker->agentVoiceCallsService->persistedCallEnds);
        static::assertSame(['LIVE live_session_seven sideband closed (code 1006)'], $worker->findVoiceLogLinesContaining('sideband closed'));
        static::assertSame(1, $this->scriptedEventLoop->stopCount);
    }

    public function testAReattachThatFailsEndsTheCallAsAConnectionLostWithoutAThrow(): void
    {
        $worker = $this->buildWorkerWithConversation();
        $worker->setWorkerState('attachedAgentVoiceCall', static::buildRunningCall());
        $worker->setWorkerState('sidebandReconnecting', true);
        $worker->setWorkerState('sidebandReconnectAttempted', true);
        $worker->setWorkerState('sidebandConnectAttemptCount', 3);

        $worker->retryOrGiveUpSidebandConnect(new RuntimeException('connection refused'));

        static::assertNull($worker->getWorkerState('sidebandConnectFailure'), 'no connect failure: the attach must not throw for Messenger to retry an ended call');
        static::assertFalse($worker->getWorkerState('sidebandReconnecting'));
        static::assertSame([['callId' => static::CALL_ID, 'endReason' => AgentVoiceCall::END_REASON_PROVIDER_CONNECTION_LOST]], $worker->agentVoiceCallsService->persistedCallEnds);
        static::assertSame(['LIVE live_session_seven connection to the provider lost for good (re-attach failed: connection refused) — ending the call'], $worker->findVoiceLogLinesContaining('lost for good'));
        static::assertSame(1, $this->scriptedEventLoop->stopCount);
    }

    public function testALostSocketOfACallTheOwnerHungUpKeepsTheStoredEnd(): void
    {
        $worker = $this->buildWorkerWithConversation();
        $worker->setWorkerState('attachedAgentVoiceCall', static::buildRunningCall());
        $endedAgentVoiceCall = static::buildRunningCall();
        $endedAgentVoiceCall->endedAt = DateTime::fromTimestamp(AgentVoiceCallFixtures::NOW_UNIX_TIME);
        $endedAgentVoiceCall->endReason = AgentVoiceCall::END_REASON_COMPLETED;
        $worker->agentVoiceCallStoreService->storedCallsById[static::CALL_ID] = $endedAgentVoiceCall;

        $worker->finishCallAfterSidebandClosed(1006);

        static::assertSame([], $worker->agentVoiceCallsService->persistedCallEnds, 'no second end stamp');
        static::assertSame([], $this->scriptedEventLoop->getWaitingOneShotTimerIntervals(), 'no re-attach to a call that is over');
        static::assertSame(1, $this->scriptedEventLoop->stopCount);
    }

    public function testTheProvidersCloseEventEndsTheCallWithTheMappedReason(): void
    {
        $worker = $this->buildWorkerWithConversation();
        $agentVoiceCall = static::buildRunningCall();
        $worker->setWorkerState('billedSessionSeconds', 40);

        $worker->receiveSessionEvent($agentVoiceCall, new RecordingSidebandWebSocket(), [
            'type' => 'session.closed',
            'reason' => 'completed_by_the_provider',
            'usage' => ['seconds' => 52],
        ]);

        static::assertSame(['completed_by_the_provider'], $worker->voiceProviderAdapter->mappedSessionCloseReasons);
        static::assertSame([['callId' => static::CALL_ID, 'endReason' => AgentVoiceCall::END_REASON_COMPLETED]], $worker->agentVoiceCallsService->persistedCallEnds);
        static::assertSame([12.0], $worker->aISessionUsageService->getRecordedSeconds(), 'the last slice is booked although it is under the minimum');
        static::assertSame(['LIVE live_session_seven session closed reason=completed_by_the_provider'], $worker->findVoiceLogLinesContaining('session closed reason'));
        static::assertSame(1, $this->scriptedEventLoop->stopCount);
    }

    public function testASilentSidebandOfAProviderWithoutUsageReportsEndsTheCallFailed(): void
    {
        $this->declareAgentVoiceConfiguration(static::buildShippedAgentVoiceConfigurationWith(['limits' => ['sessionSilentSeconds' => 100]]));
        $worker = $this->buildWorkerWithConversation();
        $worker->setWorkerState('usageEventReceived', false);
        $worker->setWorkerState('lastSessionEventReceivedAtUnixTime', time() - 101);
        $sidebandWebSocket = new RecordingSidebandWebSocket();

        $worker->runWatcherTickOn(static::buildRunningCall(), $sidebandWebSocket);

        static::assertSame(['LIVE live_session_seven sideband silent for more than 100s — hanging up and ending the loop cleanly'], $worker->findVoiceLogLinesContaining('sideband silent'));
        static::assertSame([static::PROVIDER_SESSION_ID], $worker->voiceProviderAdapter->hungUpProviderSessionIds);
        static::assertSame(['session.close'], $sidebandWebSocket->getSentClientEventTypes());
        static::assertSame([['callId' => static::CALL_ID, 'endReason' => AgentVoiceCall::END_REASON_FAILED]], $worker->agentVoiceCallsService->persistedCallEnds);
        static::assertSame(1, $this->scriptedEventLoop->stopCount);
    }

    public function testASidebandThatSpokeInsideTheSilenceLimitStays(): void
    {
        $this->declareAgentVoiceConfiguration(static::buildShippedAgentVoiceConfigurationWith(['limits' => ['sessionSilentSeconds' => 100]]));
        $worker = $this->buildWorkerWithConversation();
        $worker->setWorkerState('lastSessionEventReceivedAtUnixTime', time() - 90);

        $worker->runWatcherTickOn(static::buildRunningCall(), new RecordingSidebandWebSocket());

        static::assertSame([], $worker->agentVoiceCallsService->persistedCallEnds);
        static::assertSame(0, $this->scriptedEventLoop->stopCount);
    }

    /**
     * Call 32: one usage report at 15 s, then nothing — no report at 30, 45, 60 s although GPT-Live reports every 15 s,
     * speech or not. A provider that reported usage and then sends nothing for `sidebandStallSeconds` has a stalled
     * channel: re-attached once (and without a connector, the call ends as a lost connection).
     */
    public function testAStalledSidebandOfAProviderThatReportsUsageIsTreatedAsALostConnection(): void
    {
        $worker = $this->buildWorkerWithConversation();
        $worker->setWorkerState('usageEventReceived', true);
        $worker->setWorkerState('lastSessionEventReceivedAtUnixTime', time() - 41);
        $sidebandWebSocket = new RecordingSidebandWebSocket();

        $worker->runWatcherTickOn(static::buildRunningCall(), $sidebandWebSocket);

        static::assertSame(['LIVE live_session_seven sideband stalled — no event for 41s although the provider reports usage regularly'], $worker->findVoiceLogLinesContaining('sideband stalled'));
        static::assertCount(1, static::findTraceEvents($worker, AgentLiveVoiceSessionsService::TRACE_EVENT_TYPE_PROVIDER_SIDEBAND_STALLED));
        static::assertSame([['callId' => static::CALL_ID, 'endReason' => AgentVoiceCall::END_REASON_PROVIDER_CONNECTION_LOST]], $worker->agentVoiceCallsService->persistedCallEnds);
        static::assertSame(1, $this->scriptedEventLoop->stopCount);
    }

    public function testAStalledSidebandWithAConnectorIsReattached(): void
    {
        $worker = $this->buildWorkerWithConversation();
        $agentVoiceCall = static::buildRunningCall();
        $worker->setWorkerState('attachedAgentVoiceCall', $agentVoiceCall);
        $worker->setWorkerState('sidebandWebSocketConnector', $worker->runWorkerStep('buildSidebandWebSocketConnector', $this->scriptedEventLoop));
        $worker->setWorkerState('usageEventReceived', true);
        $worker->setWorkerState('lastSessionEventReceivedAtUnixTime', time() - 41);

        $worker->runWatcherTickOn($agentVoiceCall, new RecordingSidebandWebSocket());

        static::assertSame([], $worker->agentVoiceCallsService->persistedCallEnds);
        static::assertSame([1.0], $this->scriptedEventLoop->getWaitingOneShotTimerIntervals());
        static::assertSame(['LIVE live_session_seven connection to the provider lost (stalled for 41s) — re-attaching once'], $worker->findVoiceLogLinesContaining('connection to the provider lost'));
    }

    public function testASidebandQuietInsideTheStallLimitStays(): void
    {
        $worker = $this->buildWorkerWithConversation();
        $worker->setWorkerState('usageEventReceived', true);
        $worker->setWorkerState('lastSessionEventReceivedAtUnixTime', time() - 30);

        $worker->runWatcherTickOn(static::buildRunningCall(), new RecordingSidebandWebSocket());

        static::assertSame([], $worker->findVoiceLogLinesContaining('sideband stalled'));
        static::assertSame([], $worker->agentVoiceCallsService->persistedCallEnds);
        static::assertSame(0, $this->scriptedEventLoop->stopCount);
    }

    public function testAnEventWhoseHandlingFailsIsLoggedAndNeverReachesTheLoop(): void
    {
        $worker = $this->buildWorkerWithConversation();
        $agentVoiceCall = static::buildRunningCall();
        $sidebandWebSocket = new RecordingSidebandWebSocket();
        $worker->agentVoiceCallsService->transcriptWriteFailures = [new LogicException('the transcript store is gone')];

        $worker->receiveSessionEvent($agentVoiceCall, $sidebandWebSocket, static::buildTranscriptDelta('user', 'Hello there.', 0, 400));
        // the agent's words a second later close the caller's sentence: its write throws
        $worker->receiveSessionEvent($agentVoiceCall, $sidebandWebSocket, static::buildTranscriptDelta('assistant', 'Hi', 1500, 1800));

        static::assertCount(1, $worker->findVoiceLogLinesContaining('LIVE live_session_seven event handling failed: the transcript store is gone at '));
        static::assertSame([], $worker->agentVoiceCallsService->persistedTranscripts);
        static::assertSame(0, $this->scriptedEventLoop->stopCount);
    }
}
