<?php

declare(strict_types=1);

namespace DDD\Tests\Agents\Symfony\Commands\Agents\Eval;

use DDD\Domain\AI\Entities\Evals\Runs\AgentEvalRunEstimate;
use DDD\Domain\AI\Entities\Evals\Runs\AgentEvalRunSelection;
use DDD\Domain\AI\Entities\Evals\SuiteRuns\AgentEvalSuiteRun;
use DDD\Domain\AI\Exceptions\Evals\AgentEvalRunAlreadyRunningException;
use DDD\Domain\AI\Services\Eval\AgentEvalSuiteRunJobsService;
use DDD\Infrastructure\Base\DateTime\DateTime;

/** A stage whose run slot another run holds: the job columns exist, the console's insert of its row is refused. */
class AgentEvalSuiteRunJobsServiceWithTakenSlotDouble extends AgentEvalSuiteRunJobsService
{
    /** @var int How often the console asked to open its row */
    public int $openAttempts = 0;

    public function areJobColumnsAvailable(): bool
    {
        return true;
    }

    public function openConsoleRun(
        string $command,
        ?string $suiteLabel,
        ?float $maxCostInUSD,
        ?AgentEvalRunSelection $agentEvalRunSelection,
        ?AgentEvalRunEstimate $agentEvalRunEstimate,
        int $casesPlanned,
        ?int $startedByAccountId,
        bool $takesRunSlot = true
    ): AgentEvalSuiteRun {
        $this->openAttempts++;
        $runningRun = AgentEvalSuiteRun::newInstance();
        $runningRun->id = 12;
        $runningRun->origin = AgentEvalSuiteRun::ORIGIN_ADMIN;
        $runningRun->status = AgentEvalSuiteRun::STATUS_RUNNING;
        $runningRun->startedByAccountId = 3;
        $runningRun->startedAt = DateTime::fromString('2026-12-23 10:00:00');
        throw AgentEvalRunAlreadyRunningException::forRunningRun($runningRun);
    }
}
