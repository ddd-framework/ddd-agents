<?php

declare(strict_types=1);

namespace DDD\Tests\Agents\Domain\AI\Entities\Conversations\Agent\Tools;

use DDD\Domain\AI\Entities\Conversations\Agent\Tools\StopBackgroundJobTool;
use DDD\Domain\AI\Entities\Conversations\Agent\Tools\WaitForSubAgentsTool;
use DDD\Domain\AI\Entities\Conversations\Agent\Tools\WakeMeArguments;
use DDD\Domain\AI\Entities\Conversations\Agent\Tools\WakeMeTool;
use DDD\Domain\AI\Entities\Conversations\BackgroundJobs\AgentBackgroundJob;
use DDD\Domain\AI\Entities\Conversations\BackgroundJobs\AgentBackgroundJobs;
use DDD\Domain\AI\Services\Conversations\BackgroundJobs\AgentTimerBackgroundJobProviderService;
use DDD\Infrastructure\Base\DateTime\DateTime;
use DDD\Infrastructure\Libs\Config;
use DDD\Tests\Agents\Support\UnitTestCase;

/**
 * The two background-work meta tools, pure: `wake_me` (its schema, the refusal of a conversation that may not set one,
 * the three limits in their order, the job it starts, the counting of wake-ups since the owner wrote, its answers) and
 * `stop_background_job` (its schema, its argument, its answers).
 */
class BackgroundWorkToolsTest extends UnitTestCase
{
    public function testTheWakeMeSchemaNamesBothArgumentsAndTheRangeFromTheConfiguration(): void
    {
        $schema = WakeMeTool::create()->toOpenAiToolSchema();

        self::assertSame(WakeMeTool::NAME, $schema['function']['name']);
        self::assertSame(['inSeconds', 'note'], $schema['function']['parameters']['required']);
        self::assertSame('integer', $schema['function']['parameters']['properties']['inSeconds']['type']);
        self::assertStringContainsString('10 to ' . WakeMeTool::getInSecondsMax(), $schema['function']['parameters']['properties']['inSeconds']['description']);
        self::assertStringContainsString('1 to 200 characters', $schema['function']['parameters']['properties']['note']['description']);
        $description = $schema['function']['description'];
        self::assertStringContainsString('Pause inside the work you are doing', $description);
        self::assertStringContainsString('Not an appointment', $description);
        self::assertStringContainsString('scheduled task', $description);
        self::assertStringContainsString('never set a wake-up to poll one', $description);
        self::assertNull(WakeMeTool::DECLARED_EFFECT);
        self::assertSame(Config::get('AI.backgroundJobs.maxRunSeconds') ?? WakeMeTool::DEFAULT_IN_SECONDS_MAX, WakeMeTool::getInSecondsMax());
    }

    public function testASubAgentAndAHostWithoutTheToolsCannotSetAWakeUpAScheduledRunCan(): void
    {
        self::assertNull(WakeMeTool::findRefusalOfConversation(false, true));
        $inASubAgent = WakeMeTool::findRefusalOfConversation(true, true);
        self::assertTrue($inASubAgent?->failed);
        self::assertStringStartsWith('Not set: a sub-agent cannot set a wake-up.', (string)$inASubAgent?->text);
        // a scheduled run waits for its wake-ups — the conversation's schedule is no refusal
        self::assertStringStartsWith('Not set: wake-ups are not available', (string)WakeMeTool::findRefusalOfConversation(false, false)?->text);
    }

    public function testTheRangeIsCheckedFirst(): void
    {
        $inSecondsMax = WakeMeTool::getInSecondsMax();
        $rangeRefusalText = 'Not set: inSeconds must be between 10 and ' . $inSecondsMax . '. For a later point in time create a scheduled task.';
        foreach ([9, $inSecondsMax + 1, null] as $inSeconds) {
            $refusal = WakeMeTool::findRefusalOfCall($this->arguments($inSeconds, 'check the import'), $this->wakeUps(3), 10);
            self::assertTrue($refusal?->failed);
            self::assertSame($rangeRefusalText, $refusal?->text, 'the range wins over every later limit');
            self::assertFalse($refusal->forcesToolLessAnswerStep);
        }
        self::assertNull(WakeMeTool::findRefusalOfCall($this->arguments(10, 'x'), $this->wakeUps(0), 0));
        self::assertNull(WakeMeTool::findRefusalOfCall($this->arguments($inSecondsMax, 'x'), $this->wakeUps(0), 0));
    }

