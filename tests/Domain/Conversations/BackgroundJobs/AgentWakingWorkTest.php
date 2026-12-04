<?php

declare(strict_types=1);

namespace DDD\Tests\Agents\Domain\Conversations\BackgroundJobs;

use DDD\Domain\AI\Entities\Conversations\AIConversation;
use DDD\Domain\AI\Entities\Conversations\BackgroundJobs\AgentBackgroundJob;
use DDD\Domain\AI\Entities\Conversations\BackgroundJobs\AgentBackgroundJobs;
use DDD\Domain\AI\Entities\Conversations\BackgroundJobs\AgentWakingWork;
use DDD\Domain\AI\Services\Conversations\AIConversationRunClaimsService;
use DDD\Domain\AI\Services\Conversations\BackgroundJobs\AgentBackgroundJobsService;
use DDD\Domain\AI\Services\Conversations\BackgroundJobs\AgentWakingWorkService;
use DDD\Infrastructure\Base\DateTime\DateTime;
use DDD\Tests\Agents\Fixtures\BackgroundJobs\AgentBackgroundJobsServiceWithInMemoryRows;
use DDD\Tests\Agents\Fixtures\BackgroundJobs\RecordingBackgroundJobProvider;
use DDD\Tests\Agents\Support\UnitTestCase;
use RuntimeException;

/**
 * The shared question: a waking job of a root, a sub-agent run, both, neither; a child asks only for its sub-agents; a
 * job without waking and a reported job do not count; the fail-soft variant; the value object.
 */
class AgentWakingWorkTest extends UnitTestCase
{
    protected AgentBackgroundJobsServiceWithInMemoryRows $agentBackgroundJobsService;

    protected function setUp(): void
    {
        parent::setUp();
        $this->agentBackgroundJobsService = new AgentBackgroundJobsServiceWithInMemoryRows(new RecordingBackgroundJobProvider());
    }

    public function testTheValueObjectSaysWhetherAnythingWakes(): void
    {
        $nothing = AgentWakingWork::create(false, AgentBackgroundJobs::newInstance());
        self::assertFalse($nothing->hasAny());
        self::assertFalse($nothing->hasUnreportedBackgroundJob());
        self::assertTrue(AgentWakingWork::create(true, AgentBackgroundJobs::newInstance())->hasAny());
        $jobs = AgentBackgroundJobs::newInstance();
        $job = AgentBackgroundJob::newInstance();
        $job->id = 1;
        $jobs->add($job);
        $withJob = AgentWakingWork::create(false, $jobs);
        self::assertTrue($withJob->hasAny());
        self::assertTrue($withJob->hasUnreportedBackgroundJob());
        self::assertSame(0, (new AgentWakingWork())->unreportedBackgroundJobs->count());
    }

    public function testAnUnreportedWakingJobOfTheRootWakes(): void
    {
        $agentWakingWorkService = $this->buildWakingWorkService(false);
        self::assertFalse($agentWakingWorkService->hasUnfinishedWorkThatWakes($this->buildConversation(10)));

        $this->agentBackgroundJobsService->storeRunningJob('test.recording', 10, null, AgentBackgroundJob::DELIVERY_WITHOUT_RESUME);
        self::assertFalse($agentWakingWorkService->hasUnfinishedWorkThatWakes($this->buildConversation(10)), 'an end without waking does not count');

        $wakingJob = $this->agentBackgroundJobsService->storeRunningJob('test.recording', 10);
        self::assertTrue($agentWakingWorkService->hasUnfinishedWorkThatWakes($this->buildConversation(10)));
        $wakingWork = $agentWakingWorkService->findWakingWork($this->buildConversation(10));
        self::assertFalse($wakingWork->hasUnfinishedSubAgentRun);
        self::assertSame([(int)$wakingJob->id], $this->collectIds($wakingWork->unreportedBackgroundJobs));

        $this->agentBackgroundJobsService->claimEndOfJob($wakingJob, AgentBackgroundJob::STATE_SUCCEEDED);
        self::assertTrue($agentWakingWorkService->hasUnfinishedWorkThatWakes($this->buildConversation(10)), 'an ended job still wakes until it is reported');
        $this->agentBackgroundJobsService->stampJobReported($wakingJob, AgentBackgroundJob::REPORT_KIND_NOTIFICATION, $this->agentBackgroundJobsService->createNow());
        self::assertFalse($agentWakingWorkService->hasUnfinishedWorkThatWakes($this->buildConversation(10)));
    }

