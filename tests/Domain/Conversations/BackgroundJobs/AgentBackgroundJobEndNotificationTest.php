<?php

declare(strict_types=1);

namespace DDD\Tests\Agents\Domain\Conversations\BackgroundJobs;

use DDD\Domain\AI\Entities\Conversations\BackgroundJobs\AgentBackgroundJob;
use DDD\Domain\AI\Entities\Conversations\BackgroundJobs\AgentBackgroundJobEndNotification;
use DDD\Domain\AI\Entities\Conversations\BackgroundJobs\AgentBackgroundJobOutcome;
use DDD\Domain\AI\Entities\Conversations\BackgroundJobs\AgentBackgroundJobs;
use DDD\Domain\AI\Entities\Conversations\Messages\Delegation\DelegationSubAgentRecords;
use DDD\Infrastructure\Base\DateTime\DateTime;
use DDD\Tests\Agents\Support\UnitTestCase;

/** The wording of the notification of a job's end, by state ({@see AgentBackgroundJobEndNotification::buildFor()}). */
class AgentBackgroundJobEndNotificationTest extends UnitTestCase
{
    public const int NOW = 1_800_000_000;

    public function testASucceededJobNamesItsRunTimeItsResultAndWhoStartedIt(): void
    {
        $agentBackgroundJob = $this->buildEndedJob(AgentBackgroundJob::STATE_SUCCEEDED, 252);
        $agentBackgroundJob->startedByConversationId = 11;
        $agentBackgroundJob->outcome = AgentBackgroundJobOutcome::create("Compiled 1100 modules\nFiles of the workspace are saved.", null, 0, 252.0);
        $otherJob = $this->buildRunningJob(13, 'import', 95);

        $text = AgentBackgroundJobEndNotification::buildFor($agentBackgroundJob, '#3 «Build»', new DelegationSubAgentRecords(), $this->buildJobs($otherJob), DateTime::fromTimestamp(self::NOW))->text;

        self::assertSame(
            "Background job «npm run build» SUCCEEDED (ran 4 min 12 s). Started by sub-agent #3 «Build».\n"
            . "Result:\n"
            . "exit 0 · 252 s\n"
            . "Compiled 1100 modules\nFiles of the workspace are saved.\n"
            . 'Still running: background job «import» (95 s).',
            $text
        );
    }

    public function testAJobOfAnUnknownSubAgentNamesASubAgent(): void
    {
        $agentBackgroundJob = $this->buildEndedJob(AgentBackgroundJob::STATE_FAILED, 30);
        $agentBackgroundJob->startedByConversationId = 11;

        $text = $this->buildText($agentBackgroundJob);

        self::assertSame('Background job «npm run build» FAILED (ran 30 s). Started by a sub-agent.', $text);
    }

    /**
     * A detached command's row starts at its detach (the window ran before), its deadline adds a margin: the provider's
     * own measure of the run names the duration and the limit (the row alone read "ran 17 s" for 45 s and "its limit of
     * 655 s" for 600 s).
     */
    public function testTheProvidersMeasureOfTheRunWinsOverTheRow(): void
    {
        $succeededJob = $this->buildEndedJob(AgentBackgroundJob::STATE_SUCCEEDED, 17);
        $succeededJob->outcome = AgentBackgroundJobOutcome::create('fertig', null, 0, 45.0);
        self::assertStringStartsWith('Background job «npm run build» SUCCEEDED (ran 45 s).', $this->buildText($succeededJob));

        $timedOutJob = $this->buildEndedJob(AgentBackgroundJob::STATE_TIMED_OUT, 620);
        $timedOutJob->deadlineAt = DateTime::fromTimestamp(self::NOW - 620 + 655);
        $timedOutJob->outcome = AgentBackgroundJobOutcome::create('The command was killed at its time limit.', null, 137, 600.0);
        self::assertStringStartsWith('Background job «npm run build» TIMED OUT after its limit of 600 s and was stopped.', $this->buildText($timedOutJob));
    }

    public function testTheHeadLineOfEveryOtherState(): void
    {
        self::assertSame('Background job «npm run build» TIMED OUT after its limit of 600 s and was stopped.', $this->buildText($this->buildEndedJob(AgentBackgroundJob::STATE_TIMED_OUT, 601)));
        $lostJob = $this->buildEndedJob(AgentBackgroundJob::STATE_LOST, 40);
        $lostJob->liveNote = 'the sandbox session was released';
        self::assertSame(
            'Background job «npm run build» was LOST (the sandbox session was released): its result is not available; what it changed before may persist.',
            $this->buildText($lostJob)
        );
        $stoppedJob = $this->buildEndedJob(AgentBackgroundJob::STATE_CANCELLED, 95);
        $stoppedJob->reportKind = AgentBackgroundJob::REPORT_KIND_OWNER_STOP;
        self::assertSame('Background job «npm run build» was stopped by the owner after 1 min 35 s.', $this->buildText($stoppedJob));
    }

    public function testAWakeUpThatRangIsItsNote(): void
    {
        $wakeUp = $this->buildEndedJob(AgentBackgroundJob::STATE_SUCCEEDED, 600);
        $wakeUp->id = 14;
        $wakeUp->kind = 'timer';
        $wakeUp->label = 'check whether the import finished';
        $wakeUp->outcome = AgentBackgroundJobOutcome::create('check whether the import finished');

        self::assertSame('Wake-up (set 10 min ago): check whether the import finished', $this->buildText($wakeUp));
    }