    public function testANoteIsRequired(): void
    {
        $refusal = WakeMeTool::findRefusalOfCall($this->arguments(600, '   '), $this->wakeUps(0), 0);
        self::assertSame('Not set: note must say in 1 to 200 characters what you will do when you are woken.', $refusal?->text);
    }

    /**
     * A job started since the owner last wrote wakes the conversation by itself: a wake-up beside it only polls and is
     * refused, after the note and before the open wake-ups.
     */
    public function testAWakeUpBesideAJobStartedSinceTheOwnerWroteIsRefused(): void
    {
        $runningJob = $this->job(7, 'sandbox.exec');
        $runningJob->label = 'sleep 45 && echo done';
        $wakingJobs = new AgentBackgroundJobs();
        $wakingJobs->add($runningJob);

        $refusal = WakeMeTool::findRefusalOfCall($this->arguments(40, 'report the result'), $this->wakeUps(3), 0, $wakingJobs);

        self::assertTrue($refusal?->failed);
        self::assertSame('Not set: background job #7 «sleep 45 && echo done» still runs and its end wakes you by itself, with the result. Do not wait for it: answer the owner now, saying in one sentence that it still runs (on a turn a notification started, end it with wait_for_sub_agents). A wake-up the owner asked for, for something else than that job: call wake_me again with the same note, then it is set.', $refusal?->text);
        self::assertSame('Not set: note must say in 1 to 200 characters what you will do when you are woken.', WakeMeTool::findRefusalOfCall($this->arguments(40, ' '), $this->wakeUps(0), 0, $wakingJobs)?->text, 'the note comes first');
        self::assertNull(WakeMeTool::findRefusalOfCall($this->arguments(40, 'check the deployment'), $this->wakeUps(0), 0, new AgentBackgroundJobs()));
    }

    public function testAWakeUpCalledAgainWithTheSameNoteBesideARunningJobIsSet(): void
    {
        $runningJob = $this->job(7, 'sandbox.exec');
        $runningJob->label = 'sleep 150 && echo done';
        $wakingJobs = new AgentBackgroundJobs();
        $wakingJobs->add($runningJob);

        self::assertNull(WakeMeTool::findRefusalOfCall($this->arguments(180, 'check the nightly import'), $this->wakeUps(0), 0, $wakingJobs, true));
        $refusal = WakeMeTool::findRefusalOfCall($this->arguments(180, 'check the nightly import'), $this->wakeUps(3), 0, $wakingJobs, true);
        self::assertStringStartsWith('Not set: 3 wake-ups are already open', (string)$refusal?->text, 'the other limits still hold');
    }

    public function testThreeOpenWakeUpsRefuseAFourth(): void
    {
        self::assertNull(WakeMeTool::findRefusalOfCall($this->arguments(600, 'check'), $this->wakeUps(2), 0));
        $refusal = WakeMeTool::findRefusalOfCall($this->arguments(600, 'check'), $this->wakeUps(3), 10);
        self::assertSame('Not set: 3 wake-ups are already open (#21, #22, #23). Wait for one or stop one with stop_background_job.', $refusal?->text);
        self::assertFalse($refusal->forcesToolLessAnswerStep, 'the open wake-ups come before the owner rule');
    }

    public function testTenWakeUpsSinceTheOwnerWroteRefuseAndTheTurnAnswersWithoutTools(): void
    {
        self::assertNull(WakeMeTool::findRefusalOfCall($this->arguments(120, 'check the file'), $this->wakeUps(0), 9));
        $refusal = WakeMeTool::findRefusalOfCall($this->arguments(120, 'check the file'), $this->wakeUps(0), 10);
        self::assertTrue($refusal?->failed);
        self::assertSame('Not set: you were woken 10 times since the owner last wrote. Tell the owner where things stand and what you are waiting for.', $refusal?->text);
        self::assertTrue($refusal->forcesToolLessAnswerStep);
    }

