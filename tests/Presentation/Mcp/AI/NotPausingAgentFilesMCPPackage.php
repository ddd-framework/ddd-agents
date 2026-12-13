<?php

declare(strict_types=1);

namespace DDD\Tests\Agents\Presentation\Mcp\AI;

use DDD\Presentation\Mcp\Client\Agents\AgentFilesMCPPackage;

/** The drive tools without the pause between two reads of a file in the scan; counts the pauses. */
class NotPausingAgentFilesMCPPackage extends AgentFilesMCPPackage
{
    public int $pauseCount = 0;

    protected function pauseWhileTheScanRuns(): void
    {
        $this->pauseCount++;
    }
}
