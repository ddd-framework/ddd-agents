<?php

declare(strict_types=1);

namespace DDD\Tests\Agents\Voice\Domain\AI\Services\Voice\SessionWorker;

use DDD\Domain\AI\Entities\Conversations\TraceEvents\AIConversationTraceEvent;
use DDD\Domain\AI\Entities\Voice\Calls\AgentVoiceCall;
use DDD\Domain\AI\Entities\Voice\Calls\AgentVoiceCallRefusal;
use DDD\Domain\AI\Entities\Voice\Calls\LiveTranscriptBacklogSentence;
use DDD\Domain\AI\Entities\Voice\Prompts\AgentVoicePromptText;
use DDD\Domain\AI\Services\Voice\SessionWorker\AgentLiveVoiceSessionsService;
use DDD\Infrastructure\Base\DateTime\DateTime;
use DDD\Tests\Agents\Voice\Support\AgentVoiceCallFixtures;
use PHPUnit\Framework\Attributes\DataProvider;

/**
 * How a running call stops, from the watcher tick (every 2 s): the admission is asked again every
 * `admissionRecheckSeconds` (30 s = 15 ticks) and a refusal ends the call after one farewell with the refusal's end
 * reason; a silent line is checked, then said goodbye to and hung up; while a delegated task runs the caller waits
 * and nothing is stopped; a call ended from outside is hung up without a second end stamp; the teardown runs once.
 */
class AgentLiveVoiceSessionStopsTest extends AgentLiveVoiceSessionWorkerTestCase
{
    public function testTheAdmissionIsAskedEveryFifteenTicks(): void
    {
        $worker = $this->buildWorkerWithConversation();
        $agentVoiceCall = static::buildRunningCall();
        $sidebandWebSocket = new RecordingSidebandWebSocket();

        $this->runWatcherTicks($worker, $agentVoiceCall, $sidebandWebSocket, 14);
        static::assertSame([], $worker->agentVoiceCallAdmissionService->runningCallQuestionCallIds);

        $this->runWatcherTicks($worker, $agentVoiceCall, $sidebandWebSocket, 1);
        static::assertSame([static::CALL_ID], $worker->agentVoiceCallAdmissionService->runningCallQuestionCallIds);

        $this->runWatcherTicks($worker, $agentVoiceCall, $sidebandWebSocket, 15);
        static::assertSame([static::CALL_ID, static::CALL_ID], $worker->agentVoiceCallAdmissionService->runningCallQuestionCallIds);
        static::assertSame([], $sidebandWebSocket->sentClientEvents, 'an admitted call is told nothing');
    }

    /** @return array<string, array{0: AgentVoiceCallRefusal}> */
    public static function provideRefusalsOfARunningCall(): array
    {
        return [
            'daily limit' => [AgentVoiceCallRefusal::forDailyLimitReached()],
            'no budget, own end reason' => [AgentVoiceCallRefusal::forCode(AgentVoiceCallRefusal::CODE_NO_AI_BUDGET, AgentVoiceCall::END_REASON_FAILED)],
        ];
    }

    #[DataProvider('provideRefusalsOfARunningCall')]
    public function testARefusalSaysGoodbyeThenHangsUpWithTheRefusalsEndReason(AgentVoiceCallRefusal $agentVoiceCallRefusal): void
    {
        $worker = $this->buildWorkerWithConversation();
        $agentVoiceCall = static::buildRunningCall();
        $sidebandWebSocket = new RecordingSidebandWebSocket();
        $worker->agentVoiceCallAdmissionService->runningCallRefusals = [$agentVoiceCallRefusal];

        $this->runWatcherTicks($worker, $agentVoiceCall, $sidebandWebSocket, 15);

        static::assertSame([[
            'type' => 'session.instructions.append',
            'delegation_id' => null,
            'content' => RecordingAgentVoiceSessionContextsService::REFUSED_CALL_GOODBYE_PREFIX . $agentVoiceCallRefusal->code,
        ]], $sidebandWebSocket->findSentClientEventsOfTypeWithoutEventIds('session.instructions.append'));
        static::assertSame(
            ["LIVE live_session_seven call refused mid-call ({$agentVoiceCallRefusal->code}) — saying goodbye and hanging up"],
            $worker->findVoiceLogLinesContaining('refused mid-call')
        );
        static::assertSame([6.0], $this->scriptedEventLoop->getWaitingOneShotTimerIntervals(), 'the farewell gets six seconds');
        static::assertSame([], $worker->agentVoiceCallsService->persistedCallEnds, 'not ended before the farewell was spoken');

        $this->runWatcherTicks($worker, $agentVoiceCall, $sidebandWebSocket, 15);
        static::assertCount(1, $worker->agentVoiceCallAdmissionService->runningCallQuestionCallIds, 'an armed farewell asks no more');

        $worker->hangUpAfterFarewellWasSpoken();

        static::assertSame([static::PROVIDER_SESSION_ID], $worker->voiceProviderAdapter->hungUpProviderSessionIds);
        static::assertSame(['session.close'], array_column($sidebandWebSocket->findSentClientEventsOfType('session.close'), 'type'));
        static::assertSame([$agentVoiceCallRefusal->endReason], array_column($worker->agentVoiceCallsService->persistedCallEnds, 'endReason'));
        static::assertSame(1, $this->scriptedEventLoop->stopCount);
    }

