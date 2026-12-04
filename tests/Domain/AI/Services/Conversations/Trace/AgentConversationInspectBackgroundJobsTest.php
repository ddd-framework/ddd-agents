<?php

declare(strict_types=1);

namespace DDD\Tests\Agents\Domain\AI\Services\Conversations\Trace;

use DDD\Domain\AI\Entities\Conversations\AIConversation;
use DDD\Domain\AI\Services\Conversations\AIConversationsService;
use DDD\Domain\AI\Services\Conversations\BackgroundJobs\AgentBackgroundJobsService;
use DDD\Domain\AI\Services\Conversations\Trace\AgentConversationInspectService;
use DDD\Domain\Base\Entities\Entity;
use DDD\Tests\Agents\Presentation\Api\Agents\Conversations\BackgroundJobsServiceDouble;
use DDD\Tests\Agents\Support\IntegrationTestCase;

/**
 * The inspection lists the background jobs of the ROOT of a conversation's tree, newest first, at most 200: a
 * sub-agent's conversation lists its root's jobs.
 */
class AgentConversationInspectBackgroundJobsTest extends IntegrationTestCase
{
    public function testARootListsItsOwnJobsAtMostTwoHundred(): void
    {
        $backgroundJobsService = new BackgroundJobsServiceDouble();
        $this->replaceService(AgentBackgroundJobsService::class, $backgroundJobsService);
        $rootConversation = AIConversation::newInstance();
        $rootConversation->id = 7;

        (new AgentConversationInspectService())->findBackgroundJobs($rootConversation, true);

        self::assertSame([[7, AgentConversationInspectService::BACKGROUND_JOBS_MAX_ROWS]], $backgroundJobsService->jobsOfRootCalls);
        self::assertSame(200, AgentConversationInspectService::BACKGROUND_JOBS_MAX_ROWS);
    }

    public function testASubAgentsConversationListsTheJobsOfItsRoot(): void
    {
        $backgroundJobsService = new BackgroundJobsServiceDouble();
        $this->replaceService(AgentBackgroundJobsService::class, $backgroundJobsService);
        $rootConversation = AIConversation::newInstance();
        $rootConversation->id = 7;
        $conversationsService = new class extends AIConversationsService {
            public ?AIConversation $rootConversation = null;

            public function __construct()
            {
            }

            public function find(string|int|null $entityId, bool $useEntityRegistrCache = true): ?Entity
            {
                return (int)$entityId === (int)$this->rootConversation?->id ? $this->rootConversation : null;
            }
        };
        $conversationsService->rootConversation = $rootConversation;
        $this->replaceService(AIConversationsService::class, $conversationsService);
        $subAgentConversation = AIConversation::newInstance();
        $subAgentConversation->id = 9;
        $subAgentConversation->rootConversationId = 7;

        (new AgentConversationInspectService())->findBackgroundJobs($subAgentConversation, true);

        self::assertSame([[7, AgentConversationInspectService::BACKGROUND_JOBS_MAX_ROWS]], $backgroundJobsService->jobsOfRootCalls);
    }
}