    /**
     * The notice names a job by its label, which carries the provider's own reference (a download's `dl-38`), never by
     * the row's number: the model passes the notice on to the owner. The number stays in the names that offer a stop
     * (`buildName()`: the status report, the answers of `stop_background_job`).
     */
    public function testAJobIsNamedByItsLabelAndNeverByItsNumber(): void
    {
        $downloadJob = $this->buildEndedJob(AgentBackgroundJob::STATE_SUCCEEDED, 75);
        $downloadJob->id = 18;
        $downloadJob->kind = 'browser.download';
        $downloadJob->label = 'site download dl-38 of example.com';

        $text = $this->buildText($downloadJob);

        self::assertSame('Background job «site download dl-38 of example.com» SUCCEEDED (ran 1 min 15 s).', $text);
        self::assertStringNotContainsString('18', $text);
        self::assertSame('«site download dl-38 of example.com»', $downloadJob->buildNameWithoutNumber());
        self::assertSame('#18 «site download dl-38 of example.com»', $downloadJob->buildName());

        $unlabelledJob = $this->buildEndedJob(AgentBackgroundJob::STATE_FAILED, 5);
        $unlabelledJob->label = '  ';
        self::assertSame('Background job «sandbox.exec» FAILED (ran 5 s).', $this->buildText($unlabelledJob));
    }

    public function testALongResultIsCutAndNamesWhereTheWholeLies(): void
    {
        $agentBackgroundJob = $this->buildEndedJob(AgentBackgroundJob::STATE_SUCCEEDED, 10);
        $agentBackgroundJob->outcome = AgentBackgroundJobOutcome::create(str_repeat('a', AgentBackgroundJobOutcome::TEXT_MAX_LENGTH + 50), '/workspace/build.log');

        $text = $this->buildText($agentBackgroundJob);

        self::assertStringEndsWith('… (cut — the whole result: /workspace/build.log)', $text);
        self::assertSame(AgentBackgroundJobOutcome::TEXT_MAX_LENGTH, substr_count($text, 'a') - substr_count('Background job «npm run build» SUCCEEDED (ran 10 s).… (cut — the whole result: /workspace/build.log)', 'a'));
    }

    public function testDurationsReadNaturally(): void
    {
        self::assertSame('59 s', AgentBackgroundJobEndNotification::formatDuration(59));
        self::assertSame('1 min', AgentBackgroundJobEndNotification::formatDuration(60));
        self::assertSame('4 min 12 s', AgentBackgroundJobEndNotification::formatDuration(252));
        self::assertSame('2 h 5 min', AgentBackgroundJobEndNotification::formatDuration(7500));
    }

    protected function buildText(AgentBackgroundJob $agentBackgroundJob): string
    {
        return AgentBackgroundJobEndNotification::buildFor($agentBackgroundJob, null, new DelegationSubAgentRecords(), AgentBackgroundJobs::newInstance(), DateTime::fromTimestamp(self::NOW))->text;
    }

    protected function buildEndedJob(string $state, int $ranSeconds): AgentBackgroundJob
    {
        $agentBackgroundJob = AgentBackgroundJob::newInstance();
        $agentBackgroundJob->id = 12;
        $agentBackgroundJob->rootConversationId = 10;
        $agentBackgroundJob->startedByConversationId = 10;
        $agentBackgroundJob->kind = 'sandbox.exec';
        $agentBackgroundJob->label = 'npm run build';
        $agentBackgroundJob->state = $state;
        $agentBackgroundJob->delivery = AgentBackgroundJob::DELIVERY_RESUME;
        $agentBackgroundJob->startedAt = DateTime::fromTimestamp(self::NOW - $ranSeconds);
        $agentBackgroundJob->deadlineAt = DateTime::fromTimestamp(self::NOW - $ranSeconds + 600);
        $agentBackgroundJob->endedAt = DateTime::fromTimestamp(self::NOW);
        $agentBackgroundJob->reportKind = AgentBackgroundJob::REPORT_KIND_NOTIFICATION;
        $agentBackgroundJob->liveNote = null;
        $agentBackgroundJob->outcome = null;
        return $agentBackgroundJob;
    }

    protected function buildRunningJob(int $id, string $label, int $ranSeconds): AgentBackgroundJob
    {
        $agentBackgroundJob = AgentBackgroundJob::newInstance();
        $agentBackgroundJob->id = $id;
        $agentBackgroundJob->label = $label;
        $agentBackgroundJob->state = AgentBackgroundJob::STATE_RUNNING;
        $agentBackgroundJob->startedAt = DateTime::fromTimestamp(self::NOW - $ranSeconds);
        $agentBackgroundJob->dueAt = null;
        $agentBackgroundJob->endedAt = null;
        $agentBackgroundJob->liveStatus = null;
        return $agentBackgroundJob;
    }

    protected function buildJobs(AgentBackgroundJob ...$agentBackgroundJobs): AgentBackgroundJobs
    {
        $jobs = AgentBackgroundJobs::newInstance();
        foreach ($agentBackgroundJobs as $agentBackgroundJob) {
            $jobs->add($agentBackgroundJob);
        }
        return $jobs;
    }
}
