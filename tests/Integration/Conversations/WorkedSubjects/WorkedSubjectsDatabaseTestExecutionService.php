<?php

declare(strict_types=1);

namespace DDD\Tests\Agents\Integration\Conversations\WorkedSubjects;

use DDD\Domain\AI\Services\Conversations\Agent\AgentToolCallExecutionService;
use DDD\Presentation\Mcp\Services\MCPToolExecutorService;

/** @internal the loop's execution with the throwing executor */
class WorkedSubjectsDatabaseTestExecutionService extends AgentToolCallExecutionService
{
    public function __construct()
    {
    }

    protected function findToolExecutor(): MCPToolExecutorService
    {
        return new WorkedSubjectsDatabaseTestExecutor();
    }
}
