<?php

declare(strict_types=1);

namespace DDD\Tests\Agents\Domain\AI\Entities\Conversations\Messages\Delegation;

use DDD\Domain\AI\Entities\Conversations\Agent\Tools\WaitForSubAgentsTool;
use DDD\Domain\AI\Entities\Conversations\BackgroundJobs\AgentBackgroundJob;
use DDD\Domain\AI\Entities\Conversations\BackgroundJobs\AgentBackgroundJobs;
use DDD\Domain\AI\Entities\Conversations\BackgroundJobs\AgentWakingWork;
use DDD\Domain\AI\Entities\Conversations\Messages\Delegation\AgentSubAgentLiveActivities;
use DDD\Domain\AI\Entities\Conversations\Messages\Delegation\DelegationRunEndNotification;
use DDD\Domain\AI\Entities\Conversations\Messages\Delegation\DelegationStatusReport;
use DDD\Domain\AI\Entities\Conversations\Messages\Delegation\DelegationSubAgentRecord;
use DDD\Domain\AI\Entities\Conversations\Messages\Delegation\DelegationSubAgentRecords;
use DDD\Domain\AI\Entities\Conversations\Messages\Delegation\DelegationSubAgentRun;
use DDD\Domain\AI\Services\Conversations\BackgroundJobs\AgentTimerBackgroundJobProviderService;
use DDD\Infrastructure\Base\DateTime\DateTime;
use DDD\Tests\Agents\Support\UnitTestCase;

/**
 * Background jobs beside the sub-agents in the three texts that name what still runs, pure: the status report of
 * `check_delegations` (its job section, the empty report, the closing line), the "Still running:" line of a run-end or
 * job-end notification (sub-agents first, at most eight names in all) and the answers of `wait_for_sub_agents` (waiting
 * for both, every refusal read back by its unchanged start).
 */
class BackgroundJobsInStatusReportAndWaitTest extends UnitTestCase
{
    protected const int NOW = 1_800_000_000;

    public function testTheReportListsTheJobsNewestFirstWithTheirLiveLinesAfterTheSubAgents(): void
    {
        $runningBuild = $this->job(12, 'sandbox.exec', 'npm run build', self::NOW - 95);
        $runningBuild->deadlineAt = DateTime::fromTimestamp(self::NOW - 95 + 600);
        $wakeUp = $this->job(14, AgentTimerBackgroundJobProviderService::KIND, 'check the import', self::NOW - 360);
        $wakeUp->dueAt = DateTime::fromTimestamp(self::NOW + 240);
        $endedImport = $this->job(11, 'sandbox.exec', 'import', self::NOW - 1200);
        $endedImport->state = AgentBackgroundJob::STATE_SUCCEEDED;
        $endedImport->endedAt = DateTime::fromTimestamp(self::NOW - 600);
        $endedImport->reportedAt = DateTime::fromTimestamp(self::NOW - 590);
        $endedImport->reportKind = AgentBackgroundJob::REPORT_KIND_NOTIFICATION;
        $backgroundJobs = $this->jobs($wakeUp, $runningBuild, $endedImport);

        $reportText = DelegationStatusReport::buildFor(
            $this->subAgentRecords(2),
            new AgentSubAgentLiveActivities(),
            DateTime::fromTimestamp(self::NOW),
            null,
            $backgroundJobs,
            [12 => 'last output: "Compiling 240/1100"']
        )->toModelText();
        $reportLines = explode("\n", $reportText);

        self::assertSame('Sub-agents of this conversation (1):', $reportLines[0]);
        self::assertSame([
            'Background jobs of this conversation (3):',
            '  #14 «check the import» WAKE-UP rings in 240 s',
            '  #12 «npm run build» RUNNING 95 s (limit 600 s) · last output: "Compiling 240/1100"',
            '  #11 «import» SUCCEEDED (ended 10 min ago, reported)',
            DelegationStatusReport::CLOSING_LINE_WITH_BACKGROUND_JOBS,
        ], array_slice($reportLines, 2));
    }

