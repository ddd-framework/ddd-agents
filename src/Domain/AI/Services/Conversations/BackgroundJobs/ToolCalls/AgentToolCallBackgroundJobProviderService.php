<?php

declare(strict_types=1);

namespace DDD\Domain\AI\Services\Conversations\BackgroundJobs\ToolCalls;

use DDD\Domain\AI\Entities\Conversations\BackgroundJobs\AgentBackgroundJob;
use DDD\Domain\AI\Entities\Conversations\BackgroundJobs\AgentBackgroundJobOutcome;
use DDD\Domain\AI\Entities\Conversations\BackgroundJobs\AgentBackgroundJobReading;
use DDD\Domain\AI\Entities\Conversations\BackgroundJobs\ToolCalls\AgentBackgroundToolCall;
use DDD\Domain\AI\Services\Conversations\BackgroundJobs\AgentBackgroundJobProviderInterface;
use DDD\Infrastructure\Services\DDDService;
use DDD\Infrastructure\Services\Service;

/**
 * The provider of a tool call that runs as a background job (kind {@see self::KIND}, reference = the id of the turn's
 * tool-call row, label = the tool's name). It reports itself: the worker ends a detached call's job
 * ({@see AgentToolCallBackgroundJobsService::runJobInWorker()}), so the core never checks it by reading; the reaper's
 * deadline is the backstop. Its state, outcome and live line come from the call's row ({@see AgentBackgroundToolCall}).
 */
class AgentToolCallBackgroundJobProviderService extends Service implements AgentBackgroundJobProviderInterface
{
    public const string KIND = 'tool.call';

    public function getKind(): string
    {
        return self::KIND;
    }

    public function isObservedByReading(): bool
    {
        return false;
    }

    /** From the call's row: the stored outcome ends it SUCCEEDED or FAILED, a stop CANCELLED, a lost row LOST. */
    public function readState(AgentBackgroundJob $agentBackgroundJob): AgentBackgroundJobReading
    {
        $agentBackgroundToolCall = $this->toolCallBackgroundJobsService()->findToolCallOfJobWithoutCache((int)$agentBackgroundJob->id);
        if (!$agentBackgroundToolCall instanceof AgentBackgroundToolCall) {
            return AgentBackgroundJobReading::ended(AgentBackgroundJob::STATE_LOST, 'the data of the call is gone');
        }
        if ($agentBackgroundToolCall->hasOutcome()) {
            return AgentBackgroundJobReading::ended($agentBackgroundToolCall->outcomeToolCall->isError() ? AgentBackgroundJob::STATE_FAILED : AgentBackgroundJob::STATE_SUCCEEDED);
        }
        if ($agentBackgroundToolCall->isCancelled()) {
            return AgentBackgroundJobReading::ended(AgentBackgroundJob::STATE_CANCELLED);
        }
        return AgentBackgroundJobReading::running($this->describeLive($agentBackgroundJob));
    }

    /**
     * `` `readDocuments` finished. Its full result follows as a tool result. ``, the failure with what may
     * persist, or the end without a result (a deadline, a stop).
     */
    public function collectOutcome(AgentBackgroundJob $agentBackgroundJob): AgentBackgroundJobOutcome
    {
        $agentBackgroundToolCallsService = $this->toolCallBackgroundJobsService();
        $agentBackgroundToolCall = $agentBackgroundToolCallsService->findToolCallOfJobWithoutCache((int)$agentBackgroundJob->id)
            ?? AgentBackgroundToolCall::newInstance();
        return $agentBackgroundToolCallsService->buildJobOutcome($agentBackgroundJob, $agentBackgroundToolCall);
    }

    /**
     * Stamps the stop on the call's row: a worker that has not claimed it runs nothing; a running PHP call runs to its
     * end or its limit, and its outcome is dropped (the job ended, {@see AgentBackgroundJobsService::endJob()} loses).
     */
    public function cancel(AgentBackgroundJob $agentBackgroundJob): void
    {
        $agentBackgroundToolCallsService = $this->toolCallBackgroundJobsService();
        $agentBackgroundToolCallsService->cancelToolCallOfJob((int)$agentBackgroundJob->id, $agentBackgroundToolCallsService->createNow());
    }

    /**
     * `` `readDocuments` running 95 s (limit 300 s) ``, with the progress the body recorded after it
     * (`` · 12 of 45 files copied … ``); `` `readDocuments` waiting for a worker `` before the claim.
     */
    public function describeLive(AgentBackgroundJob $agentBackgroundJob): ?string
    {
        $agentBackgroundToolCallsService = $this->toolCallBackgroundJobsService();
        $agentBackgroundToolCall = $agentBackgroundToolCallsService->findToolCallOfJobWithoutCache((int)$agentBackgroundJob->id);
        $toolName = (string)($agentBackgroundJob->toolName ?? $agentBackgroundJob->label ?? '?');
        if (!$agentBackgroundToolCall instanceof AgentBackgroundToolCall) {
            return null;
        }
        if (($agentBackgroundToolCall->executionStartedAt ?? null) === null) {
            return '`' . $toolName . '` waiting for a worker';
        }
        $limitSeconds = max(0, ($agentBackgroundJob->deadlineAt ?? $agentBackgroundToolCallsService->createNow())->getTimestamp()
            - ($agentBackgroundJob->startedAt ?? $agentBackgroundToolCallsService->createNow())->getTimestamp()
            - AgentToolCallBackgroundJobsService::DEADLINE_GRACE_AFTER_LIMIT_SECONDS);
        // the progress the body recorded (`12 of 45 files …`, {@see AgentToolCallBackgroundJobsService::recordProgressOfRunningBody()})
        $progressNote = trim((string)($agentBackgroundJob->liveNote ?? ''));
        return '`' . $toolName . '` running ' . $agentBackgroundToolCall->getRunSeconds($agentBackgroundToolCallsService->createNow()) . ' s (limit ' . $limitSeconds . ' s)'
            . ($progressNote !== '' ? ' · ' . $progressNote : '');
    }

    protected function toolCallBackgroundJobsService(): AgentToolCallBackgroundJobsService
    {
        /** @var AgentToolCallBackgroundJobsService $agentToolCallBackgroundJobsService */
        $agentToolCallBackgroundJobsService = DDDService::instance()->getService(AgentToolCallBackgroundJobsService::class);
        return $agentToolCallBackgroundJobsService;
    }
}
