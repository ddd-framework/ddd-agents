<?php

declare(strict_types=1);

namespace DDD\Tests\Agents\Integration\Conversations;

use DDD\Domain\AI\Entities\Conversations\AIConversationRunState;
use DDD\Domain\AI\Entities\Conversations\Agent\AgentToolCallProvenance;
use DDD\Domain\AI\Entities\Conversations\BackgroundJobs\AgentBackgroundJob;
use DDD\Domain\AI\Entities\Conversations\BackgroundJobs\AgentBackgroundJobStart;
use DDD\Domain\AI\Entities\Conversations\Messages\AIConversationMessage;
use DDD\Domain\AI\Exceptions\Conversations\AgentRunClaimLostException;
use DDD\Domain\AI\Repo\DB\Conversations\BackgroundJobs\DBAgentBackgroundJobModel;
use DDD\Domain\AI\Repo\DB\Conversations\BackgroundJobs\DBAgentBackgroundJobs;
use DDD\Domain\AI\Repo\DB\Conversations\DBAIConversationModel;
use DDD\Domain\AI\Repo\DB\Conversations\Messages\DBAIConversationMessageModel;
use DDD\Domain\AI\Services\Conversations\AIConversationRunClaimsService;
use DDD\Domain\AI\Services\Conversations\BackgroundJobs\AgentBackgroundJobsService;
use DDD\Domain\AI\Services\Conversations\BackgroundJobs\ToolCalls\AgentToolCallBackgroundJobsService;
use DDD\Domain\Base\Repo\DB\DBEntity;
use DDD\Domain\Common\Entities\Accounts\Account;
use DDD\Domain\Common\Entities\Roles\Role;
use DDD\Domain\Common\Entities\Roles\Roles;
use DDD\Infrastructure\Base\DateTime\DateTime;
use DDD\Infrastructure\Services\AuthService;
use DDD\Infrastructure\Services\DDDService;
use DDD\Tests\Agents\Fixtures\BackgroundJobs\AgentBackgroundJobsServiceWithRecordedDispatches;
use DDD\Tests\Agents\Fixtures\BackgroundJobs\RecordingBackgroundJobProvider;
use Throwable;

/**
 * The background jobs on MariaDB and PostgreSQL: a start against a stopped turn (claim lost: nothing written), two ends
 * of one job (one wins), the report exactly once (stamp and signal row), a report after a stop's stamp writes nothing,
 * a deleted root, the three reaper queries and the rights of the table.
 */
class AgentBackgroundJobsDatabaseTest extends DelegationTreeDatabaseTestCase
{
    public const int ACCOUNT_ID = 7;
    public const int OTHER_ACCOUNT_ID = 8;

    protected RecordingBackgroundJobProvider $recordingBackgroundJobProvider;

    protected AgentBackgroundJobsServiceWithRecordedDispatches $agentBackgroundJobsService;

    protected ?Account $accountBefore = null;

    protected function setUp(): void
    {
        parent::setUp();
        $this->accountBefore = AuthService::instance()->getAccount();
        $this->recordingBackgroundJobProvider = new RecordingBackgroundJobProvider();
        $this->agentBackgroundJobsService = new AgentBackgroundJobsServiceWithRecordedDispatches($this->recordingBackgroundJobProvider);
        $this->insertConversationOfThisEnvironment([
            'id' => self::PARENT_CONVERSATION_ID,
            'runState' => AIConversationRunState::RUNNING,
            'runToken' => 'token-of-this-turn',
        ]);
    }

    protected function onTearDown(): void
    {
        AIConversationRunClaimsService::forgetRunTokensClaimedInThisProcess();
        if ($this->accountBefore !== null) {
            AuthService::instance()->setAccount($this->accountBefore);
        }
    }

