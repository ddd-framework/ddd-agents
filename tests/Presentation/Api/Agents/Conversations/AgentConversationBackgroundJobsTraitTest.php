<?php

declare(strict_types=1);

namespace DDD\Tests\Agents\Presentation\Api\Agents\Conversations;

use DDD\Domain\AI\Entities\Conversations\AIConversation;
use DDD\Domain\AI\Entities\Conversations\BackgroundJobs\AgentBackgroundJob;
use DDD\Domain\AI\Entities\Conversations\BackgroundJobs\AgentBackgroundJobOutcome;
use DDD\Domain\AI\Entities\Conversations\BackgroundJobs\AgentBackgroundJobs;
use DDD\Domain\AI\Services\Conversations\BackgroundJobs\AgentBackgroundJobsService;
use DDD\Domain\Base\Entities\StaticRegistry;
use DDD\Infrastructure\Base\DateTime\DateTime;
use DDD\Infrastructure\Exceptions\ForbiddenException;
use DDD\Infrastructure\Exceptions\NotFoundException;
use DDD\Presentation\Api\Agents\Conversations\Controller\AgentConversationBackgroundJobsTrait;
use DDD\Presentation\Api\Agents\Conversations\Controller\AgentConversationReadsTrait;
use DDD\Presentation\Api\Agents\Conversations\Controller\AgentConversationTraceTrait;
use DDD\Presentation\Api\Agents\Conversations\Controller\AgentConversationWritesTrait;
use DDD\Presentation\Api\Agents\Conversations\Dtos\AIConversationActivityGetResponseDto;
use DDD\Presentation\Api\Agents\Conversations\Dtos\AIConversationBackgroundJobStopPostRequestDto;
use DDD\Presentation\Base\Router\Routes\Post;
use DDD\Tests\Agents\Support\IntegrationTestCase;
use ReflectionClass;
use ReflectionMethod;
use ReflectionNamedType;
use ReflectionProperty;

/**
 * The owner's stop of one background job (`POST /{aiConversationId}/backgroundJobs/{agentBackgroundJobId}/stop`) and
 * the running jobs of the activity read: the stop comes with its own trait, passes the application's gate and the
 * caller's visibility of the conversation, stops only a job of that conversation's tree, and answers the state the row
 * holds; the activity lists the root's unreported jobs without the provider's reference, the workspace, the outcome
 * and the model's call id.
 */
class AgentConversationBackgroundJobsTraitTest extends IntegrationTestCase
{
    /** @var array<string, array<string, bool>> */
    protected array $propertiesToHideOnSerializationBefore = [];

    protected function setUp(): void
    {
        parent::setUp();
        $this->propertiesToHideOnSerializationBefore = StaticRegistry::$propertiesToHideOnSerialization;
    }

    protected function onTearDown(): void
    {
        StaticRegistry::$propertiesToHideOnSerialization = $this->propertiesToHideOnSerializationBefore;
    }

    public function testTheStopRouteComesOnlyWithItsOwnTrait(): void
    {
        $routeMethod = new ReflectionMethod(AgentConversationBackgroundJobsTrait::class, 'stopAIConversationBackgroundJob');
        $route = $routeMethod->getAttributes(Post::class)[0]->newInstance();
        self::assertSame('/{aiConversationId}/backgroundJobs/{agentBackgroundJobId}/stop', $route->path);
        self::assertSame('\d+', $route->requirements['aiConversationId'] ?? null);
        self::assertSame('\d+', $route->requirements['agentBackgroundJobId'] ?? null);
        foreach ([AgentConversationReadsTrait::class, AgentConversationWritesTrait::class, AgentConversationTraceTrait::class] as $otherTraitClass) {
            self::assertFalse(
                (new ReflectionClass($otherTraitClass))->hasMethod('stopAIConversationBackgroundJob'),
                'an update must not mount a new client route in a controller that uses ' . $otherTraitClass
            );
        }
    }

    public function testTheApplicationsGateRefusesBeforeAnythingIsRead(): void
    {
        $fixtureController = new AgentConversationBackgroundJobsFixtureController();
        $fixtureController->refusesAccess = true;
        $backgroundJobsService = new BackgroundJobsServiceDouble();

        $this->expectException(ForbiddenException::class);
        try {
            $fixtureController->stopAIConversationBackgroundJob($this->buildStopRequest(7, 12), new BackgroundJobsConversationsServiceDouble(), $backgroundJobsService);
        } finally {
            self::assertSame([], $backgroundJobsService->ownerStopCalls);
        }
    }