    /** @return array<string, array{0: AgentVoiceCallRefusal}> */
    public static function provideNonLimitRefusals(): array
    {
        return [
            'the maximum call length' => [AgentVoiceCallRefusal::forMaximumCallSecondsReached()],
            'a feature not available' => [AgentVoiceCallRefusal::forFeatureNotAvailable()],
        ];
    }

    #[DataProvider('provideNonLimitRefusals')]
    public function testANonLimitRefusalIsToldWithTheNeutralGoodbyeThenHungUp(AgentVoiceCallRefusal $agentVoiceCallRefusal): void
    {
        $worker = $this->buildWorkerWithConversation();
        $agentVoiceCall = static::buildRunningCall();
        $sidebandWebSocket = new RecordingSidebandWebSocket();
        $worker->agentVoiceSessionContextsService->answersNonLimitRefusalsWithTheNeutralGoodbye = true;
        $worker->agentVoiceCallAdmissionService->runningCallRefusals = [$agentVoiceCallRefusal];

        $this->runWatcherTicks($worker, $agentVoiceCall, $sidebandWebSocket, 15);
        $worker->hangUpAfterFarewellWasSpoken();

        static::assertFalse($agentVoiceCallRefusal->isLimitRefusal());
        static::assertSame(
            [AgentVoicePromptText::forName('AI.Voice.RefusedCallGoodbye') . RecordingAgentVoiceSessionContextsService::CALL_LANGUAGE_CLAUSE],
            array_column($sidebandWebSocket->findSentClientEventsOfType('session.instructions.append'), 'content'),
            'told first, with the neutral goodbye'
        );
        static::assertNotSame('', AgentVoicePromptText::forName('AI.Voice.RefusedCallGoodbye'));
        static::assertSame([AgentVoiceCall::END_REASON_LIMIT_REACHED], array_column($worker->agentVoiceCallsService->persistedCallEnds, 'endReason'));
        static::assertSame([static::PROVIDER_SESSION_ID], $worker->voiceProviderAdapter->hungUpProviderSessionIds);
    }

    public function testASigtermEndsTheCallAfterOneShortGoodbyeThroughTheNormalTeardown(): void
    {
        $worker = $this->buildWorkerWithConversation();
        $agentVoiceCall = static::buildRunningCall();
        $sidebandWebSocket = new RecordingSidebandWebSocket();
        $this->runWatcherTicks($worker, $agentVoiceCall, $sidebandWebSocket, 1);
        static::assertSame([], $sidebandWebSocket->findSentClientEventsOfType('session.instructions.append'), 'nothing before the signal');

        $worker->setWorkerState('attachedAgentVoiceCall', $agentVoiceCall);
        $worker->logTerminationSignalDrain();
        $this->runWatcherTicks($worker, $agentVoiceCall, $sidebandWebSocket, 3);

        static::assertSame(
            [RecordingAgentVoiceSessionContextsService::WORKER_STOPPING_GOODBYE],
            array_column($sidebandWebSocket->findSentClientEventsOfType('session.instructions.append'), 'content'),
            'one goodbye, not one per tick'
        );
        static::assertSame(
            ['LIVE live_session_seven worker stopping (SIGTERM) — saying goodbye and hanging up'],
            $worker->findVoiceLogLinesContaining('worker stopping')
        );
        static::assertSame([6.0], $this->scriptedEventLoop->getWaitingOneShotTimerIntervals(), 'the goodbye gets six seconds');
        static::assertSame([], $worker->agentVoiceCallsService->persistedCallEnds, 'not ended before the goodbye was spoken');

        $worker->hangUpAfterFarewellWasSpoken();

        static::assertSame([static::PROVIDER_SESSION_ID], $worker->voiceProviderAdapter->hungUpProviderSessionIds);
        static::assertSame([AgentVoiceCall::END_REASON_COMPLETED], array_column($worker->agentVoiceCallsService->persistedCallEnds, 'endReason'));
        static::assertSame(1, $this->scriptedEventLoop->stopCount);
    }