    public function testAStartUnderTheTurnsClaimWritesTheRowAndSchedulesTheFirstCheck(): void
    {
        $this->adoptRunToken('token-of-this-turn');

        $agentBackgroundJob = $this->agentBackgroundJobsService->startJob($this->buildProvenance(), $this->buildStart());

        $storedJob = $this->agentBackgroundJobsService->findJobWithoutCache((int)$agentBackgroundJob->id);
        self::assertNotNull($storedJob);
        self::assertSame(self::PARENT_CONVERSATION_ID, $storedJob->rootConversationId);
        self::assertSame(AgentBackgroundJob::STATE_RUNNING, $storedJob->state);
        self::assertSame(self::ACCOUNT_ID, $storedJob->accountId);
        self::assertNotNull($storedJob->nextCheckAt);
        self::assertCount(1, $this->agentBackgroundJobsService->dispatchedCheckMessages);
        self::assertTrue($this->agentBackgroundJobsService->hasJobOfRootConversation($this->buildConversation(self::PARENT_CONVERSATION_ID)));
        self::assertTrue($this->agentBackgroundJobsService->hasJobOfReference($this->recordingBackgroundJobProvider->kind, 'sandbox-1:exec-9'));
    }

    public function testAStartAfterTheTurnWasStoppedWritesNothing(): void
    {
        $this->adoptRunToken('token-of-a-stopped-turn');

        try {
            $this->agentBackgroundJobsService->startJob($this->buildProvenance(), $this->buildStart());
            self::fail('the start must fail with the lost claim');
        } catch (AgentRunClaimLostException) {
        }

        self::assertSame(0, $this->countJobRows());
        self::assertSame([], $this->agentBackgroundJobsService->dispatchedCheckMessages);
    }

    public function testOfTwoEndsOfOneJobOneWins(): void
    {
        $firstHolder = $this->insertRunningJob();
        $secondHolder = $this->agentBackgroundJobsService->findJobWithoutCache((int)$firstHolder->id);

        self::assertTrue($this->agentBackgroundJobsService->endJob($firstHolder, AgentBackgroundJob::STATE_SUCCEEDED));
        self::assertFalse($this->agentBackgroundJobsService->endJob($secondHolder, AgentBackgroundJob::STATE_FAILED));

        $storedJob = $this->agentBackgroundJobsService->findJobWithoutCache((int)$firstHolder->id);
        self::assertSame(AgentBackgroundJob::STATE_SUCCEEDED, $storedJob->state);
        self::assertSame('done', $storedJob->outcome?->text);
        self::assertSame(1, $this->countSignalRows(AIConversationMessage::SIGNAL_SOURCE_BACKGROUND_JOB_ENDED));
    }

    public function testTheReportIsWrittenExactlyOnce(): void
    {
        $agentBackgroundJob = $this->insertRunningJob();
        $this->agentBackgroundJobsService->endJob($agentBackgroundJob, AgentBackgroundJob::STATE_SUCCEEDED);

        self::assertFalse($this->agentBackgroundJobsService->agentBackgroundJobNotificationsService->notifyRootOfJobEnd($agentBackgroundJob));

        $storedJob = $this->agentBackgroundJobsService->findJobWithoutCache((int)$agentBackgroundJob->id);
        self::assertSame(AgentBackgroundJob::REPORT_KIND_NOTIFICATION, $storedJob->reportKind);
        self::assertSame(1, $this->countSignalRows(AIConversationMessage::SIGNAL_SOURCE_BACKGROUND_JOB_ENDED));
        self::assertSame([self::PARENT_CONVERSATION_ID], $this->agentBackgroundJobsService->agentBackgroundJobNotificationsService->resumedRootIds);
    }

