<?php

declare(strict_types=1);

namespace DDD\Presentation\Api\Agents\Conversations\Controller;

use DDD\Domain\AI\Entities\Conversations\AIConversation;
use DDD\Domain\AI\Entities\Conversations\BackgroundJobs\AgentBackgroundJob;
use DDD\Domain\AI\Services\Conversations\AIConversationsService;
use DDD\Domain\AI\Services\Conversations\BackgroundJobs\AgentBackgroundJobsService;
use DDD\Infrastructure\Exceptions\BadRequestException;
use DDD\Infrastructure\Exceptions\ForbiddenException;
use DDD\Infrastructure\Exceptions\InternalErrorException;
use DDD\Infrastructure\Exceptions\NotFoundException;
use DDD\Presentation\Api\Agents\Conversations\Dtos\AIConversationBackgroundJobStopPostRequestDto;
use DDD\Presentation\Api\Agents\Conversations\Dtos\AIConversationBackgroundJobStopPostResponseDto;
use DDD\Presentation\Base\OpenApi\Attributes\Summary;
use DDD\Presentation\Base\Router\Routes\Post;
use Psr\Cache\InvalidArgumentException;
use ReflectionException;

/**
 * The owner's stop of ONE background job of the conversation (the Stop button of its line in the chat). Its own trait,
 * like every route a package update adds: an application mounts it in the controller of its chat beside the reads and
 * writes. Rights as on the other owner routes of a conversation: the application's gate
 * ({@see self::authorizeConversationAccess()}) and the caller's visibility of the conversation; the job must belong to
 * the tree of that conversation. The stop of the running turn (`POST …/{id}/stop`) stays the stop of everything.
 */
trait AgentConversationBackgroundJobsTrait
{
    use AgentConversationControllerHooksTrait;

    /**
     * Stops one background job of the conversation: a job that still runs and whose end is not reported yet ends
     * CANCELLED, its work is cancelled, and a notification "stopped by the owner" is written that does not wake the
     * agent (it reads it in its next turn). A job that had ended or was reported answers `isStopped` false with the
     * state it holds. An unknown job, or one of another conversation, answers 404.
     *
     * @param AIConversationBackgroundJobStopPostRequestDto $requestDto
     * @param AIConversationsService $aiConversationsService
     * @param AgentBackgroundJobsService $agentBackgroundJobsService
     * @return AIConversationBackgroundJobStopPostResponseDto
     * @throws BadRequestException
     * @throws ForbiddenException
     * @throws InternalErrorException
     * @throws InvalidArgumentException
     * @throws NotFoundException
     * @throws ReflectionException
     */
    #[Post('/{aiConversationId}/backgroundJobs/{agentBackgroundJobId}/stop', requirements: ['aiConversationId' => '\d+', 'agentBackgroundJobId' => '\d+'])]
    #[Summary('AIConversation Stop Background Job')]
    public function stopAIConversationBackgroundJob(
        AIConversationBackgroundJobStopPostRequestDto $requestDto,
        AIConversationsService $aiConversationsService,
        AgentBackgroundJobsService $agentBackgroundJobsService
    ): AIConversationBackgroundJobStopPostResponseDto {
        $this->authorizeConversationAccess();
        $requestDto = $this->resolveRequestDtoOfRoutedMethod(__FUNCTION__, $requestDto);
        return $this->buildBackgroundJobStopResponse($requestDto, $aiConversationsService, $agentBackgroundJobsService);
    }

    /**
     * @throws BadRequestException
     * @throws InternalErrorException
     * @throws InvalidArgumentException
     * @throws NotFoundException
     * @throws ReflectionException
     */
    protected function buildBackgroundJobStopResponse(
        AIConversationBackgroundJobStopPostRequestDto $requestDto,
        AIConversationsService $aiConversationsService,
        AgentBackgroundJobsService $agentBackgroundJobsService
    ): AIConversationBackgroundJobStopPostResponseDto {
        $aiConversationsService->throwErrors = true;
        $rootConversation = $this->findWritableRootConversationOfBackgroundJobs($aiConversationsService, (int)$requestDto->aiConversationId);
        $agentBackgroundJob = $this->findBackgroundJobOfRootConversation($agentBackgroundJobsService, $rootConversation, (int)$requestDto->agentBackgroundJobId);

        $responseDto = new AIConversationBackgroundJobStopPostResponseDto();
        $responseDto->isStopped = $agentBackgroundJobsService->stopJobByOwner($rootConversation, $agentBackgroundJob);
        // the stop writes by a conditional statement: the state the row holds now, never the one it was loaded with
        $responseDto->state = $responseDto->isStopped
            ? AgentBackgroundJob::STATE_CANCELLED
            : ($agentBackgroundJobsService->find((int)$agentBackgroundJob->id, false)?->state ?? ($agentBackgroundJob->state ?? null));
        return $responseDto;
    }

    /**
     * The root of the tree of a conversation the caller may write into: the background jobs belong to the root. The
     * conversation and its root are resolved under the write rights (the owner rule): an unknown, foreign or hidden id
     * and a conversation the caller only reads (a colleague's in a shared space) answer 404 alike.
     *
     * @throws BadRequestException
     * @throws InternalErrorException
     * @throws InvalidArgumentException
     * @throws NotFoundException
     * @throws ReflectionException
     */
    protected function findWritableRootConversationOfBackgroundJobs(AIConversationsService $aiConversationsService, int $aiConversationId): AIConversation
    {
        $conversation = $this->findWritableConversation($aiConversationsService, $aiConversationId);
        $rootConversationId = $conversation->getTreeRootConversationId();
        if ($rootConversationId === (int)$conversation->id) {
            return $conversation;
        }
        return $this->findWritableConversation($aiConversationsService, $rootConversationId);
    }

    /**
     * The job `$agentBackgroundJobId` under the caller's read rights when it belongs to the root `$rootConversation`;
     * NotFoundException for an unknown job, a foreign one and one of another conversation alike.
     *
     * @throws BadRequestException
     * @throws InternalErrorException
     * @throws InvalidArgumentException
     * @throws NotFoundException
     * @throws ReflectionException
     */
    protected function findBackgroundJobOfRootConversation(
        AgentBackgroundJobsService $agentBackgroundJobsService,
        AIConversation $rootConversation,
        int $agentBackgroundJobId
    ): AgentBackgroundJob {
        $agentBackgroundJob = $agentBackgroundJobsService->find($agentBackgroundJobId, false);
        if (!$agentBackgroundJob instanceof AgentBackgroundJob || ($agentBackgroundJob->rootConversationId ?? null) !== (int)$rootConversation->id) {
            throw new NotFoundException('The background job does not exist in this conversation.');
        }
        return $agentBackgroundJob;
    }
}