    public function testOnlyWakeUpsSetAfterTheOwnersNewestMessageAreCounted(): void
    {
        $backgroundJobs = new AgentBackgroundJobs();
        foreach ([[1, 'timer', 40], [2, 'timer', 55], [3, 'sandbox.exec', 60], [4, 'timer', 70], [5, 'timer', null]] as [$id, $kind, $toolCallMessageId]) {
            $backgroundJob = $this->job($id, $kind);
            $backgroundJob->toolCallMessageId = $toolCallMessageId;
            $backgroundJobs->add($backgroundJob);
        }

        self::assertSame(2, WakeMeTool::countWakeUpsSetAfterMessage($backgroundJobs, 50), 'the wake-ups after message 50; a sandbox job and a wake-up without a call row do not count');
        self::assertSame(4, WakeMeTool::countWakeUpsSetAfterMessage($backgroundJobs, null), 'the owner never wrote: every wake-up counts');
        self::assertSame(0, WakeMeTool::countWakeUpsSetAfterMessage($backgroundJobs, 70));
    }

    public function testTheJobOfAWakeUpIsATimerDueAfterInSecondsWithItsDeadlineFiveMinutesLater(): void
    {
        $now = DateTime::fromTimestamp(1_800_000_000);
        $agentBackgroundJobStart = WakeMeTool::buildJobStart($this->arguments(600, 'check the import'), 'call_abc', $now);

        self::assertSame(AgentTimerBackgroundJobProviderService::KIND, $agentBackgroundJobStart->kind);
        self::assertSame('wake:call_abc', $agentBackgroundJobStart->reference);
        self::assertSame('check the import', $agentBackgroundJobStart->label);
        self::assertSame(AgentBackgroundJob::DELIVERY_RESUME, $agentBackgroundJobStart->delivery);
        self::assertSame(1_800_000_600, $agentBackgroundJobStart->dueAt?->getTimestamp());
        self::assertSame(1_800_000_900, $agentBackgroundJobStart->deadlineAt?->getTimestamp());
    }

    public function testTheAnswersOfASetWakeUpAndOfACoreRefusal(): void
    {
        $answer = WakeMeTool::answerSet($this->job(14, 'timer'), 600);
        self::assertFalse($answer->failed);
        self::assertSame(
            'Wake-up #14 set: you are woken in 600 s with your note. Until then this conversation stays free: answer the owner now or, on a turn a notification started, end it with wait_for_sub_agents.',
            $answer->text
        );
        $refusedByTheCore = WakeMeTool::answerRefusedByTheCore('this conversation already has 8 background jobs that have not reported.');
        self::assertTrue($refusedByTheCore->failed);
        self::assertStringStartsWith(WakeMeTool::REFUSAL_PREFIX, $refusedByTheCore->text);
    }

    public function testTheArgumentsAcceptANumericTextAndCutTheNote(): void
    {
        $wakeMeArguments = WakeMeArguments::fromToolCallArguments(['inSeconds' => ' 90 ', 'note' => str_repeat('a', 300)]);
        self::assertSame(90, $wakeMeArguments->inSeconds);
        self::assertSame(WakeMeArguments::NOTE_MAX_LENGTH, mb_strlen($wakeMeArguments->note));
        self::assertNull(WakeMeArguments::fromToolCallArguments(['inSeconds' => 'soon'])->inSeconds);
    }

    public function testTheStopSchemaAndItsArgument(): void
    {
        $schema = StopBackgroundJobTool::create()->toOpenAiToolSchema();
        self::assertSame(StopBackgroundJobTool::NAME, $schema['function']['name']);
        self::assertSame(['job'], $schema['function']['parameters']['required']);
        self::assertStringContainsString('No notification follows', $schema['function']['description']);
        self::assertSame(12, StopBackgroundJobTool::readJobNumberFromArguments(['job' => '#12']));
        self::assertSame(12, StopBackgroundJobTool::readJobNumberFromArguments(['job' => 12]));
        self::assertNull(StopBackgroundJobTool::readJobNumberFromArguments(['job' => 0]));
        self::assertNull(StopBackgroundJobTool::readJobNumberFromArguments([]));
    }

