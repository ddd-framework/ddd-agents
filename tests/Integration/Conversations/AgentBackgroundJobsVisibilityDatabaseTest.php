<?php

declare(strict_types=1);

namespace DDD\Tests\Agents\Integration\Conversations;

use DDD\Domain\AI\Entities\Conversations\AIConversation;
use DDD\Domain\AI\Entities\Conversations\AIConversationRunState;
use DDD\Domain\AI\Entities\Conversations\BackgroundJobs\AgentBackgroundJob;
use DDD\Domain\AI\Entities\Conversations\BackgroundJobs\AgentBackgroundJobs;
use DDD\Domain\AI\Entities\Conversations\Messages\AIConversationMessage;
use DDD\Domain\AI\Entities\Conversations\Trace\AgentTraceStep;
use DDD\Domain\AI\Repo\DB\Conversations\Messages\DBAIConversationMessageModel;
use DDD\Domain\AI\Services\Conversations\AIConversationsService;
use DDD\Domain\AI\Services\Conversations\BackgroundJobs\AgentBackgroundJobProvidersService;
use DDD\Domain\AI\Services\Conversations\Trace\AgentConversationInspectService;
use DDD\Domain\AI\Services\Conversations\Trace\AgentConversationTraceService;
use DDD\Domain\Base\Repo\DB\DBEntity;
use DDD\Domain\Common\Entities\Accounts\Account;
use DDD\Domain\Common\Entities\Roles\Role;
use DDD\Domain\Common\Entities\Roles\Roles;
use DDD\Domain\Common\Repo\DB\Accounts\DBAccountModel;
use DDD\Infrastructure\Base\DateTime\DateTime;
use DDD\Infrastructure\Exceptions\NotFoundException;
use DDD\Infrastructure\Services\AuthService;
use DDD\Infrastructure\Services\DDDService;
use DDD\Presentation\Api\Agents\Conversations\Dtos\AIConversationBackgroundJobStopPostRequestDto;
use DDD\Tests\Agents\Fixtures\BackgroundJobs\AgentBackgroundJobsServiceWithRecordedDispatches;
use DDD\Tests\Agents\Presentation\Api\Agents\Conversations\AgentConversationBackgroundJobsFixtureController;
use ReflectionMethod;

/**
 * What the owner and the admin see of background jobs, on MariaDB and PostgreSQL against the real core services (only
 * the check messages, the resume and the realtime tick are recorded): the running jobs of the activity read (the
 * owner of the root only; a sub-agent's conversation lists none), the owner's stop of one job (an unknown or foreign
 * job 404, a late stop answers `isStopped` false with the state the row holds), the admin inspection of a tree, and the
 * trace's read of the jobs of a window with the job on its tool-call step.
 */
class AgentBackgroundJobsVisibilityDatabaseTest extends DelegationTreeDatabaseTestCase
{
    public const int OWNER_ACCOUNT_ID = 7;
    public const int OTHER_ACCOUNT_ID = 8;
    public const int CHILD_CONVERSATION_ID = 101;
    public const int OTHER_ROOT_CONVERSATION_ID = 200;
    public const int TOOL_CALL_MESSAGE_ID = 5001;

    protected AgentBackgroundJobsServiceWithRecordedDispatches $agentBackgroundJobsService;

    /** @var bool|null The rights switch before the test; null while no database ran the setup */
    protected ?bool $rightsBefore = null;

    protected function setUp(): void
    {
        parent::setUp();
        $this->insertRow(DBAccountModel::getTableName(), ['id' => self::OWNER_ACCOUNT_ID, 'email' => 'owner@example.test']);
        $this->insertRow(DBAccountModel::getTableName(), ['id' => self::OTHER_ACCOUNT_ID, 'email' => 'other@example.test']);
        $this->insertConversationOfThisEnvironment(['id' => self::PARENT_CONVERSATION_ID, 'accountId' => self::OWNER_ACCOUNT_ID, 'runState' => AIConversationRunState::IDLE]);
        $this->insertConversationOfThisEnvironment([
            'id' => self::CHILD_CONVERSATION_ID,
            'accountId' => self::OWNER_ACCOUNT_ID,
            'rootConversationId' => self::PARENT_CONVERSATION_ID,
            'runState' => AIConversationRunState::IDLE,
        ]);
        $this->insertConversationOfThisEnvironment(['id' => self::OTHER_ROOT_CONVERSATION_ID, 'accountId' => self::OTHER_ACCOUNT_ID, 'runState' => AIConversationRunState::IDLE]);
        /** @var AgentBackgroundJobProvidersService $agentBackgroundJobProvidersService */
        $agentBackgroundJobProvidersService = DDDService::instance()->getService(AgentBackgroundJobProvidersService::class);
        $this->agentBackgroundJobsService = new AgentBackgroundJobsServiceWithRecordedDispatches($agentBackgroundJobProvidersService->findProviderOfKind('timer'));
        $this->replaceService(\DDD\Domain\AI\Services\Conversations\BackgroundJobs\AgentBackgroundJobsService::class, $this->agentBackgroundJobsService);
        $this->rightsBefore = DBEntity::getApplyRightsRestrictions();
    }