    public function testAReportAfterTheStopsStampWritesNothing(): void
    {
        $runningJob = $this->insertRunningJob();
        $endingJob = $this->insertRunningJob();
        $this->agentBackgroundJobsService->claimEndOfJob($endingJob, AgentBackgroundJob::STATE_SUCCEEDED);
        $connection = $this->getDatabaseConnection();
        $connection->beginTransaction();
        try {
            $runningJobs = $this->agentBackgroundJobsService->stampJobsOfStoppedConversationEndedAndReported(
                $this->buildConversation(self::PARENT_CONVERSATION_ID),
                DateTime::fromTimestamp(time()),
                AgentBackgroundJob::REPORT_KIND_TURN_STOP
            );
            $connection->commit();
        } catch (Throwable $stampFailure) {
            $connection->rollBack();
            throw $stampFailure;
        }
        self::assertSame([(int)$runningJob->id], $this->collectIds($runningJobs->getElements()));

        self::assertFalse($this->agentBackgroundJobsService->endJob($runningJob, AgentBackgroundJob::STATE_SUCCEEDED));
        self::assertFalse($this->agentBackgroundJobsService->agentBackgroundJobNotificationsService->notifyRootOfJobEnd($endingJob));

        self::assertSame(0, $this->countSignalRows(AIConversationMessage::SIGNAL_SOURCE_BACKGROUND_JOB_ENDED));
        self::assertSame(AgentBackgroundJob::STATE_CANCELLED, $this->agentBackgroundJobsService->findJobWithoutCache((int)$runningJob->id)->state);
        self::assertSame(AgentBackgroundJob::STATE_SUCCEEDED, $this->agentBackgroundJobsService->findJobWithoutCache((int)$endingJob->id)->state);
    }

    public function testTheEndOfAJobOfADeletedRootIsStampedWithoutARow(): void
    {
        $agentBackgroundJob = $this->insertRunningJob();
        $this->getDatabaseConnection()->executeStatement(
            'UPDATE `' . DBAIConversationModel::getTableName() . '` SET `deletedAt` = :deletedAt WHERE `id` = :id',
            ['deletedAt' => date('Y-m-d H:i:s'), 'id' => self::PARENT_CONVERSATION_ID]
        );

        self::assertTrue($this->agentBackgroundJobsService->endJob($agentBackgroundJob, AgentBackgroundJob::STATE_SUCCEEDED));

        self::assertSame(AgentBackgroundJob::REPORT_KIND_CONVERSATION_DELETED, $this->agentBackgroundJobsService->findJobWithoutCache((int)$agentBackgroundJob->id)->reportKind);
        self::assertSame(0, $this->countSignalRows(AIConversationMessage::SIGNAL_SOURCE_BACKGROUND_JOB_ENDED));
    }

    public function testARootDeletedAfterTheReadBeforeTheFenceGetsNoRow(): void
    {
        $agentBackgroundJob = $this->insertRunningJob();
        self::assertTrue($this->agentBackgroundJobsService->claimEndOfJob($agentBackgroundJob, AgentBackgroundJob::STATE_SUCCEEDED));
        // the notifier read the root before the owner's delete wrote its mark
        $rootReadBeforeTheDelete = \DDD\Domain\AI\Entities\Conversations\AIConversation::newInstance();
        $rootReadBeforeTheDelete->id = self::PARENT_CONVERSATION_ID;
        $this->agentBackgroundJobsService->agentBackgroundJobNotificationsService->rootReadBeforeTheFence = $rootReadBeforeTheDelete;
        $this->getDatabaseConnection()->executeStatement(
            'UPDATE `' . DBAIConversationModel::getTableName() . '` SET `deletedAt` = :deletedAt WHERE `id` = :id',
            ['deletedAt' => date('Y-m-d H:i:s'), 'id' => self::PARENT_CONVERSATION_ID]
        );

        self::assertFalse($this->agentBackgroundJobsService->agentBackgroundJobNotificationsService->notifyRootOfJobEnd($agentBackgroundJob));

        self::assertSame(AgentBackgroundJob::REPORT_KIND_CONVERSATION_DELETED, $this->agentBackgroundJobsService->findJobWithoutCache((int)$agentBackgroundJob->id)->reportKind);
        self::assertSame(0, $this->countSignalRows(AIConversationMessage::SIGNAL_SOURCE_BACKGROUND_JOB_ENDED));
    }