    public function testWithTheSwitchOffASigtermLetsTheCallRunToItsEnd(): void
    {
        $this->declareAgentVoiceConfiguration(static::buildShippedAgentVoiceConfigurationWith(['endCallOnTerminationSignal' => false]));
        $worker = $this->buildWorkerWithConversation();
        $agentVoiceCall = static::buildRunningCall();
        $sidebandWebSocket = new RecordingSidebandWebSocket();

        $worker->setWorkerState('attachedAgentVoiceCall', $agentVoiceCall);
        $worker->logTerminationSignalDrain();
        $this->runWatcherTicks($worker, $agentVoiceCall, $sidebandWebSocket, 5);

        static::assertSame(
            ['LIVE live_session_seven SIGTERM received — draining: the live call finishes before this worker stops'],
            $worker->findVoiceLogLinesContaining('SIGTERM received')
        );
        static::assertSame([], $worker->findVoiceLogLinesContaining('worker stopping'));
        static::assertSame([], $worker->agentVoiceCallsService->persistedCallEnds);
        static::assertTrue($worker->getWorkerState('terminationSignalDrained'), 'the signal is still passed on at the end');
    }

    public function testWithoutASigtermTheWorkerSaysNoStoppingGoodbye(): void
    {
        $worker = $this->buildWorkerWithConversation();
        $agentVoiceCall = static::buildRunningCall();
        $sidebandWebSocket = new RecordingSidebandWebSocket();

        $this->runWatcherTicks($worker, $agentVoiceCall, $sidebandWebSocket, 5);

        static::assertSame([], $worker->findVoiceLogLinesContaining('worker stopping'));
        static::assertSame([], $worker->agentVoiceCallsService->persistedCallEnds);
    }

    public function testASilentLineIsCheckedOnceThenAgainAfterTheCallerSpoke(): void
    {
        $worker = $this->buildWorkerWithConversation();
        $agentVoiceCall = static::buildRunningCall();
        $sidebandWebSocket = new RecordingSidebandWebSocket();
        $worker->setWorkerState('lastSpeechAtUnixTime', time() - 50);

        $this->runWatcherTicks($worker, $agentVoiceCall, $sidebandWebSocket, 3);

        static::assertSame(
            [RecordingAgentVoiceSessionContextsService::SILENCE_CHECK],
            array_column($sidebandWebSocket->findSentClientEventsOfType('session.instructions.append'), 'content'),
            'checked once, not every tick'
        );
        static::assertSame(1, $worker->getWorkerState('speechSilenceNudgeCount'));

        $worker->receiveSessionEvent($agentVoiceCall, $sidebandWebSocket, static::buildTranscriptDelta('user', 'Yes', 0, 200));
        $worker->receiveSessionEvent($agentVoiceCall, $sidebandWebSocket, static::buildTranscriptDelta('assistant', 'Great, what can I do?', 400, 1600));
        $worker->setWorkerState('lastSpeechAtUnixTime', time() - 50);
        $this->runWatcherTicks($worker, $agentVoiceCall, $sidebandWebSocket, 1);

        static::assertSame(2, $worker->getWorkerState('speechSilenceNudgeCount'));
    }

