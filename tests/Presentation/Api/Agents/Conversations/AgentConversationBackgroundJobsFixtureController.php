<?php

declare(strict_types=1);

namespace DDD\Tests\Agents\Presentation\Api\Agents\Conversations;

use DDD\Domain\AI\Entities\Conversations\AIConversation;
use DDD\Domain\AI\Entities\Conversations\BackgroundJobs\AgentBackgroundJobs;
use DDD\Domain\AI\Services\Conversations\AIConversationsService;
use DDD\Domain\AI\Services\Conversations\BackgroundJobs\AgentBackgroundJobsService;
use DDD\Infrastructure\Exceptions\ForbiddenException;
use DDD\Presentation\Api\Agents\Conversations\Controller\AgentConversationBackgroundJobsTrait;
use DDD\Presentation\Api\Agents\Conversations\Controller\AgentConversationReadsTrait;
use DDD\Presentation\Api\Agents\Conversations\Dtos\AIConversationBackgroundJobStopPostRequestDto;
use DDD\Presentation\Api\Agents\Conversations\Dtos\AIConversationBackgroundJobStopPostResponseDto;

/** A consuming application's chat controller that mounts the reads and the background-job stop. */
class AgentConversationBackgroundJobsFixtureController
{
    use AgentConversationReadsTrait, AgentConversationBackgroundJobsTrait;

    /** @var bool Whether the application's gate refuses the caller */
    public bool $refusesAccess = false;

    protected function authorizeConversationAccess(): void
    {
        if ($this->refusesAccess) {
            throw new ForbiddenException('The application refuses this caller.');
        }
    }

    public function callAuthorizeConversationAccess(): void
    {
        $this->authorizeConversationAccess();
    }

    public function callBuildBackgroundJobStopResponse(
        AIConversationBackgroundJobStopPostRequestDto $requestDto,
        AIConversationsService $aiConversationsService,
        AgentBackgroundJobsService $agentBackgroundJobsService
    ): AIConversationBackgroundJobStopPostResponseDto {
        return $this->buildBackgroundJobStopResponse($requestDto, $aiConversationsService, $agentBackgroundJobsService);
    }

    public function callFindRunningBackgroundJobsOfActivity(AIConversation $conversation): AgentBackgroundJobs
    {
        return $this->findRunningBackgroundJobsOfActivity($conversation);
    }
}