    public function testTheOutcomeIsStoredOnceAndTheOwnersStopNamesItself(): void
    {
        $endedJob = $this->insertRunningJob();
        self::assertTrue($this->agentBackgroundJobsService->claimEndOfJob($endedJob, AgentBackgroundJob::STATE_SUCCEEDED));
        $readBySecondCollector = $this->agentBackgroundJobsService->findJobWithoutCache((int)$endedJob->id);
        $this->agentBackgroundJobsService->collectAndStoreOutcomeOfEndedJob($endedJob, \DDD\Domain\AI\Entities\Conversations\BackgroundJobs\AgentBackgroundJobOutcome::create('42 rows'));
        $secondOutcome = $this->agentBackgroundJobsService->collectAndStoreOutcomeOfEndedJob($readBySecondCollector, \DDD\Domain\AI\Entities\Conversations\BackgroundJobs\AgentBackgroundJobOutcome::create('The result could not be collected'));
        self::assertSame('42 rows', $secondOutcome->text);
        self::assertSame('42 rows', $this->agentBackgroundJobsService->findJobWithoutCache((int)$endedJob->id)->outcome?->text);

        $runningJob = $this->insertRunningJob();
        $rootConversation = \DDD\Domain\AI\Entities\Conversations\AIConversation::newInstance();
        $rootConversation->id = self::PARENT_CONVERSATION_ID;
        // the statement of the owner's stop alone (its notification is the next step)
        $stopStatement = new \ReflectionMethod($this->agentBackgroundJobsService, 'updateStopByOwner');
        self::assertTrue($stopStatement->invoke($this->agentBackgroundJobsService, $runningJob, self::PARENT_CONVERSATION_ID, new DateTime()));
        $stoppedJob = $this->agentBackgroundJobsService->findJobWithoutCache((int)$runningJob->id);
        self::assertSame(AgentBackgroundJob::STATE_CANCELLED, $stoppedJob->state);
        self::assertSame(AgentBackgroundJob::REPORT_KIND_OWNER_STOP, $stoppedJob->reportKind);
        self::assertNull($stoppedJob->reportedAt ?? null, 'unreported until its notification');
    }