    /**
     * Call 32 (2026-12-02): the caller asked, the voice model answered nothing, and the guard said "nobody spoke for
     * 46s" — to a caller who had spoken last. The silence is the model's: the model is reminded once to answer (or to
     * ask for a repeat), traced, and the caller is never asked whether they are still there.
     */
    public function testACallerWhoGotNoAnswerIsNotCheckedForSilenceButTheModelIsRemindedOnce(): void
    {
        $worker = $this->buildWorkerWithConversation();
        $agentVoiceCall = static::buildRunningCall();
        $sidebandWebSocket = new RecordingSidebandWebSocket();
        $worker->receiveSessionEvent($agentVoiceCall, $sidebandWebSocket, static::buildTranscriptDelta('assistant', 'Hi, what is it about?', 0, 1500));
        $worker->receiveSessionEvent($agentVoiceCall, $sidebandWebSocket, static::buildTranscriptDelta('user', 'Analyse the spring campaign', 2000, 4000));
        $callerTurnAtUnixMs = AIConversationTraceEvent::nowUnixMs() - 50_000;
        $worker->setWorkerState('lastCallerTranscriptAtUnixMs', $callerTurnAtUnixMs);
        $worker->setWorkerState('lastAgentSpeechAtUnixMs', $callerTurnAtUnixMs - 3000);
        $worker->setWorkerState('lastSpeechAtUnixTime', time() - 50);
        $worker->setWorkerState('lastSessionEventReceivedAtUnixTime', time() - 4);

        $this->runWatcherTicks($worker, $agentVoiceCall, $sidebandWebSocket, 3);

        static::assertSame(
            [RecordingAgentVoiceSessionContextsService::PROVIDER_ANSWER_STALLED],
            array_column($sidebandWebSocket->findSentClientEventsOfType('session.instructions.append'), 'content'),
            'one reminder, no silence check'
        );
        static::assertSame(0, $worker->getWorkerState('speechSilenceNudgeCount'));
        static::assertSame($callerTurnAtUnixMs, $worker->getWorkerState('providerAnswerStallRemindedForCallerTurnAtUnixMs'));
        static::assertSame([], $worker->findVoiceLogLinesContaining('nobody spoke'));
        static::assertSame(
            ['LIVE live_session_seven the caller got no answer for 50s (last provider event 4s ago) — reminding the model once'],
            $worker->findVoiceLogLinesContaining('got no answer')
        );
        $stallEvents = static::findTraceEvents($worker, AgentLiveVoiceSessionsService::TRACE_EVENT_TYPE_PROVIDER_ANSWER_STALLED);
        static::assertCount(1, $stallEvents);
        static::assertSame(50, $stallEvents[0]->getPayloadArray()['unansweredSeconds']);
        static::assertSame([], $worker->agentVoiceCallsService->persistedCallEnds);
    }

    public function testNoReminderBeforeTheStallTimeAndNoneAfterTheModelAnswered(): void
    {
        $worker = $this->buildWorkerWithConversation();
        $agentVoiceCall = static::buildRunningCall();
        $sidebandWebSocket = new RecordingSidebandWebSocket();
        $worker->receiveSessionEvent($agentVoiceCall, $sidebandWebSocket, static::buildTranscriptDelta('user', 'Analyse the spring campaign', 0, 2000));
        $worker->setWorkerState('lastCallerTranscriptAtUnixMs', AIConversationTraceEvent::nowUnixMs() - 15_000);

        $this->runWatcherTicks($worker, $agentVoiceCall, $sidebandWebSocket, 2);
        static::assertSame([], $sidebandWebSocket->findSentClientEventsOfType('session.instructions.append'), 'inside providerAnswerStallSeconds');

        $worker->receiveSessionEvent($agentVoiceCall, $sidebandWebSocket, static::buildTranscriptDelta('assistant', 'On it.', 2500, 3000));
        $worker->setWorkerState('lastCallerTranscriptAtUnixMs', AIConversationTraceEvent::nowUnixMs() - 30_000);
        $worker->setWorkerState('lastAgentSpeechAtUnixMs', AIConversationTraceEvent::nowUnixMs() - 25_000);
        $this->runWatcherTicks($worker, $agentVoiceCall, $sidebandWebSocket, 2);

        static::assertSame([], $sidebandWebSocket->findSentClientEventsOfType('session.instructions.append'), 'the model answered');
    }

    public function testNoReminderAfterTheModelDelegatedTheRequest(): void
    {
        $worker = $this->buildWorkerWithConversation();
        $sidebandWebSocket = new RecordingSidebandWebSocket();
        $worker->setWorkerState('lastCallerTranscriptAtUnixMs', AIConversationTraceEvent::nowUnixMs() - 30_000);
        $worker->setWorkerState('lastDelegationAtUnixMs', AIConversationTraceEvent::nowUnixMs() - 29_000);
        $worker->setWorkerState('lastSpeechAtUnixTime', time() - 30);

        $this->runWatcherTicks($worker, static::buildRunningCall(), $sidebandWebSocket, 2);

        static::assertSame([], $sidebandWebSocket->findSentClientEventsOfType('session.instructions.append'));
        static::assertSame([], static::findTraceEvents($worker, AgentLiveVoiceSessionsService::TRACE_EVENT_TYPE_PROVIDER_ANSWER_STALLED));
    }