    /**
     * The checked stop's variant: a job still RUNNING past its deadline plus the reaper's grace no longer counts (a
     * stalled reaper or worker would suspend the check for good); within the grace it counts, and the other readers
     * keep the job until it is reported. An ended job past its deadline still counts until it is reported.
     */
    public function testAJobRunningPastItsDeadlineAndTheGraceNoLongerSuspendsTheCheckedStop(): void
    {
        $agentWakingWorkService = $this->buildWakingWorkService(false);
        $wakingJob = $this->agentBackgroundJobsService->storeRunningJob('test.recording', 10);
        $now = $this->agentBackgroundJobsService->createNow()->getTimestamp();
        $graceSeconds = $this->agentBackgroundJobsService->getOverdueCheckGraceSeconds();

        $this->agentBackgroundJobsService->row((int)$wakingJob->id)->deadlineAt = DateTime::fromTimestamp($now - $graceSeconds + 5);
        self::assertTrue($agentWakingWorkService->hasUnfinishedWorkThatWakesWithinItsDeadlineWithoutThrowing($this->buildConversation(10)), 'within the grace');

        $this->agentBackgroundJobsService->row((int)$wakingJob->id)->deadlineAt = DateTime::fromTimestamp($now - $graceSeconds - 5);
        self::assertFalse($agentWakingWorkService->hasUnfinishedWorkThatWakesWithinItsDeadlineWithoutThrowing($this->buildConversation(10)), 'past the deadline and the grace');
        self::assertTrue($agentWakingWorkService->hasUnfinishedWorkThatWakes($this->buildConversation(10)), 'the other readers keep the job until it is reported');

        $this->agentBackgroundJobsService->claimEndOfJob($wakingJob, AgentBackgroundJob::STATE_TIMED_OUT);
        self::assertTrue($agentWakingWorkService->hasUnfinishedWorkThatWakesWithinItsDeadlineWithoutThrowing($this->buildConversation(10)), 'an ended job wakes until it is reported');
        self::assertTrue($this->buildWakingWorkService(true)->hasUnfinishedWorkThatWakesWithinItsDeadlineWithoutThrowing($this->buildConversation(11)), 'a sub-agent run counts as before');
    }

    public function testAChildAsksOnlyForItsSubAgents(): void
    {
        $this->agentBackgroundJobsService->storeRunningJob('test.recording', 10, 11);
        $child = $this->buildConversation(11, 10);

        self::assertFalse($this->buildWakingWorkService(false)->hasUnfinishedWorkThatWakes($child));
        self::assertTrue($this->buildWakingWorkService(true)->hasUnfinishedWorkThatWakes($child));
        self::assertSame(0, $this->buildWakingWorkService(true)->findWakingWork($child)->unreportedBackgroundJobs->count());
    }

    public function testASubAgentRunWakesTheRoot(): void
    {
        $wakingWork = $this->buildWakingWorkService(true)->findWakingWork($this->buildConversation(10));

        self::assertTrue($wakingWork->hasUnfinishedSubAgentRun);
        self::assertTrue($wakingWork->hasAny());
    }

    public function testTheFailSoftVariantAnswersFalseOnAFailedRead(): void
    {
        $agentWakingWorkService = $this->buildWakingWorkService(false, true);

        self::assertFalse($agentWakingWorkService->hasUnfinishedWorkThatWakesWithoutThrowing($this->buildConversation(10)));
        self::assertSame(1, $agentWakingWorkService->loggedReadFailures);
    }

    public function testTheSqlConditionQuotesInBackticksAndKeepsTheCallersExpression(): void
    {
        // backticks like every raw statement of the package: the framework's BacktickQuoteMiddleware rewrites them on PostgreSQL
        $callersExpression = '`c`.`id`';

        $agentWakingWorkService = new class extends AgentWakingWorkService {
            protected function quoteLiteral(string $value): string
            {
                return "'" . $value . "'";
            }
        };
        $conditionSql = $agentWakingWorkService->buildHasUnfinishedWorkThatWakesSql($callersExpression);

        self::assertSame(3, substr_count($conditionSql, $callersExpression), 'the job root, the child root and the child itself');
        self::assertStringContainsString('`' . AgentWakingWorkService::WAKING_JOB_ALIAS . '`.`reportedAt`', $conditionSql);
    }

    protected function buildWakingWorkService(bool $subAgentRuns, bool $readFails = false): AgentWakingWorkService
    {
        $runClaimsService = new class($subAgentRuns, $readFails) extends AIConversationRunClaimsService {
            public function __construct(public bool $subAgentRuns, public bool $readFails)
            {
            }

            public function hasUnfinishedSubAgentRunThatResumesParent(AIConversation $parentConversation): bool
            {
                if ($this->readFails) {
                    throw new RuntimeException('database gone');
                }
                return $this->subAgentRuns;
            }
        };
        return new class($this->agentBackgroundJobsService, $runClaimsService) extends AgentWakingWorkService {
            public int $loggedReadFailures = 0;

            public function __construct(public AgentBackgroundJobsService $agentBackgroundJobsService, public AIConversationRunClaimsService $aIConversationRunClaimsService)
            {
            }

            protected function jobsService(): AgentBackgroundJobsService
            {
                return $this->agentBackgroundJobsService;
            }

            protected function runClaimsService(): AIConversationRunClaimsService
            {
                return $this->aIConversationRunClaimsService;
            }

            protected function logReadFailure(\Throwable $readFailure, AIConversation $conversation): void
            {
                $this->loggedReadFailures++;
            }
        };
    }

    protected function buildConversation(int $id, ?int $rootConversationId = null): AIConversation
    {
        $conversation = AIConversation::newInstance();
        $conversation->id = $id;
        $conversation->rootConversationId = $rootConversationId;
        return $conversation;
    }

    /** @return int[] */
    protected function collectIds(AgentBackgroundJobs $agentBackgroundJobs): array
    {
        $ids = [];
        foreach ($agentBackgroundJobs->getElements() as $agentBackgroundJob) {
            $ids[] = (int)$agentBackgroundJob->id;
        }
        return $ids;
    }
}
