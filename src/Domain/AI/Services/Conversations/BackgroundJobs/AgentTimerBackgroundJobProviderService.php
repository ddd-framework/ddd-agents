<?php

declare(strict_types=1);

namespace DDD\Domain\AI\Services\Conversations\BackgroundJobs;

use DDD\Domain\AI\Entities\Conversations\BackgroundJobs\AgentBackgroundJob;
use DDD\Domain\AI\Entities\Conversations\BackgroundJobs\AgentBackgroundJobOutcome;
use DDD\Domain\AI\Entities\Conversations\BackgroundJobs\AgentBackgroundJobReading;
use DDD\Infrastructure\Services\Service;
use DDD\Infrastructure\Base\DateTime\DateTime;

/**
 * The core's own provider: a wake-up the agent set with `wake_me` (kind {@see self::KIND}, reference
 * `wake:<toolCallId>`, label = the note, `dueAt` = the moment it rings). It ends SUCCEEDED at `dueAt`; its outcome is the
 * note; there is no work to cancel.
 */
class AgentTimerBackgroundJobProviderService extends Service implements AgentBackgroundJobProviderInterface
{
    public const string KIND = 'timer';

    public function getKind(): string
    {
        return self::KIND;
    }

    public function isObservedByReading(): bool
    {
        return true;
    }

    /** `ended(SUCCEEDED)` from `dueAt` on, else `running(null, dueAt)`. A wake-up without `dueAt` rings at once. */
    public function readState(AgentBackgroundJob $agentBackgroundJob): AgentBackgroundJobReading
    {
        $dueAt = $agentBackgroundJob->dueAt ?? null;
        if ($dueAt === null || $this->createNow()->getTimestamp() >= $dueAt->getTimestamp()) {
            return AgentBackgroundJobReading::ended(AgentBackgroundJob::STATE_SUCCEEDED);
        }
        return AgentBackgroundJobReading::running(null, $dueAt);
    }

    /** The text of the note. */
    public function collectOutcome(AgentBackgroundJob $agentBackgroundJob): AgentBackgroundJobOutcome
    {
        return AgentBackgroundJobOutcome::create((string)($agentBackgroundJob->label ?? ''));
    }

    /** Nothing to stop. */
    public function cancel(AgentBackgroundJob $agentBackgroundJob): void
    {
    }

    /** `rings in 240 s`; null once it rang. */
    public function describeLive(AgentBackgroundJob $agentBackgroundJob): ?string
    {
        $dueAt = $agentBackgroundJob->dueAt ?? null;
        if ($dueAt === null) {
            return null;
        }
        $secondsUntilDue = $dueAt->getTimestamp() - $this->createNow()->getTimestamp();
        return $secondsUntilDue > 0 ? 'rings in ' . $secondsUntilDue . ' s' : null;
    }

    /** The current moment; a test double moves it. */
    protected function createNow(): DateTime
    {
        return DateTime::fromTimestamp(time());
    }
}