    public function testAModelStillSilentAfterTheReminderIsHungUpAsStalled(): void
    {
        $worker = $this->buildWorkerWithConversation();
        $sidebandWebSocket = new RecordingSidebandWebSocket();
        $callerTurnAtUnixMs = AIConversationTraceEvent::nowUnixMs() - 95_000;
        $worker->setWorkerState('lastCallerTranscriptAtUnixMs', $callerTurnAtUnixMs);
        $worker->setWorkerState('providerAnswerStallRemindedForCallerTurnAtUnixMs', $callerTurnAtUnixMs);
        $worker->setWorkerState('lastSpeechAtUnixTime', time() - 95);

        $this->runWatcherTicks($worker, static::buildRunningCall(), $sidebandWebSocket, 1);

        static::assertSame([], $sidebandWebSocket->findSentClientEventsOfType('session.instructions.append'), 'no goodbye nobody would speak');
        static::assertSame([static::PROVIDER_SESSION_ID], $worker->voiceProviderAdapter->hungUpProviderSessionIds);
        static::assertSame([AgentVoiceCall::END_REASON_PROVIDER_STALLED], array_column($worker->agentVoiceCallsService->persistedCallEnds, 'endReason'));
        static::assertCount(1, static::findTraceEvents($worker, AgentLiveVoiceSessionsService::TRACE_EVENT_TYPE_PROVIDER_UNRESPONSIVE));
        static::assertSame(1, $this->scriptedEventLoop->stopCount);
    }

    public function testAnAudibleCallerMicrophoneKeepsTheLineFromCountingAsSilent(): void
    {
        $worker = $this->buildWorkerWithConversation();
        $agentVoiceCall = static::buildRunningCall();
        $sidebandWebSocket = new RecordingSidebandWebSocket();
        $worker->setWorkerState('lastSpeechAtUnixTime', time() - 50);

        $worker->receiveSessionEvent($agentVoiceCall, $sidebandWebSocket, static::buildReflectedInputAudio(2000));
        $this->runWatcherTicks($worker, $agentVoiceCall, $sidebandWebSocket, 2);

        static::assertSame([], $sidebandWebSocket->findSentClientEventsOfType('session.instructions.append'), 'the caller talks: no silence check');
        static::assertSame([], $worker->findVoiceLogLinesContaining('audio'), 'no audio in the voice log');
        static::assertSame([], static::findTraceEvents($worker, 'session.input_audio.append'), 'no audio in the trace');
    }

    public function testAQuietCallerMicrophoneLeavesTheSilenceCheck(): void
    {
        $worker = $this->buildWorkerWithConversation();
        $agentVoiceCall = static::buildRunningCall();
        $sidebandWebSocket = new RecordingSidebandWebSocket();
        $worker->setWorkerState('lastSpeechAtUnixTime', time() - 50);

        $worker->receiveSessionEvent($agentVoiceCall, $sidebandWebSocket, static::buildReflectedInputAudio(80));
        $this->runWatcherTicks($worker, $agentVoiceCall, $sidebandWebSocket, 1);

        static::assertSame(
            [RecordingAgentVoiceSessionContextsService::SILENCE_CHECK],
            array_column($sidebandWebSocket->findSentClientEventsOfType('session.instructions.append'), 'content')
        );
    }

    public function testSpeechThatWokeTheModelKeepsTheLineFromCountingAsSilent(): void
    {
        $worker = $this->buildWorkerWithConversation();
        $agentVoiceCall = static::buildRunningCall();
        $sidebandWebSocket = new RecordingSidebandWebSocket();
        $worker->setWorkerState('lastSpeechAtUnixTime', time() - 50);

        $worker->receiveSessionEvent($agentVoiceCall, $sidebandWebSocket, ['type' => 'session.resumed', 'event_id' => 'event_resumed_1']);
        $this->runWatcherTicks($worker, $agentVoiceCall, $sidebandWebSocket, 1);

        static::assertSame([], $sidebandWebSocket->findSentClientEventsOfType('session.instructions.append'));
    }