    public function testAJobWithoutSubAgentsWaitingForTheHostStartedByASubAgentAndStopped(): void
    {
        $waiting = $this->job(12, 'sandbox.exec', 'npm test', self::NOW - 40);
        $waiting->liveStatus = AgentBackgroundJob::LIVE_STATUS_WAITING_FOR_HOST;
        $waiting->liveNote = 'a drive verb was refused';
        $waiting->startedByConversationId = 77;
        $stopped = $this->job(9, 'sandbox.exec', 'long loop', self::NOW - 400);
        $stopped->state = AgentBackgroundJob::STATE_CANCELLED;
        $stopped->endedAt = DateTime::fromTimestamp(self::NOW - 300);
        $stopped->reportedAt = DateTime::fromTimestamp(self::NOW - 300);
        $stopped->reportKind = AgentBackgroundJob::REPORT_KIND_AGENT_STOP;
        $endedNotReported = $this->job(8, 'sandbox.exec', 'export', self::NOW - 100);
        $endedNotReported->state = AgentBackgroundJob::STATE_FAILED;
        $endedNotReported->endedAt = DateTime::fromTimestamp(self::NOW - 5);

        $reportText = DelegationStatusReport::buildFor(new DelegationSubAgentRecords(), new AgentSubAgentLiveActivities(), DateTime::fromTimestamp(self::NOW), null, $this->jobs($waiting, $stopped, $endedNotReported), [])->toModelText();

        self::assertSame(implode("\n", [
            'Background jobs of this conversation (3):',
            '  #12 «npm test» RUNNING 40 s · waiting for the host: a drive verb was refused · started by a sub-agent',
            '  #9 «long loop» CANCELLED (ended 5 min, stopped by you)',
            '  #8 «export» FAILED (ended 5 s, its notification follows)',
            DelegationStatusReport::CLOSING_LINE_WITH_BACKGROUND_JOBS,
        ]), str_replace(' ago', '', $reportText));
    }

    public function testWithoutJobsTheReportOfSubAgentsKeepsItsClosingLineAndAnEmptyReportNamesBoth(): void
    {
        $reportText = DelegationStatusReport::buildFor($this->subAgentRecords(2), new AgentSubAgentLiveActivities(), DateTime::fromTimestamp(self::NOW), null, new AgentBackgroundJobs(), [])->toModelText();
        self::assertStringEndsWith("\n" . DelegationStatusReport::CLOSING_LINE, $reportText);
        self::assertStringNotContainsString('Background jobs', $reportText);
        self::assertSame(
            'No sub-agents and no background jobs in this conversation yet.',
            DelegationStatusReport::buildFor(new DelegationSubAgentRecords(), new AgentSubAgentLiveActivities(), DateTime::fromTimestamp(self::NOW), null, new AgentBackgroundJobs(), [])->toModelText()
        );
    }

    public function testTheDrillDownOfASubAgentListsNoJobs(): void
    {
        $reportText = DelegationStatusReport::buildFor($this->subAgentRecords(2), new AgentSubAgentLiveActivities(), DateTime::fromTimestamp(self::NOW), 2, $this->jobs($this->job(12, 'sandbox.exec', 'build', self::NOW - 10)), [])->toModelText();
        self::assertStringNotContainsString('#12', $reportText);
    }

    public function testTheReportListsAtMostTwentyJobs(): void
    {
        $manyJobs = [];
        for ($id = 30; $id > 5; $id--) {
            $manyJobs[] = $this->job($id, 'sandbox.exec', 'job ' . $id, self::NOW - 10);
        }
        $reportText = DelegationStatusReport::buildFor(new DelegationSubAgentRecords(), new AgentSubAgentLiveActivities(), DateTime::fromTimestamp(self::NOW), null, $this->jobs(...$manyJobs), [])->toModelText();
        self::assertStringStartsWith('Background jobs of this conversation (20):', $reportText);
        self::assertStringContainsString('#11 «job 11»', $reportText);
        self::assertStringNotContainsString('#10 «job 10»', $reportText);
    }

