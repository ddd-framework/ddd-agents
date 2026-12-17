<?php

declare(strict_types=1);

namespace DDD\Tests\Agents\Fixtures\BackgroundCopies;

use DDD\Domain\AI\Services\Conversations\BackgroundJobs\ToolCalls\AgentToolCallBackgroundJobsService;
use DDD\Domain\AI\Services\Drives\AgentFileTransferSlicesService;
use DDD\Presentation\Mcp\Client\Agents\AgentFilesMCPPackage;

/** The file tools with the background jobs and the slices of the copy tests (no worker, no database) */
class CopyFilesPackageWithRecordedJobs extends AgentFilesMCPPackage
{
    public function __construct(public RecordingContinuationBackgroundJobsService $recordingContinuationBackgroundJobsService, public AgentFileTransferSlicesService $agentFileTransferSlicesService)
    {
    }

    protected function findToolCallBackgroundJobsService(): AgentToolCallBackgroundJobsService
    {
        return $this->recordingContinuationBackgroundJobsService;
    }

    protected function findFileTransferSlicesService(): AgentFileTransferSlicesService
    {
        return $this->agentFileTransferSlicesService;
    }
}