    public function testEveryEndStatementClearsTheLiveStatusAndSetsUpdated(): void
    {
        $succeededJob = $this->insertJobWithStaleReading();
        self::assertTrue($this->agentBackgroundJobsService->endJob($succeededJob, AgentBackgroundJob::STATE_SUCCEEDED));
        $this->assertStoredEndWithoutLiveStatus((int)$succeededJob->id, AgentBackgroundJob::STATE_SUCCEEDED);

        $failedJob = $this->insertJobWithStaleReading();
        self::assertTrue($this->agentBackgroundJobsService->claimEndOfJob($failedJob, AgentBackgroundJob::STATE_FAILED));
        $this->assertStoredEndWithoutLiveStatus((int)$failedJob->id, AgentBackgroundJob::STATE_FAILED);

        $timedOutJob = $this->insertJobWithStaleReading(['nextCheckAt' => null, 'deadlineAt' => $this->formatMomentSecondsAgo(5)]);
        self::assertSame(1, $this->agentBackgroundJobsService->endJobsPastDeadline());
        $this->assertStoredEndWithoutLiveStatus((int)$timedOutJob->id, AgentBackgroundJob::STATE_TIMED_OUT);

        $rootConversation = $this->buildConversation(self::PARENT_CONVERSATION_ID);
        $stoppedByAgentJob = $this->insertJobWithStaleReading();
        self::assertNotNull($this->agentBackgroundJobsService->stopJobByAgent($rootConversation, (int)$stoppedByAgentJob->id));
        $this->assertStoredEndWithoutLiveStatus((int)$stoppedByAgentJob->id, AgentBackgroundJob::STATE_CANCELLED);

        $stoppedByOwnerJob = $this->insertJobWithStaleReading();
        $stopStatement = new \ReflectionMethod($this->agentBackgroundJobsService, 'updateStopByOwner');
        self::assertTrue($stopStatement->invoke($this->agentBackgroundJobsService, $stoppedByOwnerJob, self::PARENT_CONVERSATION_ID, DateTime::fromTimestamp(time())));
        $this->assertStoredEndWithoutLiveStatus((int)$stoppedByOwnerJob->id, AgentBackgroundJob::STATE_CANCELLED);

        $answeredByTheTurnJob = $this->insertJobWithStaleReading();
        /** @var AgentToolCallBackgroundJobsService $agentToolCallBackgroundJobsService */
        $agentToolCallBackgroundJobsService = DDDService::instance()->getService(AgentToolCallBackgroundJobsService::class);
        self::assertTrue($agentToolCallBackgroundJobsService->endJobAsReportedByTheTurn($answeredByTheTurnJob, AgentBackgroundJob::STATE_SUCCEEDED));
        $this->assertStoredEndWithoutLiveStatus((int)$answeredByTheTurnJob->id, AgentBackgroundJob::STATE_SUCCEEDED);

        $stampedJob = $this->insertJobWithStaleReading();
        $connection = $this->getDatabaseConnection();
        $connection->beginTransaction();
        try {
            $this->agentBackgroundJobsService->stampJobsOfStoppedConversationEndedAndReported($rootConversation, DateTime::fromTimestamp(time()), AgentBackgroundJob::REPORT_KIND_RUN_CANCEL);
            $connection->commit();
        } catch (Throwable $stampFailure) {
            $connection->rollBack();
            throw $stampFailure;
        }
        $this->assertStoredEndWithoutLiveStatus((int)$stampedJob->id, AgentBackgroundJob::STATE_CANCELLED);
    }

    public function testALegacyRowEndedWithAStaleReadingIsReadWithoutIt(): void
    {
        $legacyJob = $this->insertRunningJob(['state' => AgentBackgroundJob::STATE_SUCCEEDED, 'nextCheckAt' => null, 'endedAt' => $this->formatMomentSecondsAgo(60)]);
        $runningJob = $this->insertRunningJob();
        $this->getDatabaseConnection()->executeStatement(
            'UPDATE `' . DBAgentBackgroundJobModel::getTableName() . '` SET `liveStatus` = :liveStatus, `updated` = NULL',
            ['liveStatus' => AgentBackgroundJob::LIVE_STATUS_RUNNING]
        );

        self::assertSame(AgentBackgroundJob::LIVE_STATUS_RUNNING, $this->readStoredRow((int)$legacyJob->id)['liveStatus'], 'the row itself stays as it was');
        self::assertNull($this->agentBackgroundJobsService->findJobWithoutCache((int)$legacyJob->id)->liveStatus, 'the end state wins over the stale reading');
        self::assertSame(AgentBackgroundJob::LIVE_STATUS_RUNNING, $this->agentBackgroundJobsService->findJobWithoutCache((int)$runningJob->id)->liveStatus, 'a running job keeps its reading');
        $jobsOfRoot = $this->agentBackgroundJobsService->findJobsOfRootConversation($this->buildConversation(self::PARENT_CONVERSATION_ID));
        foreach ($jobsOfRoot->getElements() as $jobOfRoot) {
            self::assertSame($jobOfRoot->hasEnded() ? null : AgentBackgroundJob::LIVE_STATUS_RUNNING, $jobOfRoot->liveStatus, 'a set read the same way');
        }
    }