    public function testTheMinuteLineCountsTheReceivedEventTypes(): void
    {
        $worker = $this->buildWorkerWithConversation();
        $agentVoiceCall = static::buildRunningCall();
        $sidebandWebSocket = new RecordingSidebandWebSocket();
        $worker->receiveSessionEvent($agentVoiceCall, $sidebandWebSocket, ['type' => 'session.usage.updated', 'event_id' => 'event_usage_1', 'usage' => ['seconds' => 15]]);
        $worker->receiveSessionEvent($agentVoiceCall, $sidebandWebSocket, static::buildReflectedInputAudio(80));
        $worker->receiveSessionEvent($agentVoiceCall, $sidebandWebSocket, static::buildReflectedInputAudio(80));

        $this->runWatcherTicks($worker, $agentVoiceCall, $sidebandWebSocket, 30);

        static::assertSame(
            ['LIVE live_session_seven received events since the last line: session.usage.updated=1, session.input_audio.append=2'],
            $worker->findVoiceLogLinesContaining('received events since')
        );
        $this->runWatcherTicks($worker, $agentVoiceCall, $sidebandWebSocket, 30);
        static::assertSame('LIVE live_session_seven received events since the last line: none', $worker->findVoiceLogLinesContaining('received events since')[1]);
    }

    /** @return array<string, string> A reflected input-audio chunk (20 ms of mono PCM16LE at 24 kHz) of one constant level */
    protected static function buildReflectedInputAudio(int $sampleLevel): array
    {
        $pcmBytes = '';
        for ($sampleIndex = 0; $sampleIndex < 480; $sampleIndex++) {
            $pcmBytes .= pack('v', ($sampleIndex % 2 === 0 ? $sampleLevel : -$sampleLevel) & 0xFFFF);
        }

        return ['type' => 'session.input_audio.append', 'audio' => base64_encode($pcmBytes)];
    }

    public function testASilentLineAfterThreeChecksIsSaidGoodbyeToAndHungUp(): void
    {
        $worker = $this->buildWorkerWithConversation();
        $agentVoiceCall = static::buildRunningCall();
        $sidebandWebSocket = new RecordingSidebandWebSocket();
        $worker->setWorkerState('lastSpeechAtUnixTime', time() - 50);
        $worker->setWorkerState('speechSilenceNudgeCount', 3);

        $this->runWatcherTicks($worker, $agentVoiceCall, $sidebandWebSocket, 1);

        static::assertSame(
            [RecordingAgentVoiceSessionContextsService::GOODBYE_AFTER_SILENCE_CHECKS],
            array_column($sidebandWebSocket->findSentClientEventsOfType('session.instructions.append'), 'content')
        );
        static::assertSame([6.0], $this->scriptedEventLoop->getWaitingOneShotTimerIntervals());
        $worker->hangUpAfterFarewellWasSpoken();
        static::assertSame([AgentVoiceCall::END_REASON_COMPLETED], array_column($worker->agentVoiceCallsService->persistedCallEnds, 'endReason'));
    }

    public function testALineSilentForTheHangUpTimeIsSaidGoodbyeToAndHungUp(): void
    {
        $worker = $this->buildWorkerWithConversation();
        $agentVoiceCall = static::buildRunningCall();
        $sidebandWebSocket = new RecordingSidebandWebSocket();
        $worker->setWorkerState('lastSpeechAtUnixTime', time() - 95);

        $this->runWatcherTicks($worker, $agentVoiceCall, $sidebandWebSocket, 2);

        static::assertSame(
            [RecordingAgentVoiceSessionContextsService::GOODBYE_AFTER_THE_HANG_UP_TIME],
            array_column($sidebandWebSocket->findSentClientEventsOfType('session.instructions.append'), 'content'),
            'one farewell, armed once'
        );
        static::assertMatchesRegularExpression(
            '/^LIVE live_session_seven nobody spoke for 9[56]s — saying goodbye and hanging up$/',
            $worker->findVoiceLogLinesContaining('nobody spoke')[0]
        );
    }

    public function testNoSilenceStopBeforeAnybodySpoke(): void
    {
        $worker = $this->buildWorkerWithConversation();
        $sidebandWebSocket = new RecordingSidebandWebSocket();

        $this->runWatcherTicks($worker, static::buildRunningCall(), $sidebandWebSocket, 20);

        static::assertSame([], $sidebandWebSocket->findSentClientEventsOfType('session.instructions.append'));
    }

