<?php

declare(strict_types=1);

namespace DDD\Tests\Agents\Domain\AI\Entities\Conversations\BackgroundJobs;

use DDD\Domain\AI\Entities\Conversations\AIConversation;
use DDD\Domain\AI\Services\Conversations\BackgroundJobs\AgentBackgroundJobsService;
use DDD\Tests\Agents\Support\IntegrationTestCase;

/**
 * {@see AIConversation::hasBackgroundJobHistory()} keeps only a "yes": a job a forked call started in a child process
 * never reaches the parent's object, so a kept "no" hid the background group and the state note for the rest of the
 * turn.
 */
class BackgroundJobHistoryMemoTest extends IntegrationTestCase
{
    public function testANoIsReadAgainAndAYesIsKept(): void
    {
        $agentBackgroundJobsService = new class extends AgentBackgroundJobsService {
            public bool $hasJob = false;

            public int $reads = 0;

            public function __construct()
            {
            }

            public function hasJobOfRootConversation(AIConversation $rootConversation): bool
            {
                $this->reads++;
                return $this->hasJob;
            }
        };
        $this->replaceService(AgentBackgroundJobsService::class, $agentBackgroundJobsService);
        $rootConversation = AIConversation::newInstance();
        $rootConversation->id = 4100;
        $rootConversation->rootConversationId = null;
        $rootConversation->delegatedFromMessageId = null;

        self::assertFalse($rootConversation->hasBackgroundJobHistory());
        // a forked call of the step started a job in its child process
        $agentBackgroundJobsService->hasJob = true;
        self::assertTrue($rootConversation->hasBackgroundJobHistory(), 'the "no" was read again');
        $agentBackgroundJobsService->hasJob = false;
        self::assertTrue($rootConversation->hasBackgroundJobHistory(), 'a "yes" is kept');
        self::assertSame(2, $agentBackgroundJobsService->reads);
    }
}
