<?php

declare(strict_types=1);

namespace DDD\Domain\AI\Entities\Evals\SuiteRuns;

use DDD\Domain\AI\Entities\Evals\AgentEvalCaseRows;
use DDD\Domain\AI\Entities\Evals\AgentEvalRunCosts;
use DDD\Domain\AI\Entities\Evals\AgentEvalStoredRunOptions;
use DDD\Domain\AI\Entities\Evals\Runs\AgentEvalRunEstimate;
use DDD\Domain\AI\Entities\Evals\Runs\AgentEvalRunSelection;
use DDD\Domain\AI\Entities\Evals\Runs\AgentEvalSuiteRunProgress;
use DDD\Domain\AI\Entities\Evals\SuiteRuns\AgentEvalSuiteCases\AgentEvalSuiteCase;
use DDD\Domain\AI\Entities\Evals\SuiteRuns\AgentEvalSuiteCases\AgentEvalSuiteCases;
use DDD\Domain\AI\Repo\DB\Evals\SuiteRuns\DBAgentEvalSuiteRun;
use DDD\Domain\AI\Services\Eval\AgentEvalResultFilesService;
use DDD\Domain\AI\Services\Eval\AgentEvalSuiteCasesService;
use DDD\Domain\AI\Services\Eval\AgentEvalSuiteRunsService;
use DDD\Domain\Base\Entities\ChangeHistory\ChangeHistoryTrait;
use DDD\Domain\Base\Entities\Entity;
use DDD\Domain\Base\Entities\LazyLoad\LazyLoad;
use DDD\Domain\Base\Entities\LazyLoad\LazyLoadRepo;
use DDD\Domain\Base\Entities\LlmMarkdownRenderable;
use DDD\Domain\Base\Entities\QueryOptions\QueryOptionsTrait;
use DDD\Domain\Base\Repo\DB\Database\DatabaseColumn;
use DDD\Domain\Base\Repo\DB\Database\DatabaseIndex;
use DDD\Infrastructure\Base\DateTime\DateTime;
use DDD\Infrastructure\Services\DDDService;
use DDD\Infrastructure\Validation\Constraints\Choice;
use Symfony\Component\Validator\Constraints\Length;
use Symfony\Component\Validator\Constraints\NotNull;

/**
 * One finished run of an evaluation command: which command ran with which label and options on which host, when it
 * started and ended (UTC), how many of its cases ended in which verdict, and the folder its full traces were written
 * to on that host. Written once at the end of the run by the evaluation command that owns the run
 * ({@see AgentEvalSuiteRunsService::recordSuiteRun()}), so an agent without a shell can read evaluation results; the
 * traces themselves stay files on the host that ran the run.
 *
 * Read rights: an admin with access to all resources reads every row, every other account none
 * ({@see DBAgentEvalSuiteRun::applyReadRightsQuery()}).
 *
 * The cost columns (`casesNotRun`, `totalCostInUSD`, `runCosts`, added in 2.4.0) are read and written only once the
 * table has them ({@see \DDD\Domain\AI\Services\Eval\AgentEvalSuiteRunCostSchemaService}); before their DDL a run is
 * stored without them and a loaded run leaves them null (0 for `casesNotRun`).
 *
 * The job columns (added in 3.19.0: `status` … `followUpOfAgentEvalSuiteRunId`) make the row the live record of a run
 * from its start: written when the run starts (`PREPARING` for a run started in the admin, `RUNNING` for a console
 * run), updated with its heartbeat and progress while it runs, closed with its end reason. One run at a time holds the
 * slot `activeRunSlot` (UNIQUE: the strict insert of a second run fails), freed when the run closes. A row written
 * before the job columns (or by a command that keeps no live record) has no `status`: it reads as FINISHED
 * ({@see getEffectiveStatus()}). Until their DDL the columns are left out of reads and writes
 * ({@see \DDD\Domain\AI\Services\Eval\AgentEvalSuiteRunJobSchemaService}): the console runs as before and the admin
 * start refuses with `eval_run_schema_missing`.
 *
 * @method static AgentEvalSuiteRunsService getService()
 * @method static DBAgentEvalSuiteRun getRepoClassInstance(string $repoType = null)
 */
#[LazyLoadRepo(LazyLoadRepo::DB, DBAgentEvalSuiteRun::class)]
class AgentEvalSuiteRun extends Entity implements LlmMarkdownRenderable
{
    use ChangeHistoryTrait, QueryOptionsTrait;