    protected function onTearDown(): void
    {
        if ($this->rightsBefore !== null) {
            DBEntity::setApplyRightsRestrictions($this->rightsBefore);
        }
    }

    public function testTheActivityListsTheUnreportedJobsOfTheRootToItsOwnerOnly(): void
    {
        $runningJob = $this->insertJob(self::PARENT_CONVERSATION_ID, self::OWNER_ACCOUNT_ID);
        $withoutResumeJob = $this->insertJob(self::PARENT_CONVERSATION_ID, self::OWNER_ACCOUNT_ID, ['delivery' => AgentBackgroundJob::DELIVERY_WITHOUT_RESUME]);
        $this->insertJob(self::PARENT_CONVERSATION_ID, self::OWNER_ACCOUNT_ID, ['state' => AgentBackgroundJob::STATE_SUCCEEDED, 'reportedAt' => DateTime::fromTimestamp(time()), 'reportKind' => AgentBackgroundJob::REPORT_KIND_NOTIFICATION]);
        $this->insertJob(self::OTHER_ROOT_CONVERSATION_ID, self::OTHER_ACCOUNT_ID);
        $fixtureController = new AgentConversationBackgroundJobsFixtureController();
        $this->actAsAccountWithRights(self::OWNER_ACCOUNT_ID);

        $ownRoot = $this->findVisibleConversation(self::PARENT_CONVERSATION_ID);
        self::assertSame(
            [(int)$runningJob->id, (int)$withoutResumeJob->id],
            $this->collectIds($fixtureController->callFindRunningBackgroundJobsOfActivity($ownRoot)),
            'unreported jobs of every delivery, a job that does not wake included: the first read of an idle chat has them'
        );
        self::assertSame([], $this->collectIds($fixtureController->callFindRunningBackgroundJobsOfActivity($this->findVisibleConversation(self::CHILD_CONVERSATION_ID))), 'a sub-agent lists none');

        $this->expectException(NotFoundException::class);
        $this->findVisibleConversation(self::OTHER_ROOT_CONVERSATION_ID);
    }

