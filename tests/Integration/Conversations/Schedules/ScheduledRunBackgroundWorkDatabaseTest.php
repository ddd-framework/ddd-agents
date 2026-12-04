<?php

declare(strict_types=1);

namespace DDD\Tests\Agents\Integration\Conversations\Schedules;

use DDD\Domain\AI\Entities\Conversations\AIConversation;
use DDD\Domain\AI\Entities\Conversations\AIConversationRunState;
use DDD\Domain\AI\Entities\Conversations\BackgroundJobs\AgentBackgroundJob;
use DDD\Domain\AI\Entities\Conversations\Schedules\AIConversationScheduleStatus;
use DDD\Domain\AI\Repo\DB\Conversations\BackgroundJobs\DBAgentBackgroundJobModel;
use DDD\Domain\AI\Repo\DB\Conversations\DBAIConversationModel;
use DDD\Domain\AI\Repo\DB\Conversations\Schedules\DBAIConversationScheduleModel;
use DDD\Domain\AI\Services\Conversations\Agent\AIConversationOwnerReportDeliveryService;
use DDD\Domain\AI\Services\Conversations\AIConversationsService;
use DDD\Domain\AI\Services\Conversations\BackgroundJobs\AgentBackgroundJobsService;
use DDD\Domain\Base\Repo\DB\Doctrine\EntityManagerFactory;
use DDD\Domain\Common\Repo\DB\Accounts\DBAccountModel;
use DDD\Infrastructure\Base\DateTime\DateTime;
use DDD\Infrastructure\Services\DDDService;
use DDD\Tests\Agents\Fixtures\BackgroundJobs\AgentBackgroundJobsServiceWithRecordedDispatches;
use DDD\Tests\Agents\Fixtures\BackgroundJobs\RecordingBackgroundJobProvider;
use DDD\Tests\Agents\Integration\Conversations\DelegationTreeDatabaseTestCase;

/**
 * A scheduled run that waits for its background jobs, on MariaDB and PostgreSQL: the late-delivery pass of
 * owed reports leaves a run whose job still wakes it (the SQL form of the shared question), the next occurrence of
 * its schedule is skipped while the run waits (`PREVIOUS_RUN_IN_PROGRESS`), and closing the schedule stops the jobs of
 * its runs with exactly one stamp.
 */
class ScheduledRunBackgroundWorkDatabaseTest extends DelegationTreeDatabaseTestCase
{
    protected const int ACCOUNT_ID = 7;

    protected const int SCHEDULE_ID = 31;

    protected const int OTHER_SCHEDULE_ID = 32;

    protected RecordingBackgroundJobProvider $recordingBackgroundJobProvider;

    protected AgentBackgroundJobsServiceWithRecordedDispatches $agentBackgroundJobsService;

    protected function setUp(): void
    {
        parent::setUp();
        DDDService::instance()->deactivateEntityRightsRestrictions();
        $this->recordingBackgroundJobProvider = new RecordingBackgroundJobProvider();
        $this->agentBackgroundJobsService = new AgentBackgroundJobsServiceWithRecordedDispatches($this->recordingBackgroundJobProvider);
        $this->replaceService(AgentBackgroundJobsService::class, $this->agentBackgroundJobsService);
        $this->insertRow(DBAccountModel::getTableName(), ['id' => self::ACCOUNT_ID, 'email' => 'owner@example.test']);
        $this->insertSchedule(self::SCHEDULE_ID);
        $this->insertSchedule(self::OTHER_SCHEDULE_ID);
    }

    protected function onTearDown(): void
    {
        DDDService::instance()->restoreEntityRightsRestrictionsStateSnapshot();
    }

