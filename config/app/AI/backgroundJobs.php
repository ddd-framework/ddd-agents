<?php

declare(strict_types=1);

/**
 * Background jobs of conversations — read by
 * {@see \DDD\Domain\AI\Services\Conversations\BackgroundJobs\AgentBackgroundJobsService} and
 * {@see \DDD\Domain\AI\Services\Conversations\BackgroundJobs\AgentBackgroundJobNotificationsService} as
 * `Config::get('AI.backgroundJobs')`. An application replaces this file whole with its own
 * `config/app/AI/backgroundJobs.php`; a missing key keeps its default.
 *
 * - `detachWindowSeconds`: how long a call runs in the foreground before it is detached into a job.
 * - `maxRunSeconds`: the cap of every deadline and every wake-up (`wake_me`); a job's deadline is cut to its start plus
 *   this. For jobs of hours raise it together with `AI.Sandbox.runner.maxJobTimeoutSeconds` and the runner's limit.
 * - `maxUnreportedJobsPerConversation`: a root with this many unreported jobs starts no further one.
 * - `maxJobsPerOwnerTurn`: the jobs (every kind, wake-ups included) a root starts since the owner's newest message; a
 *   chain "a job ends, the agent starts the next one" has no other bound in an interactive conversation.
 * - `timer.maxOpenPerConversation`: open wake-ups of one root.
 * - `timer.maxWakeUpsWithoutOwnerMessage`: wake-ups set since the owner last wrote; then the agent must tell the owner.
 * - `outcomeCollectGraceSeconds`: an ended job without its report gets its outcome collected and its report written by
 *   the reaper or the turn head after this.
 * - `overdueCheckGraceSeconds`: a check overdue by more than this is dispatched again by the reaper.
 * - `scheduledRun.maxJobsPerRun`: the jobs one scheduled run starts at most (every kind, reported ones included). A run
 *   waits for its jobs and ends only after the turn that reads the last end; nobody is present to stop a chain of
 *   jobs, so the run's jobs are capped (the wake-ups of a run are also capped by `timer.maxWakeUpsWithoutOwnerMessage`).
 *
 * The check steps (2, 5, 10, 30 s) are no setting: each one is a delay queue of the host
 * ({@see \DDD\Domain\AI\MessageHandlers\BackgroundJobs\AgentBackgroundJobCheckMessage::CHECK_DELAYS_SECONDS}).
 */
return [
    'detachWindowSeconds' => 30,
    'maxRunSeconds' => 3600,
    'maxUnreportedJobsPerConversation' => 8,
    'maxJobsPerOwnerTurn' => 50,
    'timer' => [
        'maxOpenPerConversation' => 3,
        'maxWakeUpsWithoutOwnerMessage' => 10,
    ],
    'outcomeCollectGraceSeconds' => 120,
    'overdueCheckGraceSeconds' => 60,
    'scheduledRun' => [
        'maxJobsPerRun' => 20,
    ],
];