    public function testTheAnswersOfAStop(): void
    {
        $stoppedBackgroundJob = $this->job(12, 'sandbox.exec');
        $stoppedBackgroundJob->label = 'npm run build';
        $stoppedBackgroundJob->startedAt = DateTime::fromTimestamp(1_800_000_000);
        $stoppedBackgroundJob->endedAt = DateTime::fromTimestamp(1_800_000_095);
        $stoppedBackgroundJob->state = AgentBackgroundJob::STATE_CANCELLED;
        $stoppedBackgroundJob->reportKind = AgentBackgroundJob::REPORT_KIND_AGENT_STOP;

        $stopped = StopBackgroundJobTool::answerStopped($stoppedBackgroundJob, DateTime::fromTimestamp(1_800_000_200));
        self::assertFalse($stopped->failed);
        self::assertSame('Background job #12 «npm run build» stopped after 95 s. What it changed before stays.', $stopped->text);
        // a job that had ended before the stop (unreported, not stamped by it): its result follows, the stop does not drop it
        $endedBackgroundJob = $this->job(13, 'sandbox.exec');
        $endedBackgroundJob->label = 'npm test';
        $endedBackgroundJob->state = AgentBackgroundJob::STATE_SUCCEEDED;
        self::assertSame(
            'Background job #13 «npm test» has already ended (succeeded); nothing was stopped. Its notification with the result follows.',
            StopBackgroundJobTool::answerStopped($endedBackgroundJob, DateTime::fromTimestamp(1_800_000_200))->text
        );
        self::assertSame('No background job #12 is running in this conversation — check_delegations lists them.', StopBackgroundJobTool::answerNoSuchJob(12)->text);
        self::assertTrue(StopBackgroundJobTool::answerNoSuchJob(12)->failed);
        self::assertStringStartsWith('Not stopped: name the job by its number', StopBackgroundJobTool::answerWithoutJobNumber()->text);
        self::assertStringStartsWith('Not stopped: a sub-agent cannot stop background jobs.', StopBackgroundJobTool::answerInASubAgent()->text);
    }

    public function testNeitherToolAsksTheLoopForAnything(): void
    {
        foreach ([WakeMeTool::class, StopBackgroundJobTool::class] as $metaToolClass) {
            $toolCall = new \DDD\Domain\AI\Entities\Conversations\Messages\ToolCall();
            $toolCall->name = $metaToolClass::NAME;
            self::assertNull($metaToolClass::afterStep($toolCall));
            self::assertNull($metaToolClass::workRequest($toolCall));
        }
        self::assertNotSame(WaitForSubAgentsTool::NAME, WakeMeTool::NAME);
    }

    protected function arguments(?int $inSeconds, string $note): WakeMeArguments
    {
        $wakeMeArguments = new WakeMeArguments();
        $wakeMeArguments->inSeconds = $inSeconds;
        $wakeMeArguments->note = trim($note);
        return $wakeMeArguments;
    }

    /** `$count` open wake-ups numbered from #21. */
    protected function wakeUps(int $count): AgentBackgroundJobs
    {
        $wakeUps = new AgentBackgroundJobs();
        for ($position = 0; $position < $count; $position++) {
            $wakeUp = $this->job(21 + $position, AgentTimerBackgroundJobProviderService::KIND);
            $wakeUps->add($wakeUp);
        }
        return $wakeUps;
    }

    protected function job(int $id, string $kind): AgentBackgroundJob
    {
        /** @var AgentBackgroundJob $agentBackgroundJob */
        $agentBackgroundJob = self::instantiateWithoutConstructor(AgentBackgroundJob::class);
        $agentBackgroundJob->id = $id;
        $agentBackgroundJob->kind = $kind;
        $agentBackgroundJob->label = 'job ' . $id;
        $agentBackgroundJob->state = AgentBackgroundJob::STATE_RUNNING;
        return $agentBackgroundJob;
    }
}