    /**
     * A running job whose row carries the reading `RUNNING` and no `updated` (the shape a stale end left behind).
     *
     * @param array<string, mixed> $overrides
     */
    protected function insertJobWithStaleReading(array $overrides = []): AgentBackgroundJob
    {
        $agentBackgroundJob = $this->insertRunningJob($overrides);
        $this->getDatabaseConnection()->executeStatement(
            'UPDATE `' . DBAgentBackgroundJobModel::getTableName() . '` SET `liveStatus` = :liveStatus, `updated` = NULL WHERE `id` = :id',
            ['liveStatus' => AgentBackgroundJob::LIVE_STATUS_RUNNING, 'id' => (int)$agentBackgroundJob->id]
        );
        return $this->agentBackgroundJobsService->findJobWithoutCache((int)$agentBackgroundJob->id);
    }

    protected function assertStoredEndWithoutLiveStatus(int $agentBackgroundJobId, string $endState): void
    {
        $storedRow = $this->readStoredRow($agentBackgroundJobId);
        self::assertSame($endState, $storedRow['state']);
        self::assertNull($storedRow['liveStatus'], 'job ' . $agentBackgroundJobId . ': the end clears the live status');
        self::assertNotNull($storedRow['updated'], 'job ' . $agentBackgroundJobId . ': the end sets updated');
    }

    /** @return array<string, mixed> */
    protected function readStoredRow(int $agentBackgroundJobId): array
    {
        return $this->getDatabaseConnection()->fetchAssociative(
            'SELECT `state`, `liveStatus`, `updated` FROM `' . DBAgentBackgroundJobModel::getTableName() . '` WHERE `id` = :id',
            ['id' => $agentBackgroundJobId]
        );
    }

    public function testTheJobsSinceTheOwnersNewestMessageAreCounted(): void
    {
        $count = new \ReflectionMethod($this->agentBackgroundJobsService, 'countJobsStartedSinceNewestOwnerMessage');
        $this->insertRunningJob(['startedAt' => $this->formatMomentSecondsAgo(600)]);
        $this->insertRunningJob(['startedAt' => $this->formatMomentSecondsAgo(400)]);
        self::assertSame(2, $count->invoke($this->agentBackgroundJobsService, self::PARENT_CONVERSATION_ID), 'the owner never wrote: every job counts');

        $this->insertOwnerTextRow(9301, 1, $this->formatMomentSecondsAgo(500));
        $this->insertOwnerTextRow(9302, 2, $this->formatMomentSecondsAgo(300), truncated: true);
        $this->insertRunningJob(['startedAt' => $this->formatMomentSecondsAgo(100), 'state' => AgentBackgroundJob::STATE_SUCCEEDED]);

        self::assertSame(2, $count->invoke($this->agentBackgroundJobsService, self::PARENT_CONVERSATION_ID), 'the jobs after the newest kept owner message, reported ones too');
        self::assertSame(0, $count->invoke($this->agentBackgroundJobsService, 4242));
    }

    protected function insertOwnerTextRow(int $messageId, int $indexInConversation, string $created, bool $truncated = false): void
    {
        $this->insertRow(DBAIConversationMessageModel::getTableName(), [
            'id' => $messageId,
            'aiConversationId' => self::PARENT_CONVERSATION_ID,
            'indexInConversation' => $indexInConversation,
            'messageType' => AIConversationMessage::MESSAGE_TEXT,
            'role' => AIConversationMessage::ROLE_USER,
            'authorType' => AIConversationMessage::AUTHOR_USER,
            'message' => 'owner text ' . $messageId,
            'created' => $created,
            'truncatedAt' => $truncated ? $created : null,
        ]);
    }

