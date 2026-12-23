<?php

declare(strict_types=1);

namespace DDD\Domain\AI\Exceptions\Evals;

use DDD\Domain\AI\Entities\Evals\SuiteRuns\AgentEvalSuiteRun;
use DDD\Infrastructure\Base\DateTime\DateTime;
use DDD\Infrastructure\Exceptions\ConflictException;

/**
 * Another run holds the run slot (409, `refusalCode` `eval_run_already_running`): the running run's id, origin, starter
 * and start, so a client links to it and a console names it. The slot is the UNIQUE column `activeRunSlot`: the strict
 * insert of the second run failed.
 *
 * @phpstan-consistent-constructor
 */
class AgentEvalRunAlreadyRunningException extends ConflictException
{
    public const string CODE_ALREADY_RUNNING = 'eval_run_already_running';

    /** @var string Always `eval_run_already_running` */
    public string $refusalCode = self::CODE_ALREADY_RUNNING;

    /** @var int|null The running run; null when it ended between the refused insert and the read */
    public ?int $evalRunId = null;

    /** @var string|null Where the running run was started: ADMIN or CONSOLE */
    public ?string $origin = null;

    /** @var int|null Who started the running run */
    public ?int $startedByAccountId = null;

    /** @var DateTime|null When the running run started (UTC) */
    public ?DateTime $startedAt = null;

    /** @var string|null The state of the running run */
    public ?string $status = null;

    /** The refusal for the run that holds the slot (null: it ended meanwhile). */
    public static function forRunningRun(?AgentEvalSuiteRun $runningAgentEvalSuiteRun): static
    {
        $agentEvalRunAlreadyRunningException = new static(AgentEvalRunRefusalTexts::ALREADY_RUNNING_MESSAGE);
        if ($runningAgentEvalSuiteRun !== null) {
            $agentEvalRunAlreadyRunningException->evalRunId = isset($runningAgentEvalSuiteRun->id) ? (int)$runningAgentEvalSuiteRun->id : null;
            $agentEvalRunAlreadyRunningException->origin = $runningAgentEvalSuiteRun->origin;
            $agentEvalRunAlreadyRunningException->startedByAccountId = $runningAgentEvalSuiteRun->startedByAccountId;
            $agentEvalRunAlreadyRunningException->startedAt = $runningAgentEvalSuiteRun->startedAt;
            $agentEvalRunAlreadyRunningException->status = $runningAgentEvalSuiteRun->status;
        }
        return $agentEvalRunAlreadyRunningException;
    }

    /** One line for a console: `eval run #12 (ADMIN, started by account 7, since 2026-12-23 10:00 UTC, RUNNING)`. */
    public function describeRunningRun(): string
    {
        if ($this->evalRunId === null) {
            return 'an eval run that ended meanwhile';
        }
        return sprintf(
            'eval run #%d (%s, started by %s, since %s UTC, %s)',
            $this->evalRunId,
            $this->origin ?? 'unknown origin',
            $this->startedByAccountId !== null ? 'account ' . $this->startedByAccountId : 'an unknown account',
            $this->startedAt?->format('Y-m-d H:i') ?? '?',
            $this->status ?? '?'
        );
    }
}
