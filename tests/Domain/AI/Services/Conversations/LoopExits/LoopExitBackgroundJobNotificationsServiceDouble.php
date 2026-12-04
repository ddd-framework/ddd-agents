<?php

declare(strict_types=1);

namespace DDD\Tests\Agents\Domain\AI\Services\Conversations\LoopExits;

use DDD\Domain\AI\Entities\Conversations\Agent\AgentRun;
use DDD\Domain\AI\Entities\Conversations\Agent\Turns\AgentTransientMessageIds;
use DDD\Domain\AI\Entities\Conversations\AIConversation;
use DDD\Domain\AI\Services\Conversations\BackgroundJobs\AgentBackgroundJobNotificationsService;
use DDD\Presentation\Mcp\Agents\AgentConsoleStream;
use DDD\Tests\Agents\Domain\AI\Services\Conversations\RunRelease\RunReleaseEventLog;

/** The background-job notifications of the loop-exit stage: the synchronous wait at the end of a step is recorded, nothing is written. */
class LoopExitBackgroundJobNotificationsServiceDouble extends AgentBackgroundJobNotificationsService
{
    public RunReleaseEventLog $eventLog;

    public function __construct(RunReleaseEventLog $eventLog)
    {
        // The parent service is container-managed and holds no constructor state.
        $this->eventLog = $eventLog;
    }

    public function appendNotificationsOfJobsEndedInSynchronousStep(
        AgentRun $agentRun,
        AIConversation $rootConversation,
        AgentTransientMessageIds $transientMessageIds,
        ?AgentConsoleStream $consoleStream,
        bool $emitRealtimeSignal
    ): void {
        $this->eventLog->record('appendNotificationsOfJobsEndedInSynchronousStep ' . ($rootConversation->id ?? 'none'));
    }
}