    public function testTheOwnerStopsAJobOfTheConversation(): void
    {
        $conversationsService = new BackgroundJobsConversationsServiceDouble();
        $conversationsService->visibleConversationsById[7] = $this->buildConversation(7);
        $backgroundJobsService = new BackgroundJobsServiceDouble();
        $backgroundJobsService->jobsById[12] = $this->buildJob(12, 7);

        $responseDto = (new AgentConversationBackgroundJobsFixtureController())->callBuildBackgroundJobStopResponse($this->buildStopRequest(7, 12), $conversationsService, $backgroundJobsService);

        self::assertTrue($responseDto->isStopped);
        self::assertSame(AgentBackgroundJob::STATE_CANCELLED, $responseDto->state);
        self::assertCount(1, $backgroundJobsService->ownerStopCalls);
        self::assertSame(7, $backgroundJobsService->ownerStopCalls[0][0]->id);
        self::assertSame(12, $backgroundJobsService->ownerStopCalls[0][1]->id);
    }

    public function testAStopThatComesTooLateAnswersTheStateTheRowHoldsNow(): void
    {
        $conversationsService = new BackgroundJobsConversationsServiceDouble();
        $conversationsService->visibleConversationsById[7] = $this->buildConversation(7);
        $backgroundJobsService = new BackgroundJobsServiceDouble();
        $backgroundJobsService->jobsById[12] = $this->buildJob(12, 7);
        $backgroundJobsService->stopAnswer = false;
        $backgroundJobsService->stateAfterStop = AgentBackgroundJob::STATE_SUCCEEDED;

        $responseDto = (new AgentConversationBackgroundJobsFixtureController())->callBuildBackgroundJobStopResponse($this->buildStopRequest(7, 12), $conversationsService, $backgroundJobsService);

        self::assertFalse($responseDto->isStopped);
        self::assertSame(AgentBackgroundJob::STATE_SUCCEEDED, $responseDto->state, 'the row as it is now, not as it was loaded (RUNNING)');
    }

    public function testAJobOfAnotherConversationAndAnUnknownJobAnswerNotFoundAndAreNeverStopped(): void
    {
        $conversationsService = new BackgroundJobsConversationsServiceDouble();
        $conversationsService->visibleConversationsById[7] = $this->buildConversation(7);
        $backgroundJobsService = new BackgroundJobsServiceDouble();
        $backgroundJobsService->jobsById[13] = $this->buildJob(13, 8);
        $fixtureController = new AgentConversationBackgroundJobsFixtureController();

        foreach ([13, 99] as $agentBackgroundJobId) {
            try {
                $fixtureController->callBuildBackgroundJobStopResponse($this->buildStopRequest(7, $agentBackgroundJobId), $conversationsService, $backgroundJobsService);
                self::fail('job ' . $agentBackgroundJobId . ' must answer 404');
            } catch (NotFoundException) {
            }
        }
        self::assertSame([], $backgroundJobsService->ownerStopCalls);
    }

    public function testAConversationTheCallerDoesNotSeeAnswersNotFound(): void
    {
        $backgroundJobsService = new BackgroundJobsServiceDouble();
        $backgroundJobsService->jobsById[12] = $this->buildJob(12, 7);

        $this->expectException(NotFoundException::class);
        try {
            (new AgentConversationBackgroundJobsFixtureController())->callBuildBackgroundJobStopResponse($this->buildStopRequest(7, 12), new BackgroundJobsConversationsServiceDouble(), $backgroundJobsService);
        } finally {
            self::assertSame([], $backgroundJobsService->ownerStopCalls);
        }
    }

    public function testTheConversationOfASubAgentLeadsToItsRoot(): void
    {
        $conversationsService = new BackgroundJobsConversationsServiceDouble();
        $subAgentConversation = $this->buildConversation(9);
        $subAgentConversation->rootConversationId = 7;
        $conversationsService->visibleConversationsById[9] = $subAgentConversation;
        $conversationsService->visibleConversationsById[7] = $this->buildConversation(7);
        $backgroundJobsService = new BackgroundJobsServiceDouble();
        $backgroundJobsService->jobsById[12] = $this->buildJob(12, 7);

        $responseDto = (new AgentConversationBackgroundJobsFixtureController())->callBuildBackgroundJobStopResponse($this->buildStopRequest(9, 12), $conversationsService, $backgroundJobsService);

        self::assertTrue($responseDto->isStopped);
        self::assertSame([9, 7], $conversationsService->askedConversationIds, 'the root must be visible too');
        self::assertSame(7, $backgroundJobsService->ownerStopCalls[0][0]->id);
    }