    /** @var int The longest stored command name; a longer one is cut. */
    public const int COMMAND_MAX_LENGTH = 64;

    /** @var int The longest stored label; a longer one is cut. */
    public const int SUITE_LABEL_MAX_LENGTH = 128;

    /** @var int The longest stored host name; a longer one is cut. */
    public const int HOST_MAX_LENGTH = 128;

    /** @var int The longest stored folder name; a longer one is cut. */
    public const int LOG_DIRECTORY_NAME_MAX_LENGTH = 191;

    /** @var string Started in the admin, waiting for its worker to claim it */
    public const string STATUS_PREPARING = 'PREPARING';

    /** @var string Its cases run */
    public const string STATUS_RUNNING = 'RUNNING';

    /** @var string A stop was asked for: the queue is dropped, running writes finish and restore */
    public const string STATUS_STOPPING = 'STOPPING';

    /** @var string Ended by a stop (an operator's, a start cancelled before the claim) */
    public const string STATUS_STOPPED = 'STOPPED';

    /** @var string Ended without its process closing it (the start failed, the process was lost, the slot released) */
    public const string STATUS_ABORTED = 'ABORTED';

    /** @var string Ended on its own (every case ran, or the cost cap was reached); a row without status reads so */
    public const string STATUS_FINISHED = 'FINISHED';

    /** @var string[] The states of a run that holds the run slot */
    public const array ACTIVE_STATUSES = [self::STATUS_PREPARING, self::STATUS_RUNNING, self::STATUS_STOPPING];

    public const array STATUSES = [self::STATUS_PREPARING, self::STATUS_RUNNING, self::STATUS_STOPPING, self::STATUS_STOPPED, self::STATUS_ABORTED, self::STATUS_FINISHED];

    public const string END_REASON_COMPLETED = 'COMPLETED';
    public const string END_REASON_CAP_REACHED = 'CAP_REACHED';
    public const string END_REASON_STOPPED_BY_USER = 'STOPPED_BY_USER';
    public const string END_REASON_MAX_DURATION = 'MAX_DURATION';
    public const string END_REASON_START_CANCELLED = 'START_CANCELLED';
    public const string END_REASON_START_FAILED = 'START_FAILED';
    public const string END_REASON_PROCESS_LOST = 'PROCESS_LOST';

    /** @var string An operator freed the slot of a run by hand (`app:agent:eval-run-release-slot`) */
    public const string END_REASON_SLOT_RELEASED = 'SLOT_RELEASED';

    public const array END_REASONS = [
        self::END_REASON_COMPLETED, self::END_REASON_CAP_REACHED, self::END_REASON_STOPPED_BY_USER, self::END_REASON_MAX_DURATION,
        self::END_REASON_START_CANCELLED, self::END_REASON_START_FAILED, self::END_REASON_PROCESS_LOST, self::END_REASON_SLOT_RELEASED,
    ];

    /** @var string Started in the admin (a worker runs it) */
    public const string ORIGIN_ADMIN = 'ADMIN';

    /** @var string Started on the console */
    public const string ORIGIN_CONSOLE = 'CONSOLE';

    public const array ORIGINS = [self::ORIGIN_ADMIN, self::ORIGIN_CONSOLE];

    /** @var string The run slot of a stage that names none */
    public const string DEFAULT_RUN_SLOT = 'default';

    /** @var int The longest run slot */
    public const int RUN_SLOT_MAX_LENGTH = 64;

    /** @var string|null What the run covered: the suite run's `--label`, the tool suite's skill or case scope, the purpose of a purposed run. */
    #[Length(max: 128)]
    public ?string $suiteLabel = null;

    /** @var string|null The name of the console command that recorded the run. */
    #[NotNull]
    #[Length(max: 64)]
    public ?string $command = null;

    /** @var string|null The host name of the machine that ran the run (the traces are files there). */
    #[Length(max: 128)]
    #[DatabaseIndex(indexType: DatabaseIndex::TYPE_NONE)]
    public ?string $host = null;

    /** @var DateTime|null When the run started (UTC). */
    #[NotNull]
    public ?DateTime $startedAt = null;

    /** @var DateTime|null When the run ended and its results were written (UTC). */
    #[DatabaseIndex(indexType: DatabaseIndex::TYPE_NONE)]
    public ?DateTime $finishedAt = null;