    public function testTheStillRunningLineNamesSubAgentsThenJobsAndAtMostEightInAll(): void
    {
        $now = DateTime::fromTimestamp(self::NOW);
        $wakeUp = $this->job(14, AgentTimerBackgroundJobProviderService::KIND, 'check the import', self::NOW - 60);
        $wakeUp->dueAt = DateTime::fromTimestamp(self::NOW + 240);
        $mixedLine = DelegationRunEndNotification::buildStillRunningLine(
            $this->subAgentRecords(2),
            $this->jobs($this->job(13, 'sandbox.exec', 'import', self::NOW - 95), $wakeUp),
            $now
        );
        self::assertSame('Still running: #2 «Research 2» (40 s), background job «import» (95 s), background job «check the import» (rings in 240 s).', $mixedLine);

        $jobsOnly = DelegationRunEndNotification::buildStillRunningLine(new DelegationSubAgentRecords(), $this->jobs($this->job(13, 'sandbox.exec', 'import', self::NOW - 95)), $now);
        self::assertSame('Still running: background job «import» (95 s).', $jobsOnly);
        self::assertNull(DelegationRunEndNotification::buildStillRunningLine(new DelegationSubAgentRecords(), new AgentBackgroundJobs(), $now));

        $sixJobs = [];
        for ($id = 21; $id <= 26; $id++) {
            $sixJobs[] = $this->job($id, 'sandbox.exec', 'job ' . $id, self::NOW - 10);
        }
        $overEight = DelegationRunEndNotification::buildStillRunningLine($this->subAgentRecords(2, 3, 4, 5), $this->jobs(...$sixJobs), $now);
        self::assertSame(8, substr_count((string)$overEight, '«'));
        self::assertStringContainsString('#5 «Research 5»', (string)$overEight, 'every sub-agent comes first');
        self::assertStringContainsString('background job «job 24»', (string)$overEight);
        self::assertStringNotContainsString('«job 25»', (string)$overEight);
        self::assertStringNotContainsString('#24', (string)$overEight, 'a job is named by its label, never by its number');
        self::assertStringEndsWith(' and 2 more.', (string)$overEight);
    }

    public function testTheWaitAnswerNamesSubAgentsAndJobs(): void
    {
        $unfinishedRecords = $this->subAgentRecords(2);
        $unreportedJobs = $this->jobs($this->job(12, 'sandbox.exec', 'build', self::NOW - 10), $this->job(14, AgentTimerBackgroundJobProviderService::KIND, 'check', self::NOW - 10));

        $waiting = WaitForSubAgentsTool::answerCall(true, AgentWakingWork::create(true, $unreportedJobs), $unfinishedRecords);
        self::assertFalse($waiting->failed);
        self::assertSame('Waiting for sub-agent #2 and background jobs #12, #14 — each one\'s end arrives as a notification.', $waiting->text);
        self::assertTrue(WaitForSubAgentsTool::isTurnEndAnswer($waiting->text));

        $jobsOnly = WaitForSubAgentsTool::answerCall(true, AgentWakingWork::create(false, $this->jobs($this->job(14, AgentTimerBackgroundJobProviderService::KIND, 'check', self::NOW - 10))), new DelegationSubAgentRecords());
        self::assertSame('Waiting for background job #14 — each one\'s end arrives as a notification.', $jobsOnly->text, 'a wake-up alone is waited for');

        $legacyAndJob = WaitForSubAgentsTool::buildWaitingText($this->legacyRecords(), $this->jobs($this->job(12, 'sandbox.exec', 'build', self::NOW - 10)));
        self::assertSame('Waiting for your sub-agents and background job #12 — each one\'s end arrives as a notification.', $legacyAndJob);

        $manyJobs = [];
        for ($id = 21; $id <= 30; $id++) {
            $manyJobs[] = $this->job($id, 'sandbox.exec', 'job', self::NOW - 10);
        }
        self::assertSame(
            'Waiting for background jobs #21, #22, #23, #24, #25, #26, #27, #28 and 2 more — each one\'s end arrives as a notification.',
            WaitForSubAgentsTool::buildWaitingText(new DelegationSubAgentRecords(), $this->jobs(...$manyJobs))
        );
    }

    public function testWhenNothingRunsAnyMoreTheTurnAnswersAndTheStartOfTheTextIsKept(): void
    {
        $allEnded = WaitForSubAgentsTool::answerCall(true, AgentWakingWork::create(false, new AgentBackgroundJobs()), new DelegationSubAgentRecords());
        self::assertFalse($allEnded->failed);
        self::assertFalse($allEnded->forcesToolLessAnswerStep, 'the task goes on with its tools');
        self::assertStringStartsWith(WaitForSubAgentsTool::ALL_ENDED_MEANWHILE_TEXT . ' and no background job runs any more', $allEnded->text);
        self::assertFalse(WaitForSubAgentsTool::isTurnEndAnswer($allEnded->text), 'it does not end the turn');

        $ownerTurn = WaitForSubAgentsTool::answerCall(false, AgentWakingWork::create(false, $this->jobs($this->job(12, 'sandbox.exec', 'build', self::NOW - 10))), new DelegationSubAgentRecords());
        self::assertTrue($ownerTurn->failed, 'an owner\'s turn is answered, also while a job runs');
        self::assertSame(WaitForSubAgentsTool::REFUSAL_REASON_TURN_ANSWERS_OWNER, WaitForSubAgentsTool::findRefusalReasonOfResultText($ownerTurn->text));
    }