    public function testTheOwnersStopOfOneJobRefusesUnknownAndForeignJobsAndAnswersTheFreshStateOfALateStop(): void
    {
        $runningJob = $this->insertJob(self::PARENT_CONVERSATION_ID, self::OWNER_ACCOUNT_ID);
        $endedJob = $this->insertJob(self::PARENT_CONVERSATION_ID, self::OWNER_ACCOUNT_ID);
        $foreignJob = $this->insertJob(self::OTHER_ROOT_CONVERSATION_ID, self::OTHER_ACCOUNT_ID);
        $fixtureController = new AgentConversationBackgroundJobsFixtureController();
        $this->actAsAccountWithRights(self::OWNER_ACCOUNT_ID);

        $stopResponse = $fixtureController->callBuildBackgroundJobStopResponse($this->buildStopRequest(self::CHILD_CONVERSATION_ID, (int)$runningJob->id), $this->conversationsService(), $this->agentBackgroundJobsService);
        self::assertTrue($stopResponse->isStopped, 'through a sub-agent\'s conversation: the job of its root');
        self::assertSame(AgentBackgroundJob::STATE_CANCELLED, $stopResponse->state);
        self::assertSame(AgentBackgroundJob::REPORT_KIND_OWNER_STOP, $this->agentBackgroundJobsService->findJobWithoutCache((int)$runningJob->id)->reportKind);
        self::assertSame([], $this->agentBackgroundJobsService->agentBackgroundJobNotificationsService->resumedRootIds, 'the owner\'s stop never wakes the agent');

        // the job ends between the read of the chat and the click
        $this->agentBackgroundJobsService->claimEndOfJob($this->agentBackgroundJobsService->findJobWithoutCache((int)$endedJob->id), AgentBackgroundJob::STATE_SUCCEEDED);
        $lateStopResponse = $fixtureController->callBuildBackgroundJobStopResponse($this->buildStopRequest(self::PARENT_CONVERSATION_ID, (int)$endedJob->id), $this->conversationsService(), $this->agentBackgroundJobsService);
        self::assertFalse($lateStopResponse->isStopped);
        self::assertSame(AgentBackgroundJob::STATE_SUCCEEDED, $lateStopResponse->state, 'the state the row holds now');

        foreach ([(int)$foreignJob->id, 999999] as $refusedJobId) {
            try {
                $fixtureController->callBuildBackgroundJobStopResponse($this->buildStopRequest(self::PARENT_CONVERSATION_ID, $refusedJobId), $this->conversationsService(), $this->agentBackgroundJobsService);
                self::fail('job ' . $refusedJobId . ' must answer 404');
            } catch (NotFoundException) {
            }
        }
        self::assertSame(AgentBackgroundJob::STATE_RUNNING, $this->agentBackgroundJobsService->findJobWithoutCache((int)$foreignJob->id)->state);
    }

    public function testTheAdminInspectionListsTheJobsOfTheTreeOfAnyConversationOfIt(): void
    {
        $firstJob = $this->insertJob(self::PARENT_CONVERSATION_ID, self::OWNER_ACCOUNT_ID);
        $childStartedJob = $this->insertJob(self::PARENT_CONVERSATION_ID, self::OWNER_ACCOUNT_ID, ['startedByConversationId' => self::CHILD_CONVERSATION_ID]);
        $this->insertJob(self::OTHER_ROOT_CONVERSATION_ID, self::OTHER_ACCOUNT_ID);
        /** @var AgentConversationInspectService $agentConversationInspectService */
        $agentConversationInspectService = DDDService::instance()->getService(AgentConversationInspectService::class);

        $expectedIds = [(int)$firstJob->id, (int)$childStartedJob->id];
        self::assertSame($expectedIds, $this->collectIds($agentConversationInspectService->findBackgroundJobs($this->findConversationWithoutRights(self::PARENT_CONVERSATION_ID), true)));
        self::assertSame($expectedIds, $this->collectIds($agentConversationInspectService->findBackgroundJobs($this->findConversationWithoutRights(self::CHILD_CONVERSATION_ID), true)));
    }

    public function testTheTraceReadsTheJobsOfAWindowUnderTheReadersRightsAndPutsTheNewestOnItsToolCallStep(): void
    {
        $olderJob = $this->insertJob(self::PARENT_CONVERSATION_ID, self::OWNER_ACCOUNT_ID, ['toolCallMessageId' => self::TOOL_CALL_MESSAGE_ID, 'state' => AgentBackgroundJob::STATE_FAILED]);
        $newerJob = $this->insertJob(self::PARENT_CONVERSATION_ID, self::OWNER_ACCOUNT_ID, ['toolCallMessageId' => self::TOOL_CALL_MESSAGE_ID, 'liveStatus' => AgentBackgroundJob::LIVE_STATUS_WAITING_FOR_HOST]);
        $this->insertJob(self::OTHER_ROOT_CONVERSATION_ID, self::OTHER_ACCOUNT_ID, ['toolCallMessageId' => self::TOOL_CALL_MESSAGE_ID + 1]);
        /** @var AgentConversationTraceService $agentConversationTraceService */
        $agentConversationTraceService = DDDService::instance()->getService(AgentConversationTraceService::class);
        $readJobsOfWindow = new ReflectionMethod($agentConversationTraceService, 'findBackgroundJobsOfToolCallMessageIds');

        $this->actAsAccountWithRights(self::OWNER_ACCOUNT_ID);
        /** @var AgentBackgroundJobs $jobsOfWindow */
        $jobsOfWindow = $readJobsOfWindow->invoke($agentConversationTraceService, [self::TOOL_CALL_MESSAGE_ID, self::TOOL_CALL_MESSAGE_ID + 1]);
        self::assertSame([(int)$olderJob->id, (int)$newerJob->id], $this->collectIds($jobsOfWindow), 'the job of a conversation of another account is not read');

        $agentTraceStep = new AgentTraceStep();
        $agentConversationTraceService->applyBackgroundJobOfToolCallMessage($agentTraceStep, $jobsOfWindow, self::TOOL_CALL_MESSAGE_ID);
        self::assertSame((int)$newerJob->id, $agentTraceStep->backgroundJob?->id);
        self::assertSame(AgentBackgroundJob::LIVE_STATUS_WAITING_FOR_HOST, $agentTraceStep->backgroundJob?->liveStatus);
        self::assertSame([], $this->collectIds($readJobsOfWindow->invoke($agentConversationTraceService, [])));
    }

