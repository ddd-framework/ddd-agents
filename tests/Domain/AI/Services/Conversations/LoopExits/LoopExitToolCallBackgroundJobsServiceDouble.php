<?php

declare(strict_types=1);

namespace DDD\Tests\Agents\Domain\AI\Services\Conversations\LoopExits;

use DDD\Domain\AI\Entities\Conversations\BackgroundJobs\ToolCalls\AgentBackgroundToolCalls;
use DDD\Domain\AI\Services\Conversations\BackgroundJobs\ToolCalls\AgentToolCallBackgroundJobsService;

/** No database in the loop test: no detached tool call owes its result row. */
class LoopExitToolCallBackgroundJobsServiceDouble extends AgentToolCallBackgroundJobsService
{
    public function __construct()
    {
        // container-managed parent without constructor state
    }

    /**
     * No row owes its result.
     *
     * @param int $rootConversationId
     * @return AgentBackgroundToolCalls
     */
    public function findToolCallsWithResultOwedAfterNotification(int $rootConversationId): AgentBackgroundToolCalls
    {
        return AgentBackgroundToolCalls::newInstance();
    }
}