    public function testTheOwedReportsPassLeavesARunThatWaitsForItsJob(): void
    {
        $owedAt = $this->formatMomentSecondsAgo(600);
        foreach ([100, 101, 102, 103] as $conversationId) {
            $this->insertRun($conversationId, self::SCHEDULE_ID, AIConversationRunState::IDLE, ['reportOwedAt' => $owedAt]);
        }
        // the run waits: its job resumes it once it ends
        $this->insertJob(100, []);
        // the job ended and was reported: the run owes its report
        $this->insertJob(101, ['state' => AgentBackgroundJob::STATE_SUCCEEDED, 'endedAt' => $owedAt, 'nextCheckAt' => null, 'reportedAt' => $owedAt, 'reportKind' => AgentBackgroundJob::REPORT_KIND_NOTIFICATION]);
        // a job that does not resume the run does not hold its report
        $this->insertJob(102, ['delivery' => AgentBackgroundJob::DELIVERY_WITHOUT_RESUME]);

        $owingConversationIds = $this->getConversationsService()->findConversationIdsOwingReports();
        sort($owingConversationIds);

        self::assertSame([101, 102, 103], $owingConversationIds);
    }

    public function testTheNextOccurrenceIsSkippedWhileThePreviousRunWaitsForItsJob(): void
    {
        $this->insertRun(110, self::SCHEDULE_ID, AIConversationRunState::IDLE);
        $schedulesService = new SchedulesServiceAskingWhetherThePreviousRunIsInProgress();
        $previousRun = $this->buildRun(110, AIConversationRunState::IDLE);
        self::assertFalse($schedulesService->askIsPreviousRunInProgress($previousRun), 'a run at rest without work is over');

        $this->insertJob(110, []);
        self::assertTrue($schedulesService->askIsPreviousRunInProgress($previousRun), 'IDLE between its turns, its job still runs');

        $this->stampJobsOfRun(110);
        self::assertFalse($schedulesService->askIsPreviousRunInProgress($previousRun), 'the job was reported: the run is over');

        self::assertTrue($schedulesService->askIsPreviousRunInProgress($this->buildRun(110, AIConversationRunState::RUNNING)), 'a turn in progress, as before');
    }

    public function testClosingTheScheduleStopsTheJobsOfItsRunsExactlyOnce(): void
    {
        $this->insertRun(120, self::SCHEDULE_ID, AIConversationRunState::IDLE);
        $this->insertRun(121, self::SCHEDULE_ID, AIConversationRunState::COMPLETED);
        $this->insertRun(130, self::OTHER_SCHEDULE_ID, AIConversationRunState::IDLE);
        $runningJob = $this->insertJob(120, []);
        $endedUnreportedJob = $this->insertJob(120, ['state' => AgentBackgroundJob::STATE_SUCCEEDED, 'endedAt' => $this->formatMomentSecondsAgo(5), 'nextCheckAt' => null]);
        $reportedAt = $this->formatMomentSecondsAgo(300);
        $reportedJob = $this->insertJob(121, ['state' => AgentBackgroundJob::STATE_SUCCEEDED, 'endedAt' => $reportedAt, 'nextCheckAt' => null, 'reportedAt' => $reportedAt, 'reportKind' => AgentBackgroundJob::REPORT_KIND_NOTIFICATION]);
        $jobOfAnotherSchedule = $this->insertJob(130, []);

        self::assertSame(1, $this->getOwnerReportDeliveryService()->stopBackgroundJobsOfRunsOfSchedule(self::SCHEDULE_ID));

        $stoppedJob = $this->agentBackgroundJobsService->findJobWithoutCache((int)$runningJob->id);
        self::assertSame(AgentBackgroundJob::STATE_CANCELLED, $stoppedJob->state);
        self::assertSame(AgentBackgroundJob::REPORT_KIND_RUN_CANCEL, $stoppedJob->reportKind);
        self::assertNotNull($stoppedJob->reportedAt);
        $stampedJob = $this->agentBackgroundJobsService->findJobWithoutCache((int)$endedUnreportedJob->id);
        self::assertSame(AgentBackgroundJob::STATE_SUCCEEDED, $stampedJob->state, 'an ended job keeps its state');
        self::assertSame(AgentBackgroundJob::REPORT_KIND_RUN_CANCEL, $stampedJob->reportKind);
        self::assertSame(AgentBackgroundJob::REPORT_KIND_NOTIFICATION, $this->agentBackgroundJobsService->findJobWithoutCache((int)$reportedJob->id)->reportKind);
        self::assertNull($this->agentBackgroundJobsService->findJobWithoutCache((int)$jobOfAnotherSchedule->id)->reportedAt ?? null, 'another schedule is not touched');
        self::assertCount(1, $this->recordingBackgroundJobProvider->cancelledJobStates, 'the work of the running job was cancelled');

        $firstStamp = $this->readReportedAt((int)$runningJob->id);
        self::assertSame(0, $this->getOwnerReportDeliveryService()->stopBackgroundJobsOfRunsOfSchedule(self::SCHEDULE_ID), 'nothing is left to stop');
        self::assertSame($firstStamp, $this->readReportedAt((int)$runningJob->id), 'exactly one stamp');
        self::assertFalse($this->agentBackgroundJobsService->endJob($stoppedJob, AgentBackgroundJob::STATE_SUCCEEDED), 'a late end of the stopped job writes nothing');
        self::assertCount(1, $this->recordingBackgroundJobProvider->cancelledJobStates);
    }