    /** @var int Cases recorded, every verdict. */
    #[DatabaseIndex(indexType: DatabaseIndex::TYPE_NONE)]
    public int $casesTotal = 0;

    /** @var int Cases with the verdict PASS. */
    #[DatabaseIndex(indexType: DatabaseIndex::TYPE_NONE)]
    public int $casesPassed = 0;

    /** @var int Cases with the verdict FAIL. */
    #[DatabaseIndex(indexType: DatabaseIndex::TYPE_NONE)]
    public int $casesFailed = 0;

    /** @var int Cases with the verdict ERROR (the case did not finish: an exception, a timeout, no result). */
    #[DatabaseIndex(indexType: DatabaseIndex::TYPE_NONE)]
    public int $casesErrored = 0;

    /** @var int Cases with the verdict NOT_APPLICABLE (the case's agent space cannot serve it; neither pass nor fail). */
    #[DatabaseIndex(indexType: DatabaseIndex::TYPE_NONE)]
    public int $casesNotApplicable = 0;

    /** @var int Cases with the verdict EXPECTED_FAIL (a case marked as failing by design). */
    #[DatabaseIndex(indexType: DatabaseIndex::TYPE_NONE)]
    public int $casesFailedAsExpected = 0;

    /** @var int Cases with the verdict NOT_RUN (the run's cost limit was reached before they started; neither pass nor fail). */
    #[DatabaseIndex(indexType: DatabaseIndex::TYPE_NONE)]
    public int $casesNotRun = 0;

    /**
     * @var float|null The whole cost of the run in USD: agent, decision model, simulated owner, judge and other
     * ({@see $runCosts}); null for a run stored before the column existed.
     */
    #[DatabaseIndex(indexType: DatabaseIndex::TYPE_NONE)]
    public ?float $totalCostInUSD = null;

    /** @var AgentEvalRunCosts|null The run's cost split by who made the calls; null for a run stored before the column existed. */
    #[DatabaseColumn(sqlType: DatabaseColumn::SQL_TYPE_JSON)]
    public ?AgentEvalRunCosts $runCosts = null;

    /** @var string|null The run's options as a small JSON object: models, flavors, suites, arms, and the like. */
    #[DatabaseColumn(sqlType: DatabaseColumn::SQL_TYPE_TEXT)]
    #[DatabaseIndex(indexType: DatabaseIndex::TYPE_NONE)]
    public ?string $runOptionsJson = null;

    /** @var string|null The name of the folder (or file) in the results folder on the host that holds the full traces. */
    #[Length(max: 191)]
    #[DatabaseIndex(indexType: DatabaseIndex::TYPE_NONE)]
    public ?string $logDirectoryName = null;

    /** @var string|null PREPARING, RUNNING, STOPPING, STOPPED, ABORTED or FINISHED; null = FINISHED (a row written before the column, or at the end of a run) */
    #[Choice(choices: self::STATUSES)]
    #[Length(max: 16)]
    public ?string $status = null;

    /** @var string|null Why the run ended: COMPLETED, CAP_REACHED, STOPPED_BY_USER, MAX_DURATION, START_CANCELLED, START_FAILED, PROCESS_LOST or SLOT_RELEASED */
    #[Length(max: 24)]
    #[DatabaseIndex(indexType: DatabaseIndex::TYPE_NONE)]
    public ?string $endReason = null;

    /** @var string|null Where the run was started: ADMIN or CONSOLE */
    #[Length(max: 16)]
    #[DatabaseIndex(indexType: DatabaseIndex::TYPE_NONE)]
    public ?string $origin = null;

    /** @var int|null The account that started the run */
    public ?int $startedByAccountId = null;

    /** @var DateTime|null When a stop was asked for (UTC) */
    #[DatabaseIndex(indexType: DatabaseIndex::TYPE_NONE)]
    public ?DateTime $stopRequestedAt = null;

    /** @var int|null The account that asked for the stop */
    #[DatabaseIndex(indexType: DatabaseIndex::TYPE_NONE)]
    public ?int $stopRequestedByAccountId = null;

    /** @var DateTime|null The last sign of life of the running process (UTC) */
    #[DatabaseIndex(indexType: DatabaseIndex::TYPE_NONE)]
    public ?DateTime $heartbeatAt = null;

