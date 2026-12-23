<?php

declare(strict_types=1);

namespace DDD\Domain\AI\Entities\Evals\Runs;

use DDD\Domain\Base\Entities\ValueObject;

/**
 * What the admin start screen needs to know of this environment: the stage and its run slot, whether runs can start
 * here (the job columns, the usage log), why write cases are skipped, the processes of a run, the default harness
 * models, the unit of a case without history, the cap presets and the tolerance of a confirmed estimate.
 *
 * @phpstan-consistent-constructor
 */
class AgentEvalRunEnvironment extends ValueObject
{
    /** @var string|null `APP_STAGE` */
    public ?string $stage = null;

    /** @var string The run slot of this stage (one run at a time) */
    public string $runSlot = '';

    /** @var bool Whether the stored runs have their job columns (else no run can start here) */
    public bool $jobColumnsAvailable = false;

    /** @var bool Whether model calls book their costs (else no run can start here) */
    public bool $usageLogEnabled = false;

    /** @var string|null Why write cases are skipped on this stage; null when they run */
    public ?string $writeCasesRefusalReason = null;

    /** @var int The case processes a run started here runs at the same time */
    public int $maxProcesses = 0;

    /** @var string|null The agent model of a run that names none (the conversation's default) */
    public ?string $defaultModelName = null;

    /** @var string|null The judge model of a run that names none */
    public ?string $defaultJudgeModelName = null;

    /** @var string|null The simulated owner's model of a run that names none */
    public ?string $defaultDriverModelName = null;

    /** @var float The unit of a case run without history in USD */
    public float $defaultCaseRunCostInUSD = 0.0;

    /** @var float|null The highest cap an admin start accepts in USD; null = no maximum */
    public ?float $maxCapInUSD = null;

    /** @var int[] The cap presets in percent above the estimate */
    public array $capPresetPercents = [];

    /** @var float How far a confirmed estimate may be from the fresh one, in percent */
    public float $estimateTolerancePercent = 0.0;

    /** @var int Seconds a started run waits for its worker before it fails */
    public int $startClaimTimeoutSeconds = 0;

    /** @var int Seconds without heartbeat after which a run counts as lost */
    public int $heartbeatStaleSeconds = 0;
}