    public function testTheReaperQueries(): void
    {
        $overdueJob = $this->insertRunningJob(['nextCheckAt' => $this->formatMomentSecondsAgo(120)]);
        $dueJob = $this->insertRunningJob(['nextCheckAt' => $this->formatMomentSecondsAgo(10)]);
        $selfReportingJobPastDeadline = $this->insertRunningJob(['nextCheckAt' => null, 'deadlineAt' => $this->formatMomentSecondsAgo(5)]);
        $lostReportJob = $this->insertRunningJob([
            'state' => AgentBackgroundJob::STATE_SUCCEEDED,
            'nextCheckAt' => null,
            'endedAt' => $this->formatMomentSecondsAgo(300),
        ]);

        self::assertSame(1, $this->agentBackgroundJobsService->redispatchOverdueChecks());
        self::assertSame((int)$overdueJob->id, $this->agentBackgroundJobsService->dispatchedCheckMessages[0]['agentBackgroundJobId']);
        self::assertSame(0, $this->agentBackgroundJobsService->dispatchedCheckMessages[0]['delaySeconds']);
        self::assertSame(1, $this->agentBackgroundJobsService->endJobsPastDeadline());
        self::assertSame(AgentBackgroundJob::STATE_TIMED_OUT, $this->agentBackgroundJobsService->findJobWithoutCache((int)$selfReportingJobPastDeadline->id)->state);
        self::assertSame(1, $this->agentBackgroundJobsService->agentBackgroundJobNotificationsService->notifyUnreportedJobEnds());
        $reportedJob = $this->agentBackgroundJobsService->findJobWithoutCache((int)$lostReportJob->id);
        self::assertNotNull($reportedJob->reportedAt);
        self::assertSame('done', $reportedJob->outcome?->text, 'the missing outcome was collected first');
        self::assertSame(AgentBackgroundJob::STATE_RUNNING, $this->agentBackgroundJobsService->findJobWithoutCache((int)$dueJob->id)->state);
    }

    public function testTheCheckedStopsReadLeavesOutAJobRunningPastItsDeadlineAndTheGrace(): void
    {
        $graceSeconds = $this->agentBackgroundJobsService->getOverdueCheckGraceSeconds();
        $stalledJob = $this->insertRunningJob(['deadlineAt' => $this->formatMomentSecondsAgo($graceSeconds + 30)]);
        $rootConversation = $this->buildConversation(self::PARENT_CONVERSATION_ID);

        self::assertFalse($this->agentBackgroundJobsService->hasUnreportedResumingJobWithinItsDeadlineOfRootConversation($rootConversation), 'stalled past the deadline and the grace');
        self::assertTrue($this->agentBackgroundJobsService->hasUnreportedResumingJobOfRootConversation($rootConversation), 'the shared read keeps it until it is reported');

        $this->insertRunningJob(['deadlineAt' => $this->formatMomentSecondsAgo($graceSeconds - 30)]);
        self::assertTrue($this->agentBackgroundJobsService->hasUnreportedResumingJobWithinItsDeadlineOfRootConversation($rootConversation), 'within the grace');
        self::assertNotNull($stalledJob->id);
    }

    public function testTheTableIsReadByItsAccountAndNothingIsCreatedWithTheRightsOn(): void
    {
        $ownJob = $this->insertRunningJob();
        $this->insertRunningJob(['accountId' => self::OTHER_ACCOUNT_ID]);
        $this->authenticateAsAccount(self::ACCOUNT_ID);
        $rightsBefore = DBEntity::getApplyRightsRestrictions();
        DBEntity::setApplyRightsRestrictions(true);
        try {
            $readableJobs = (new DBAgentBackgroundJobs())->find(DBAgentBackgroundJobs::createQueryBuilder(), false);
            self::assertSame([(int)$ownJob->id], $this->collectIds($readableJobs?->getElements() ?? []));

            $newJob = AgentBackgroundJob::newInstance();
            $this->fillRow($newJob, []);
            $insertOutcome = 'written without an error';
            try {
                $newJob->insert();
            } catch (Throwable $insertRefusal) {
                $insertOutcome = 'refused: ' . $insertRefusal->getMessage();
            }
            self::assertSame(2, $this->countJobRows(), 'nothing is created with the rights on (the create rights add `1 = 0`); the insert was ' . $insertOutcome);
        } finally {
            DBEntity::setApplyRightsRestrictions($rightsBefore);
        }
    }