    public function testTheCloseOfTheRunsOfAScheduleStopsTheirJobs(): void
    {
        $this->insertRun(140, self::SCHEDULE_ID, AIConversationRunState::IDLE, ['reportOwedAt' => $this->formatMomentSecondsAgo(60)]);
        $runningJob = $this->insertJob(140, []);

        $this->getOwnerReportDeliveryService()->cancelRunsAndCloseReportObligationsOfSchedule(self::SCHEDULE_ID, 'ACCOUNT_ENDED');

        self::assertSame(AgentBackgroundJob::REPORT_KIND_RUN_CANCEL, $this->agentBackgroundJobsService->findJobWithoutCache((int)$runningJob->id)->reportKind);
        self::assertCount(1, $this->recordingBackgroundJobProvider->cancelledJobStates);
    }

    public function testTheCloseTakesTheClaimOfARunInFlightBeforeItStopsTheJobs(): void
    {
        // a run in flight that holds no job yet: its claim is gone before the jobs are stopped
        $this->insertRun(150, self::SCHEDULE_ID, AIConversationRunState::RUNNING, ['runToken' => 'token-of-the-run']);
        $recordedRunTokensAtJobStop = new RecordedRunTokensAtJobStop();
        $ownerReportDeliveryService = new class ($recordedRunTokensAtJobStop) extends AIConversationOwnerReportDeliveryService {
            public function __construct(protected RecordedRunTokensAtJobStop $recordedRunTokensAtJobStop)
            {
            }

            public function stopBackgroundJobsOfRunsOfSchedule(int $scheduleId, array $alsoRunConversationIds = []): int
            {
                // the claim is cleared when the jobs are stopped
                foreach ($alsoRunConversationIds as $runConversationId) {
                    $this->recordedRunTokensAtJobStop->recordRunToken($this->readRunTokenOfConversation((int)$runConversationId));
                }
                return parent::stopBackgroundJobsOfRunsOfSchedule($scheduleId, $alsoRunConversationIds);
            }

            /**
             * The stored run token of a conversation; null when none is set.
             *
             * @param int $conversationId
             * @return string|null
             */
            protected function readRunTokenOfConversation(int $conversationId): ?string
            {
                $runToken = EntityManagerFactory::getInstance()->getConnection()->fetchOne(
                    'SELECT `runToken` FROM `' . DBAIConversationModel::getTableName() . '` WHERE `id` = :id',
                    ['id' => $conversationId]
                );
                return $runToken !== false && $runToken !== null && $runToken !== '' ? (string)$runToken : null;
            }
        };

        $ownerReportDeliveryService->cancelRunsAndCloseReportObligationsOfSchedule(self::SCHEDULE_ID, 'ACCOUNT_ENDED');

        self::assertSame([null], $recordedRunTokensAtJobStop->runTokens, 'the run in flight is stamped, after its claim was cleared');
    }

    protected function insertSchedule(int $scheduleId): void
    {
        $this->insertRow(DBAIConversationScheduleModel::getTableName(), [
            'id' => $scheduleId,
            'accountId' => self::ACCOUNT_ID,
            'task' => 'a task of schedule ' . $scheduleId,
            'status' => AIConversationScheduleStatus::ACTIVE,
            'iterationsUsed' => 0,
            'failureStreak' => 0,
            'created' => $this->formatMomentSecondsAgo(86400),
        ]);
    }