    /** @var string|null The run slot held while the run is active (one run per slot: UNIQUE); null once it ended */
    #[Length(max: 64)]
    #[DatabaseIndex(indexType: DatabaseIndex::TYPE_UNIQUE)]
    public ?string $activeRunSlot = null;

    /** @var float|null The run's cost cap in USD; null = none */
    #[DatabaseIndex(indexType: DatabaseIndex::TYPE_NONE)]
    public ?float $maxCostInUSD = null;

    /** @var float|null The estimate the run started with, in USD */
    #[DatabaseIndex(indexType: DatabaseIndex::TYPE_NONE)]
    public ?float $estimatedCostInUSD = null;

    /** @var AgentEvalRunEstimate|null The estimate the run started with (the snapshot its projection compares with) */
    #[DatabaseColumn(sqlType: DatabaseColumn::SQL_TYPE_JSON)]
    public ?AgentEvalRunEstimate $costEstimate = null;

    /** @var AgentEvalRunSelection|null What the run covers */
    #[DatabaseColumn(sqlType: DatabaseColumn::SQL_TYPE_JSON)]
    public ?AgentEvalRunSelection $selection = null;

    /** @var string|null The selection's signature (SHA-256 hex): runs of the same selection share it */
    #[Length(max: 64)]
    public ?string $selectionSignature = null;

    /** @var int Case runs the run planned */
    #[DatabaseIndex(indexType: DatabaseIndex::TYPE_NONE)]
    public int $casesPlanned = 0;

    /** @var int Cases with the verdict SKIPPED (a write case this stage refuses; not counted) */
    #[DatabaseIndex(indexType: DatabaseIndex::TYPE_NONE)]
    public int $casesSkipped = 0;

    /** @var int Cases with the verdict NO_VERDICT (the judge gave none; counted, not passed) */
    #[DatabaseIndex(indexType: DatabaseIndex::TYPE_NONE)]
    public int $casesWithoutVerdict = 0;

    /** @var AgentEvalSuiteRunProgress|null Where the running run stands (written with its heartbeat) */
    #[DatabaseColumn(sqlType: DatabaseColumn::SQL_TYPE_JSON)]
    public ?AgentEvalSuiteRunProgress $progress = null;

    /** @var string|null The stage the run ran on (`APP_STAGE`) */
    #[Length(max: 32)]
    #[DatabaseIndex(indexType: DatabaseIndex::TYPE_NONE)]
    public ?string $stage = null;

    /** @var int|null The run this one follows (the rest of it, or a repeat) */
    #[DatabaseIndex(indexType: DatabaseIndex::TYPE_NONE)]
    public ?int $followUpOfAgentEvalSuiteRunId = null;

    /** @var AgentEvalSuiteCases|null The run's cases. */
    #[LazyLoad(repoType: LazyLoadRepo::DB)]
    public ?AgentEvalSuiteCases $agentEvalSuiteCases;

    /**
     * The record of one finished run, built from the case rows the evaluation commands aggregate: one
     * {@see AgentEvalSuiteCase} per row and the count per verdict. Built as the application's class when it has one
     * at the same path. Pure: nothing is stored here.
     *
     * @param string $command the console command that ran
     * @param string|null $suiteLabel what the run covered
     * @param string|null $host the host name of the machine that ran the run
     * @param DateTime $startedAt when the run started (UTC)
     * @param DateTime $finishedAt when the run ended (UTC)
     * @param AgentEvalStoredRunOptions $runOptions the run's options; `model` / `flavor` are the default of a row without its own
     * @param string|null $logDirectoryName the folder of the traces in the results folder
     * @param AgentEvalCaseRows $caseRows the case rows of the run, in the order they finished
     * @return static
     */
    public static function forFinishedRun(
        string $command,
        ?string $suiteLabel,
        ?string $host,
        DateTime $startedAt,
        DateTime $finishedAt,
        AgentEvalStoredRunOptions $runOptions,
        ?string $logDirectoryName,
        AgentEvalCaseRows $caseRows
    ): static {
        $agentEvalSuiteRun = static::newInstance();
        $agentEvalSuiteRun->applyFinishedRun($command, $suiteLabel, $host, $startedAt, $finishedAt, $runOptions, $logDirectoryName, $caseRows);
        return $agentEvalSuiteRun;
    }