    public function testTheActivityAnswerDeclaresTheRunningJobs(): void
    {
        $runningBackgroundJobsProperty = new ReflectionProperty(AIConversationActivityGetResponseDto::class, 'runningBackgroundJobs');
        $propertyType = $runningBackgroundJobsProperty->getType();
        self::assertInstanceOf(ReflectionNamedType::class, $propertyType);
        self::assertSame(AgentBackgroundJobs::class, $propertyType->getName());
    }

    public function testTheActivityListsTheUnreportedJobsOfTheRootWithoutTheProvidersFields(): void
    {
        $backgroundJobsService = new BackgroundJobsServiceDouble();
        $backgroundJobsService->unreportedJobs = [$this->buildJob(12, 7)];
        $this->replaceService(AgentBackgroundJobsService::class, $backgroundJobsService);
        $rootConversation = $this->buildConversation(7);

        $runningBackgroundJobs = (new AgentConversationBackgroundJobsFixtureController())->callFindRunningBackgroundJobsOfActivity($rootConversation);

        self::assertCount(1, $runningBackgroundJobs);
        self::assertSame($rootConversation, $backgroundJobsService->askedUnreportedRoots[0]);
        $wireJob = json_decode((string)json_encode($runningBackgroundJobs->first()?->toObject()), true);
        self::assertSame(12, $wireJob['id'] ?? null);
        self::assertSame('npm run build', $wireJob['label'] ?? null);
        self::assertSame(AgentBackgroundJob::LIVE_STATUS_WAITING_FOR_HOST, $wireJob['liveStatus'] ?? null);
        foreach (['reference', 'workspaceKey', 'outcome', 'toolCallId'] as $hiddenPropertyName) {
            self::assertArrayNotHasKey($hiddenPropertyName, $wireJob, $hiddenPropertyName . ' stays off the wire');
        }
    }

    public function testTheActivityOfASubAgentsConversationListsNoJob(): void
    {
        $backgroundJobsService = new BackgroundJobsServiceDouble();
        $backgroundJobsService->unreportedJobs = [$this->buildJob(12, 7)];
        $this->replaceService(AgentBackgroundJobsService::class, $backgroundJobsService);
        $subAgentConversation = $this->buildConversation(9);
        $subAgentConversation->rootConversationId = 7;

        $runningBackgroundJobs = (new AgentConversationBackgroundJobsFixtureController())->callFindRunningBackgroundJobsOfActivity($subAgentConversation);

        self::assertCount(0, $runningBackgroundJobs);
        self::assertSame([], $backgroundJobsService->askedUnreportedRoots);
    }

    protected function buildStopRequest(int $aiConversationId, int $agentBackgroundJobId): AIConversationBackgroundJobStopPostRequestDto
    {
        $requestDto = new AIConversationBackgroundJobStopPostRequestDto();
        $requestDto->aiConversationId = $aiConversationId;
        $requestDto->agentBackgroundJobId = $agentBackgroundJobId;
        return $requestDto;
    }

    protected function buildConversation(int $id): AIConversation
    {
        $conversation = AIConversation::newInstance();
        $conversation->id = $id;
        return $conversation;
    }

    protected function buildJob(int $id, int $rootConversationId): AgentBackgroundJob
    {
        $agentBackgroundJob = AgentBackgroundJob::newInstance();
        $agentBackgroundJob->id = $id;
        $agentBackgroundJob->rootConversationId = $rootConversationId;
        $agentBackgroundJob->startedByConversationId = $rootConversationId;
        $agentBackgroundJob->toolCallMessageId = 40;
        $agentBackgroundJob->toolCallId = 'call_secret_id';
        $agentBackgroundJob->toolName = 'shell';
        $agentBackgroundJob->accountId = 5;
        $agentBackgroundJob->workspaceKey = 'workspace-of-the-job';
        $agentBackgroundJob->kind = 'sandbox.exec';
        $agentBackgroundJob->reference = 'sandbox-7:exec-3';
        $agentBackgroundJob->label = 'npm run build';
        $agentBackgroundJob->state = AgentBackgroundJob::STATE_RUNNING;
        $agentBackgroundJob->delivery = AgentBackgroundJob::DELIVERY_RESUME;
        $agentBackgroundJob->liveStatus = AgentBackgroundJob::LIVE_STATUS_WAITING_FOR_HOST;
        $agentBackgroundJob->liveNote = 'the drive is busy';
        $agentBackgroundJob->startedAt = DateTime::fromTimestamp(1_800_000_000);
        $agentBackgroundJob->deadlineAt = DateTime::fromTimestamp(1_800_000_600);
        $agentBackgroundJob->outcome = AgentBackgroundJobOutcome::create('exit 0');
        return $agentBackgroundJob;
    }
}