    /** @param array<string, mixed> $overrides */
    protected function insertJob(int $rootConversationId, int $accountId, array $overrides = []): AgentBackgroundJob
    {
        $now = time();
        $agentBackgroundJob = AgentBackgroundJob::newInstance();
        $values = $overrides + [
            'rootConversationId' => $rootConversationId,
            'startedByConversationId' => $rootConversationId,
            'toolCallMessageId' => null,
            'accountId' => $accountId,
            'kind' => 'timer',
            'reference' => 'ref-' . uniqid(),
            'label' => 'check the build',
            'state' => AgentBackgroundJob::STATE_RUNNING,
            'delivery' => AgentBackgroundJob::DELIVERY_RESUME,
            'startedAt' => DateTime::fromTimestamp($now - 30),
            'dueAt' => DateTime::fromTimestamp($now + 600),
            'deadlineAt' => DateTime::fromTimestamp($now + 900),
            'nextCheckAt' => DateTime::fromTimestamp($now + 600),
            'checkCount' => 0,
            'reportedAt' => null,
            'reportKind' => null,
        ];
        foreach ($values as $property => $value) {
            $agentBackgroundJob->$property = $value;
        }
        $agentBackgroundJob->outcome = null;
        DDDService::instance()->deactivateEntityRightsRestrictions();
        try {
            $agentBackgroundJob->insert();
        } finally {
            DDDService::instance()->restoreEntityRightsRestrictionsStateSnapshot();
        }
        return $agentBackgroundJob;
    }

    protected function actAsAccountWithRights(int $accountId): void
    {
        $role = new Role();
        $role->setName('USER');
        $roles = new Roles();
        $roles->add($role);
        $account = new Account();
        $account->id = $accountId;
        $account->roles = $roles;
        AuthService::instance()->setAccount($account);
        DBEntity::setApplyRightsRestrictions(true);
    }

    protected function conversationsService(): AIConversationsService
    {
        /** @var AIConversationsService $aIConversationsService */
        $aIConversationsService = DDDService::instance()->getService(AIConversationsService::class);
        return $aIConversationsService;
    }

    protected function findVisibleConversation(int $conversationId): AIConversation
    {
        $aIConversationsService = $this->conversationsService();
        $aIConversationsService->throwErrors = true;
        return $aIConversationsService->findVisibleToCustomer($conversationId);
    }

    protected function findConversationWithoutRights(int $conversationId): AIConversation
    {
        DDDService::instance()->deactivateEntityRightsRestrictions();
        try {
            $conversation = $this->conversationsService()->find($conversationId, false);
        } finally {
            DDDService::instance()->restoreEntityRightsRestrictionsStateSnapshot();
        }
        self::assertInstanceOf(AIConversation::class, $conversation);
        return $conversation;
    }

    protected function buildStopRequest(int $conversationId, int $agentBackgroundJobId): AIConversationBackgroundJobStopPostRequestDto
    {
        $requestDto = new AIConversationBackgroundJobStopPostRequestDto();
        $requestDto->aiConversationId = $conversationId;
        $requestDto->agentBackgroundJobId = $agentBackgroundJobId;
        return $requestDto;
    }

    /** @return int[] */
    protected function collectIds(AgentBackgroundJobs $agentBackgroundJobs): array
    {
        $ids = [];
        foreach ($agentBackgroundJobs->getElements() as $agentBackgroundJob) {
            $ids[] = (int)$agentBackgroundJob->id;
        }
        sort($ids);
        return $ids;
    }
}