    /**
     * The row of a run that starts now (its live record): the command, label, host, start (UTC), origin and starter,
     * the state (`PREPARING` for a run a worker claims, `RUNNING` for a console run), the run slot it holds (cut to
     * {@see RUN_SLOT_MAX_LENGTH}), the stage, and — when given — the selection with its signature, the cap and the
     * estimate. Built as the application's class when it has one. Pure: nothing is stored here.
     */
    public static function forStartingRun(
        string $command,
        ?string $suiteLabel,
        ?string $host,
        DateTime $startedAt,
        string $origin,
        string $status,
        string $runSlot,
        ?string $stage,
        ?int $startedByAccountId
    ): static {
        $agentEvalSuiteRun = static::newInstance();
        $agentEvalSuiteRun->command = mb_substr($command, 0, static::COMMAND_MAX_LENGTH);
        $agentEvalSuiteRun->suiteLabel = $suiteLabel !== null && $suiteLabel !== '' ? mb_substr($suiteLabel, 0, static::SUITE_LABEL_MAX_LENGTH) : null;
        $agentEvalSuiteRun->host = $host !== null && $host !== '' ? mb_substr($host, 0, static::HOST_MAX_LENGTH) : null;
        $agentEvalSuiteRun->startedAt = $startedAt;
        $agentEvalSuiteRun->origin = $origin;
        $agentEvalSuiteRun->status = $status;
        $agentEvalSuiteRun->activeRunSlot = mb_substr($runSlot !== '' ? $runSlot : static::DEFAULT_RUN_SLOT, 0, static::RUN_SLOT_MAX_LENGTH);
        $agentEvalSuiteRun->stage = $stage !== null && $stage !== '' ? mb_substr($stage, 0, 32) : null;
        $agentEvalSuiteRun->startedByAccountId = $startedByAccountId;
        return $agentEvalSuiteRun;
    }

    /** Sets what the run covers: the selection and its signature, the planned case runs, the cap and the estimate. */
    public function applySelectionCapAndEstimate(?AgentEvalRunSelection $agentEvalRunSelection, ?float $maxCostInUSD, ?AgentEvalRunEstimate $agentEvalRunEstimate, int $casesPlanned): void
    {
        $this->selection = $agentEvalRunSelection;
        $this->selectionSignature = $agentEvalRunSelection?->buildSignature();
        $this->maxCostInUSD = $maxCostInUSD;
        $this->costEstimate = $agentEvalRunEstimate;
        $this->estimatedCostInUSD = $agentEvalRunEstimate !== null ? round($agentEvalRunEstimate->costInUSD, 6) : null;
        $this->casesPlanned = max(0, $casesPlanned);
    }

    /**
     * The run slot of a stage: the stage's name, `default` when it names none (cut to {@see RUN_SLOT_MAX_LENGTH}).
     */
    public static function buildRunSlotOfStage(?string $stage): string
    {
        $trimmedStage = trim((string)$stage);
        return mb_substr($trimmedStage !== '' ? $trimmedStage : static::DEFAULT_RUN_SLOT, 0, static::RUN_SLOT_MAX_LENGTH);
    }

