<?php

declare(strict_types=1);

namespace DDD\Tests\Agents\Fixtures\BackgroundJobs;

use DDD\Domain\AI\Entities\Conversations\BackgroundJobs\AgentBackgroundJob;
use DDD\Domain\AI\Entities\Conversations\BackgroundJobs\AgentBackgroundJobOutcome;
use DDD\Domain\AI\Entities\Conversations\BackgroundJobs\AgentBackgroundJobReading;
use DDD\Domain\AI\Services\Conversations\BackgroundJobs\AgentBackgroundJobProviderInterface;
use RuntimeException;

/**
 * A background job provider for tests: answers the readings it was given in order (the last one again when they run
 * out), the outcome it was given, and records every call. A failure can be scripted for `collectOutcome()` and
 * `cancel()`.
 */
class RecordingBackgroundJobProvider implements AgentBackgroundJobProviderInterface
{
    /** @var AgentBackgroundJobReading[] The readings still to answer */
    public array $readings = [];

    /** @var string[] Every call, in order: `readState:<id>`, `collectOutcome:<id>`, `cancel:<id>`, `describeLive:<id>` */
    public array $calls = [];

    /** @var array<int, array{state: string|null, reportKind: string|null}> What each cancelled job carried at its cancel, by job id */
    public array $cancelledJobStates = [];

    public ?AgentBackgroundJobOutcome $outcome = null;

    public ?string $collectOutcomeFailure = null;

    public ?string $cancelFailure = null;

    public ?string $liveDescription = null;

    public function __construct(public string $kind = 'test.recording', public bool $observedByReading = true)
    {
    }

    public function getKind(): string
    {
        return $this->kind;
    }

    public function isObservedByReading(): bool
    {
        return $this->observedByReading;
    }

    public function readState(AgentBackgroundJob $agentBackgroundJob): AgentBackgroundJobReading
    {
        $this->calls[] = 'readState:' . ($agentBackgroundJob->id ?? '?');
        if ($this->readings === []) {
            return AgentBackgroundJobReading::running();
        }
        return count($this->readings) > 1 ? array_shift($this->readings) : $this->readings[0];
    }

    public function collectOutcome(AgentBackgroundJob $agentBackgroundJob): AgentBackgroundJobOutcome
    {
        $this->calls[] = 'collectOutcome:' . ($agentBackgroundJob->id ?? '?');
        if ($this->collectOutcomeFailure !== null) {
            throw new RuntimeException($this->collectOutcomeFailure);
        }
        return $this->outcome ?? AgentBackgroundJobOutcome::create('done', null, 0, 1.0);
    }

    public function cancel(AgentBackgroundJob $agentBackgroundJob): void
    {
        $this->calls[] = 'cancel:' . ($agentBackgroundJob->id ?? '?');
        $this->cancelledJobStates[(int)($agentBackgroundJob->id ?? 0)] = ['state' => $agentBackgroundJob->state ?? null, 'reportKind' => $agentBackgroundJob->reportKind ?? null];
        if ($this->cancelFailure !== null) {
            throw new RuntimeException($this->cancelFailure);
        }
    }

    public function describeLive(AgentBackgroundJob $agentBackgroundJob): ?string
    {
        $this->calls[] = 'describeLive:' . ($agentBackgroundJob->id ?? '?');
        return $this->liveDescription;
    }
}