    protected function adoptRunToken(string $runToken): void
    {
        DDDService::instance()->getService(AIConversationRunClaimsService::class)->adoptRunTokenOfParentProcess($this->buildConversation(self::PARENT_CONVERSATION_ID), $runToken);
    }

    protected function buildProvenance(): AgentToolCallProvenance
    {
        $agentToolCallProvenance = new AgentToolCallProvenance(conversationId: self::PARENT_CONVERSATION_ID, toolName: 'runShell');
        $agentToolCallProvenance->toolCallId = 'call-1';
        $agentToolCallProvenance->conversationOwnerAccountId = self::ACCOUNT_ID;
        return $agentToolCallProvenance;
    }

    protected function buildStart(): AgentBackgroundJobStart
    {
        return AgentBackgroundJobStart::create($this->recordingBackgroundJobProvider->kind, 'sandbox-1:exec-9', 'npm run build', DateTime::fromTimestamp(time() + 600));
    }

    /**
     * A running job of the parent conversation, inserted through the service's own insert (rights lifted).
     *
     * @param array<string, mixed> $overrides property => value (moments as `Y-m-d H:i:s`)
     */
    protected function insertRunningJob(array $overrides = []): AgentBackgroundJob
    {
        $agentBackgroundJob = AgentBackgroundJob::newInstance();
        $this->fillRow($agentBackgroundJob, $overrides);
        DDDService::instance()->deactivateEntityRightsRestrictions();
        try {
            $agentBackgroundJob->insert();
        } finally {
            DDDService::instance()->restoreEntityRightsRestrictionsStateSnapshot();
        }
        return $this->agentBackgroundJobsService->findJobWithoutCache((int)$agentBackgroundJob->id);
    }

    /** @param array<string, mixed> $overrides */
    protected function fillRow(AgentBackgroundJob $agentBackgroundJob, array $overrides): void
    {
        $now = time();
        $values = $overrides + [
            'rootConversationId' => self::PARENT_CONVERSATION_ID,
            'startedByConversationId' => self::PARENT_CONVERSATION_ID,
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
        ];
        foreach ($values as $property => $value) {
            $agentBackgroundJob->$property = in_array($property, ['startedAt', 'deadlineAt', 'nextCheckAt', 'endedAt'], true) && $value !== null
                ? DateTime::fromTimestamp((int)strtotime((string)$value))
                : $value;
        }
        $agentBackgroundJob->reportedAt = null;
        $agentBackgroundJob->reportKind = null;
        $agentBackgroundJob->outcome = null;
    }

    protected function countJobRows(): int
    {
        return (int)$this->getDatabaseConnection()->fetchOne('SELECT COUNT(*) FROM `' . DBAgentBackgroundJobModel::getTableName() . '`');
    }

    protected function countSignalRows(string $signalSource): int
    {
        return (int)$this->getDatabaseConnection()->fetchOne(
            'SELECT COUNT(*) FROM `' . DBAIConversationMessageModel::getTableName() . '` WHERE `aiConversationId` = :conversationId AND `signalSource` = :signalSource',
            ['conversationId' => self::PARENT_CONVERSATION_ID, 'signalSource' => $signalSource]
        );
    }

    /**
     * @param AgentBackgroundJob[] $agentBackgroundJobs
     * @return int[]
     */
    protected function collectIds(array $agentBackgroundJobs): array
    {
        $ids = [];
        foreach ($agentBackgroundJobs as $agentBackgroundJob) {
            $ids[] = (int)$agentBackgroundJob->id;
        }
        sort($ids);
        return $ids;
    }

    protected function authenticateAsAccount(int $accountId): void
    {
        $role = new Role();
        $role->setName('USER');
        $roles = new Roles();
        $roles->add($role);
        $account = new Account();
        $account->id = $accountId;
        $account->roles = $roles;
        AuthService::instance()->setAccount($account);
    }
}