    /**
     * Fills this run from a finished run (see {@see forFinishedRun()}): the header cut to its column lengths, the
     * options as JSON (none stored when empty), one case per row, the count per verdict and the run's whole cost
     * ({@see AgentEvalRunCosts::fromCaseRows()}). A row without its own
     * `model` or `flavor` takes the run's (`runOptions.model` / `runOptions.flavor`).
     *
     * @param string $command
     * @param string|null $suiteLabel
     * @param string|null $host
     * @param DateTime $startedAt
     * @param DateTime $finishedAt
     * @param AgentEvalStoredRunOptions $runOptions
     * @param string|null $logDirectoryName
     * @param AgentEvalCaseRows $caseRows
     * @return void
     */
    public function applyFinishedRun(
        string $command,
        ?string $suiteLabel,
        ?string $host,
        DateTime $startedAt,
        DateTime $finishedAt,
        AgentEvalStoredRunOptions $runOptions,
        ?string $logDirectoryName,
        AgentEvalCaseRows $caseRows
    ): void {
        $this->command = mb_substr($command, 0, static::COMMAND_MAX_LENGTH);
        $this->suiteLabel = $suiteLabel !== null && $suiteLabel !== '' ? mb_substr($suiteLabel, 0, static::SUITE_LABEL_MAX_LENGTH) : null;
        $this->host = $host !== null && $host !== '' ? mb_substr($host, 0, static::HOST_MAX_LENGTH) : null;
        $this->startedAt = $startedAt;
        $this->finishedAt = $finishedAt;
        $this->runOptionsJson = !$runOptions->isEmpty() ? (string)json_encode($runOptions->toArray(), JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE) : null;
        $this->logDirectoryName = $logDirectoryName !== null && $logDirectoryName !== ''
            ? mb_substr($logDirectoryName, 0, static::LOG_DIRECTORY_NAME_MAX_LENGTH)
            : null;
        $runModelName = $runOptions->getModelName();
        $runFlavor = $runOptions->getFlavor();
        $agentEvalSuiteCases = AgentEvalSuiteCases::newInstance();
        foreach ($caseRows->getElements() as $caseRow) {
            $agentEvalSuiteCase = AgentEvalSuiteCase::newInstance();
            $agentEvalSuiteCase->applyEvalCaseRow($caseRow, $runModelName, $runFlavor);
            $this->countCaseVerdict($agentEvalSuiteCase->verdict);
            $agentEvalSuiteCases->add($agentEvalSuiteCase);
        }
        $this->agentEvalSuiteCases = $agentEvalSuiteCases;
        $agentEvalRunCosts = AgentEvalRunCosts::fromCaseRows($caseRows);
        $this->runCosts = $agentEvalRunCosts;
        $this->totalCostInUSD = round($agentEvalRunCosts->getTotalCostUsd(), 6);
    }

    /**
     * Adds one case of the given verdict to the run's counts; a verdict the run does not know counts as FAIL.
     *
     * @param string|null $verdict
     * @return void
     */
    protected function countCaseVerdict(?string $verdict): void
    {
        $this->casesTotal++;
        match ($verdict) {
            AgentEvalSuiteCase::VERDICT_PASS => $this->casesPassed++,
            AgentEvalSuiteCase::VERDICT_ERROR => $this->casesErrored++,
            AgentEvalSuiteCase::VERDICT_NOT_APPLICABLE => $this->casesNotApplicable++,
            AgentEvalSuiteCase::VERDICT_NOT_RUN => $this->casesNotRun++,
            AgentEvalSuiteCase::VERDICT_EXPECTED_FAIL => $this->casesFailedAsExpected++,
            AgentEvalSuiteCase::VERDICT_SKIPPED => $this->casesSkipped++,
            AgentEvalSuiteCase::VERDICT_NO_VERDICT => $this->casesWithoutVerdict++,
            default => $this->casesFailed++,
        };
    }

    /**
     * One page of this run's stored cases, optionally only the given verdicts
     * ({@see AgentEvalSuiteCasesService::findCasesOfSuiteRun()}).
     *
     * @param string[]|null $verdicts
     * @param int $top
     * @param int $skip
     * @return AgentEvalSuiteCases
     */
    public function findCases(?array $verdicts, int $top, int $skip): AgentEvalSuiteCases
    {
        /** @var AgentEvalSuiteCasesService $agentEvalSuiteCasesService */
        $agentEvalSuiteCasesService = DDDService::instance()->getService(AgentEvalSuiteCasesService::class);
        return $agentEvalSuiteCasesService->findCasesOfSuiteRun($this, $verdicts, $top, $skip);
    }

    /**
     * How many of this run's stored cases carry one of the given verdicts (all when null).
     *
     * @param string[]|null $verdicts
     * @return int
     */
    public function countCases(?array $verdicts): int
    {
        /** @var AgentEvalSuiteCasesService $agentEvalSuiteCasesService */
        $agentEvalSuiteCasesService = DDDService::instance()->getService(AgentEvalSuiteCasesService::class);
        return $agentEvalSuiteCasesService->countCasesOfSuiteRun($this, $verdicts);
    }

    /**
     * The run's options decoded ({@see $runOptionsJson}); empty options when none were stored or the column holds no
     * JSON object.
     */
    public function getRunOptions(): AgentEvalStoredRunOptions
    {
        $runOptions = $this->runOptionsJson !== null ? json_decode($this->runOptionsJson, true) : null;
        return AgentEvalStoredRunOptions::fromStoredDocument(is_array($runOptions) ? $runOptions : []);
    }