    public function testNoSilenceStopWhileADelegatedTaskRuns(): void
    {
        $worker = $this->buildWorkerWithConversation();
        $sidebandWebSocket = new RecordingSidebandWebSocket();
        $worker->setWorkerState('lastSpeechAtUnixTime', time() - 500);
        $worker->setWorkerState('pendingAgentTaskAfterMessageIndex', 21);
        $worker->setWorkerState('pendingAgentTaskStartedAtUnixTime', time());

        $this->runWatcherTicks($worker, static::buildRunningCall(), $sidebandWebSocket, 3);

        static::assertSame([], $sidebandWebSocket->findSentClientEventsOfType('session.instructions.append'));
        static::assertSame([], $this->scriptedEventLoop->getWaitingOneShotTimerIntervals());
        static::assertSame(0, $worker->getWorkerState('speechSilenceNudgeCount'));
    }

    public function testAnUnansweredQuestionIsAskedOnceMoreAfterTwentySeconds(): void
    {
        $worker = $this->buildWorkerWithConversation();
        $sidebandWebSocket = new RecordingSidebandWebSocket();
        $worker->setWorkerState('lastSpeechAtUnixTime', time() - 21);
        $worker->setWorkerState('callerAnswerAwaitedSinceUnixTime', time() - 21);

        $this->runWatcherTicks($worker, static::buildRunningCall(), $sidebandWebSocket, 3);

        static::assertSame(
            [RecordingAgentVoiceSessionContextsService::QUESTION_REPEAT],
            array_column($sidebandWebSocket->findSentClientEventsOfType('session.instructions.append'), 'content')
        );
        static::assertTrue($worker->getWorkerState('unansweredQuestionReasked'));
    }

    public function testACallEndedFromOutsideIsHungUpWithoutASecondEndStamp(): void
    {
        $worker = $this->buildWorkerWithConversation();
        $agentVoiceCall = static::buildRunningCall();
        $sidebandWebSocket = new RecordingSidebandWebSocket();
        $endedAgentVoiceCall = static::buildRunningCall();
        $endedAgentVoiceCall->endedAt = DateTime::fromTimestamp(AgentVoiceCallFixtures::NOW_UNIX_TIME);
        $endedAgentVoiceCall->endReason = AgentVoiceCall::END_REASON_COMPLETED;
        $worker->agentVoiceCallStoreService->storedCallsById[static::CALL_ID] = $endedAgentVoiceCall;
        $worker->setWorkerState('pendingAgentTaskAfterMessageIndex', 21);
        $worker->setWorkerState('transcriptBacklog', [
            LiveTranscriptBacklogSentence::create('user', 'Held back.', 0, 500, false),
        ]);

        $this->runWatcherTicks($worker, $agentVoiceCall, $sidebandWebSocket, 4);
        static::assertSame([], $worker->agentVoiceCallStoreService->foundCallIds, 'the row is read every fifth tick');

        $this->runWatcherTicks($worker, $agentVoiceCall, $sidebandWebSocket, 1);

        static::assertSame([static::CALL_ID], $worker->agentVoiceCallStoreService->foundCallIds);
        static::assertSame(['LIVE live_session_seven call row ended externally (COMPLETED) — hanging up the session'], $worker->findVoiceLogLinesContaining('ended externally'));
        static::assertSame([static::PROVIDER_SESSION_ID], $worker->voiceProviderAdapter->hungUpProviderSessionIds);
        static::assertSame([], $worker->agentVoiceCallsService->persistedCallEnds, 'no second end stamp');
        static::assertSame([], $worker->agentMemoriesService->curationRequests, 'no second curation');
        static::assertSame(['Held back.'], $worker->agentVoiceCallsService->getPersistedTranscriptTexts(), 'the backlog is written');
        static::assertTrue($worker->getWorkerState('callFinished'));
        static::assertNull($worker->getWorkerState('pendingAgentTaskAfterMessageIndex'));
        static::assertSame(1, $this->scriptedEventLoop->stopCount);

        $this->runWatcherTicks($worker, $agentVoiceCall, $sidebandWebSocket, 5);
        static::assertCount(1, $worker->agentVoiceCallStoreService->foundCallIds, 'a finished call ticks no more');
    }

    /** @return array<string, array{0: int, 1: array<int, array{callId: int|null, seconds: int}>, 2: string[]}> */
    public static function provideOwedSecondsAtAnOutsideEnd(): array
    {
        return [
            'the row takes them' => [1, [['callId' => self::CALL_ID, 'seconds' => 40]], []],
            'the row refuses them again' => [2, [], ['LIVE live_session_seven 40s still owed to the call were not written onto it: ' . RecordingAgentVoiceCallStoreService::BOOKED_SECONDS_REFUSAL_MESSAGE]],
        ];
    }