    /** @param array<string, mixed> $columnValues */
    protected function insertRun(int $conversationId, int $scheduleId, string $runState, array $columnValues = []): void
    {
        $this->insertConversationOfThisEnvironment($columnValues + [
            'id' => $conversationId,
            'scheduleId' => $scheduleId,
            'accountId' => self::ACCOUNT_ID,
            'runState' => $runState,
        ]);
    }

    protected function buildRun(int $conversationId, string $runState): AIConversation
    {
        $conversation = $this->buildConversation($conversationId);
        $conversation->runState = $runState;
        $conversation->scheduleId = self::SCHEDULE_ID;
        return $conversation;
    }

    /**
     * A job of the run `$rootConversationId`, inserted through the entity (rights lifted); RUNNING and resuming unless
     * overridden.
     *
     * @param array<string, mixed> $overrides property => value (moments as `Y-m-d H:i:s`)
     */
    protected function insertJob(int $rootConversationId, array $overrides): AgentBackgroundJob
    {
        $now = time();
        $values = $overrides + [
            'rootConversationId' => $rootConversationId,
            'startedByConversationId' => $rootConversationId,
            'toolCallMessageId' => null,
            'accountId' => self::ACCOUNT_ID,
            'kind' => $this->recordingBackgroundJobProvider->kind,
            'reference' => 'ref-' . uniqid(),
            'label' => 'a job',
            'state' => AgentBackgroundJob::STATE_RUNNING,
            'delivery' => AgentBackgroundJob::DELIVERY_RESUME,
            'startedAt' => date('Y-m-d H:i:s', $now - 30),
            'deadlineAt' => date('Y-m-d H:i:s', $now + 600),
            'nextCheckAt' => date('Y-m-d H:i:s', $now + 2),
            'checkCount' => 0,
            'endedAt' => null,
            'reportedAt' => null,
            'reportKind' => null,
        ];
        $agentBackgroundJob = AgentBackgroundJob::newInstance();
        foreach ($values as $property => $value) {
            $agentBackgroundJob->$property = in_array($property, ['startedAt', 'deadlineAt', 'nextCheckAt', 'endedAt', 'reportedAt'], true) && $value !== null
                ? DateTime::fromTimestamp((int)strtotime((string)$value))
                : $value;
        }
        $agentBackgroundJob->outcome = null;
        $agentBackgroundJob->insert();
        return $this->agentBackgroundJobsService->findJobWithoutCache((int)$agentBackgroundJob->id);
    }

    protected function stampJobsOfRun(int $rootConversationId): void
    {
        $this->getDatabaseConnection()->executeStatement(
            'UPDATE `' . DBAgentBackgroundJobModel::getTableName() . '` SET `reportedAt` = :reportedAt, `reportKind` = :reportKind WHERE `rootConversationId` = :rootConversationId',
            ['reportedAt' => $this->formatMomentSecondsAgo(1), 'reportKind' => AgentBackgroundJob::REPORT_KIND_NOTIFICATION, 'rootConversationId' => $rootConversationId]
        );
    }

    protected function readReportedAt(int $jobId): string
    {
        return (string)$this->getDatabaseConnection()->fetchOne(
            'SELECT `reportedAt` FROM `' . DBAgentBackgroundJobModel::getTableName() . '` WHERE `id` = :id',
            ['id' => $jobId]
        );
    }

    protected function getConversationsService(): AIConversationsService
    {
        /** @var AIConversationsService $aIConversationsService */
        $aIConversationsService = DDDService::instance()->getService(AIConversationsService::class);
        return $aIConversationsService;
    }

    protected function getOwnerReportDeliveryService(): AIConversationOwnerReportDeliveryService
    {
        /** @var AIConversationOwnerReportDeliveryService $aIConversationOwnerReportDeliveryService */
        $aIConversationOwnerReportDeliveryService = DDDService::instance()->getService(AIConversationOwnerReportDeliveryService::class);
        return $aIConversationOwnerReportDeliveryService;
    }
}