    public function testTheRefusalReasonsAreReadBackAsBefore(): void
    {
        self::assertSame(WaitForSubAgentsTool::REFUSAL_REASON_NO_SUB_AGENT_RUNNING, WaitForSubAgentsTool::findRefusalReasonOfResultText('Not done: no sub-agent is running any more and no background job — answer now.'));
        self::assertSame(WaitForSubAgentsTool::REFUSAL_REASON_OWNER_WROTE_DURING_TURN, WaitForSubAgentsTool::findRefusalReasonOfResultText(WaitForSubAgentsTool::REFUSAL_TEXT_OWNER_WROTE_DURING_TURN . ' — this turn answers them now.'));
        self::assertSame(WaitForSubAgentsTool::REFUSAL_REASON_OTHER, WaitForSubAgentsTool::findRefusalReasonOfResultText('Not done: something else'));
        self::assertNull(WaitForSubAgentsTool::findRefusalReasonOfResultText('Waiting for background job #14 — each one\'s end arrives as a notification.'));
        $description = WaitForSubAgentsTool::create()->toOpenAiToolSchema()['function']['description'];
        self::assertStringContainsString('wait for your other sub-agents and background jobs', $description);
        self::assertStringContainsString('"Still running:" line names one', $description);
    }

    protected function job(int $id, string $kind, string $label, int $startedAtTimestamp): AgentBackgroundJob
    {
        /** @var AgentBackgroundJob $agentBackgroundJob */
        $agentBackgroundJob = self::instantiateWithoutConstructor(AgentBackgroundJob::class);
        $agentBackgroundJob->id = $id;
        $agentBackgroundJob->kind = $kind;
        $agentBackgroundJob->label = $label;
        $agentBackgroundJob->state = AgentBackgroundJob::STATE_RUNNING;
        $agentBackgroundJob->rootConversationId = 70;
        $agentBackgroundJob->startedByConversationId = 70;
        $agentBackgroundJob->startedAt = DateTime::fromTimestamp($startedAtTimestamp);
        return $agentBackgroundJob;
    }

    protected function jobs(AgentBackgroundJob ...$agentBackgroundJobs): AgentBackgroundJobs
    {
        $backgroundJobs = new AgentBackgroundJobs();
        foreach ($agentBackgroundJobs as $agentBackgroundJob) {
            $backgroundJobs->add($agentBackgroundJob);
        }
        return $backgroundJobs;
    }

    /** Numbered sub-agents, each with a run that started 40 s ago. */
    protected function subAgentRecords(int ...$numbers): DelegationSubAgentRecords
    {
        $delegationSubAgentRecords = new DelegationSubAgentRecords();
        foreach ($numbers as $number) {
            $delegationSubAgentRecord = new DelegationSubAgentRecord();
            $delegationSubAgentRecord->number = $number;
            $delegationSubAgentRecord->label = 'Research ' . $number;
            $delegationSubAgentRecord->childConversationId = 100 + $number;
            $delegationSubAgentRun = new DelegationSubAgentRun();
            $delegationSubAgentRun->runNumber = 1;
            $delegationSubAgentRun->status = DelegationSubAgentRun::STATUS_RUNNING;
            $delegationSubAgentRun->startedAt = DateTime::fromTimestamp(self::NOW - 40);
            $delegationSubAgentRecord->runs->add($delegationSubAgentRun);
            $delegationSubAgentRecords->add($delegationSubAgentRecord);
        }
        return $delegationSubAgentRecords;
    }

    /** One unfinished sub-agent of a legacy delegation (no number). */
    protected function legacyRecords(): DelegationSubAgentRecords
    {
        $delegationSubAgentRecords = new DelegationSubAgentRecords();
        $delegationSubAgentRecord = new DelegationSubAgentRecord();
        $delegationSubAgentRecords->add($delegationSubAgentRecord);
        return $delegationSubAgentRecords;
    }
}