    /**
     * @param array<int, array{callId: int|null, seconds: int}> $expectedBookedSeconds
     * @param string[] $expectedOwedLogLines
     */
    #[DataProvider('provideOwedSecondsAtAnOutsideEnd')]
    public function testSecondsOwedWhenTheCallIsEndedFromOutsideAreWrittenOnce(int $callWriteFailures, array $expectedBookedSeconds, array $expectedOwedLogLines): void
    {
        $worker = $this->buildWorkerWithConversation();
        $agentVoiceCall = static::buildRunningCall();
        $sidebandWebSocket = new RecordingSidebandWebSocket();
        $worker->agentVoiceCallStoreService->addBookedSecondsFailures = $callWriteFailures;
        $worker->receiveSessionEvent($agentVoiceCall, $sidebandWebSocket, ['type' => 'session.usage.updated', 'usage' => ['seconds' => 40]]);
        static::assertSame(40, $worker->getWorkerState('bookedSecondsOwedToTheCall'));
        $endedAgentVoiceCall = static::buildRunningCall();
        $endedAgentVoiceCall->endedAt = DateTime::fromTimestamp(AgentVoiceCallFixtures::NOW_UNIX_TIME);
        $endedAgentVoiceCall->endReason = AgentVoiceCall::END_REASON_COMPLETED;
        $worker->agentVoiceCallStoreService->storedCallsById[static::CALL_ID] = $endedAgentVoiceCall;

        $this->runWatcherTicks($worker, $agentVoiceCall, $sidebandWebSocket, 5);

        static::assertSame($expectedBookedSeconds, $worker->agentVoiceCallStoreService->bookedSeconds, 'written onto the row once');
        static::assertSame(2, count($worker->agentVoiceCallStoreService->bookedSecondsRequests), 'one write at the booking, one at the stop');
        static::assertSame([40.0], $worker->aISessionUsageService->getRecordedSeconds(), 'no second usage record');
        static::assertSame([], $worker->agentVoiceCallsService->persistedCallEnds, 'no second end stamp');
        static::assertSame($expectedOwedLogLines, $worker->findVoiceLogLinesContaining('still owed'));
        static::assertTrue($worker->getWorkerState('callFinished'));
        static::assertSame(1, $this->scriptedEventLoop->stopCount, 'the stop happens');
        static::assertSame([static::PROVIDER_SESSION_ID], $worker->voiceProviderAdapter->hungUpProviderSessionIds);
    }

    public function testTheTeardownStampsAFreshlyEndedCallNotAgain(): void
    {
        $worker = $this->buildWorkerWithConversation();
        $agentVoiceCall = static::buildRunningCall();
        $endedAgentVoiceCall = static::buildRunningCall();
        $endedAgentVoiceCall->endedAt = DateTime::fromTimestamp(AgentVoiceCallFixtures::NOW_UNIX_TIME);
        $endedAgentVoiceCall->endReason = AgentVoiceCall::END_REASON_LIMIT_REACHED;
        $worker->agentVoiceCallStoreService->storedCallsById[static::CALL_ID] = $endedAgentVoiceCall;

        $worker->runWorkerStep('finishCall', $agentVoiceCall, AgentVoiceCall::END_REASON_COMPLETED);

        static::assertSame([], $worker->agentVoiceCallsService->persistedCallEnds);
        static::assertSame(AgentVoiceCall::END_REASON_LIMIT_REACHED, $agentVoiceCall->endReason, 'the call in memory takes the stored end');
    }

    public function testTheTeardownRunsOnce(): void
    {
        $worker = $this->buildWorkerWithConversation();
        $agentVoiceCall = static::buildRunningCall();

        $worker->runWorkerStep('finishCall', $agentVoiceCall, AgentVoiceCall::END_REASON_COMPLETED);
        $worker->runWorkerStep('finishCall', $agentVoiceCall, AgentVoiceCall::END_REASON_FAILED);

        static::assertSame([AgentVoiceCall::END_REASON_COMPLETED], array_column($worker->agentVoiceCallsService->persistedCallEnds, 'endReason'));
        static::assertSame([['conversationId' => static::CONVERSATION_ID, 'async' => true]], $worker->agentMemoriesService->curationRequests);
        static::assertCount(1, static::findTraceEvents($worker, AIConversationTraceEvent::EVENT_TYPE_TRACE_FLUSHED), 'one flush marker');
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