    /** The cases that counted: every case but the not-applicable ones, the ones not run and the skipped ones. */
    public function getCountedCases(): int
    {
        return $this->casesTotal - $this->casesNotApplicable - $this->casesNotRun - $this->casesSkipped;
    }

    /** The run's state: its status, FINISHED for a row without one. */
    public function getEffectiveStatus(): string
    {
        return $this->status ?? static::STATUS_FINISHED;
    }

    /** Whether the run holds its slot: PREPARING, RUNNING or STOPPING. */
    public function isActive(): bool
    {
        return in_array($this->getEffectiveStatus(), static::ACTIVE_STATUSES, true);
    }

    /** Whether a stop was asked for (a stop moment, or the state STOPPING). */
    public function isStopRequested(): bool
    {
        return $this->stopRequestedAt !== null || $this->status === static::STATUS_STOPPING;
    }

    /** One line: id, command, label, start, duration and the counts per verdict. */
    public function getSummaryLine(): string
    {
        $durationText = $this->startedAt !== null && $this->finishedAt !== null
            ? ' · ' . $this->renderDuration($this->finishedAt->getTimestamp() - $this->startedAt->getTimestamp())
            : '';
        $countParts = [sprintf('%d/%d passed', $this->casesPassed, $this->getCountedCases())];
        foreach ([
            'failed' => $this->casesFailed,
            'errors' => $this->casesErrored,
            'failed as expected' => $this->casesFailedAsExpected,
            'not applicable' => $this->casesNotApplicable,
            'not run' => $this->casesNotRun,
            'skipped' => $this->casesSkipped,
            'without verdict' => $this->casesWithoutVerdict,
        ] as $countName => $count) {
            if ($count > 0) {
                $countParts[] = "$count $countName";
            }
        }
        if ($this->totalCostInUSD !== null && $this->totalCostInUSD > 0.0) {
            $countParts[] = sprintf('total cost $%.2f', $this->totalCostInUSD);
        }
        return sprintf(
            '#%s %s%s%s · started %s UTC%s · %s',
            (string)($this->id ?? '?'),
            (string)$this->command,
            $this->suiteLabel !== null ? ' "' . $this->suiteLabel . '"' : '',
            $this->status !== null && $this->status !== static::STATUS_FINISHED ? ' · ' . $this->status . ($this->endReason !== null ? ' (' . $this->endReason . ')' : '') : '',
            $this->startedAt?->format('Y-m-d H:i') ?? '?',
            $durationText,
            implode(', ', $countParts)
        );
    }

    /** The run's header: the summary line, host, trace folder and the options. */
    public function toLlmMarkdown(): string
    {
        $lines = ['Eval run ' . $this->getSummaryLine()];
        $lines[] = sprintf('Host: %s · %s', $this->host ?? 'unknown', $this->describeTraceFolder());
        if ($this->runOptionsJson !== null) {
            $lines[] = 'Options: ' . $this->runOptionsJson;
        }
        return implode("\n", $lines);
    }

    /**
     * Where the run's traces are, after "Host: <host> · ": the configured results folder
     * ({@see AgentEvalResultFilesService::getConfiguredResultsDirectory()}) and the run's folder in it. An application
     * that names the place otherwise writes its sentence in its same-path subclass.
     *
     * @return string
     */
    protected function describeTraceFolder(): string
    {
        /** @var AgentEvalResultFilesService $agentEvalResultFilesService */
        $agentEvalResultFilesService = DDDService::instance()->getService(AgentEvalResultFilesService::class);
        return sprintf('traces under %s/%s on that host', $agentEvalResultFilesService->getConfiguredResultsDirectory(), $this->logDirectoryName ?? '(not written)');
    }

    /**
     * A duration as "<h> h <mm> min" from an hour on, else "<m> min <ss> s"; a negative one counts as zero.
     *
     * @param int $seconds
     * @return string
     */
    protected function renderDuration(int $seconds): string
    {
        $seconds = max(0, $seconds);
        return $seconds >= 3600
            ? sprintf('%d h %02d min', intdiv($seconds, 3600), intdiv($seconds % 3600, 60))
            : sprintf('%d min %02d s', intdiv($seconds, 60), $seconds % 60);
    }

    public function uniqueKey(): string
    {
        return static::uniqueKeyStatic($this->id ?? spl_object_id($this));
    }
}
