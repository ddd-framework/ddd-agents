<?php

declare(strict_types=1);

namespace DDD\Domain\AI\Services\Eval;

use DateTimeZone;
use DDD\Domain\AI\Entities\Evals\AgentEvalCaseRow;
use DDD\Domain\AI\Entities\Evals\AgentEvalCaseRows;
use DDD\Domain\AI\Entities\Evals\AgentEvalNotApplicableReason;
use DDD\Domain\AI\Entities\Evals\AgentEvalSuiteTask;
use DDD\Domain\AI\Entities\Evals\AgentEvalRunCosts;
use DDD\Domain\AI\Entities\Evals\Runs\AgentEvalRunEnvironment;
use DDD\Domain\AI\Entities\Evals\Runs\AgentEvalRunEstimate;
use DDD\Domain\AI\Exceptions\Evals\AgentEvalRunRefusalTexts;
use DDD\Domain\AI\Entities\Evals\Runs\AgentEvalRunSelectedCaseRun;
use DDD\Domain\AI\Entities\Evals\Runs\AgentEvalRunSelectedCaseRuns;
use DDD\Domain\AI\Entities\Evals\Runs\AgentEvalRunSelection;
use DDD\Domain\AI\Entities\Evals\Runs\AgentEvalSuiteCatalogEntries;
use DDD\Domain\AI\Entities\Evals\Runs\AgentEvalSuiteRunProgress;
use DDD\Domain\AI\Entities\Evals\SuiteRuns\AgentEvalSuiteCases\AgentEvalSuiteCase;
use DDD\Domain\AI\Entities\Evals\SuiteRuns\AgentEvalSuiteRun;
use DDD\Domain\AI\Exceptions\Evals\AgentEvalRunAlreadyRunningException;
use DDD\Domain\AI\Exceptions\Evals\AgentEvalRunStartRefusedException;
use DDD\Domain\AI\MessageHandlers\Evals\AgentEvalSuiteRunMessage;
use DDD\Domain\AI\Repo\DB\Evals\SuiteRuns\AgentEvalSuiteCases\DBAgentEvalSuiteCaseModel;
use DDD\Domain\AI\Repo\DB\Evals\SuiteRuns\DBAgentEvalSuiteRun;
use DDD\Domain\AI\Repo\DB\Evals\SuiteRuns\DBAgentEvalSuiteRunModel;
use DDD\Domain\Base\Repo\DB\Doctrine\DoctrineEntityRegistry;
use DDD\Domain\Base\Repo\DB\Doctrine\EntityManagerFactory;
use DDD\Infrastructure\Base\DateTime\DateTime;
use DDD\Infrastructure\Exceptions\BadRequestException;
use DDD\Infrastructure\Libs\Config;
use DDD\Infrastructure\Services\DDDService;
use DDD\Infrastructure\Services\IssuesLogService;
use DDD\Infrastructure\Services\Service;
use Doctrine\DBAL\ArrayParameterType;
use Doctrine\DBAL\Exception\UniqueConstraintViolationException;
use Psr\Log\LogLevel;
use RuntimeException;
use Symfony\Component\Process\Process;
use Throwable;

/**
 * The life of an eval run as a job: started in the admin, claimed and run by a worker, watched, stopped, and closed —
 * also when its process was lost.
 *
 * START ({@see startRun()}), gates in this order (the access hook is the controller's): the job columns exist
 * (`eval_run_schema_missing`), the usage log is on (`usage_log_off`), a cap is given (`cap_missing`), a fresh estimate
 * of the selection ({@see AgentEvalRunEstimateService}) plans something (`nothing_to_run`, another blocker's code, among
 * them `estimate_above_maximum_cap`), the cap is not above the highest cap allowed
 * ({@see AgentEvalRunEstimateService::getAdminStartMaxCapInUSD()}, `cap_above_maximum`), the cap covers it (`cap_below_estimate`), the estimate the operator confirmed is within
 * `AI.evalSuite.estimateToleranceForConfirmPercent` of it (`estimate_changed`), the slot is free: a strict insert of
 * the row `PREPARING` with `activeRunSlot` = the stage (else `default`); the UNIQUE column refuses a second run
 * ({@see AgentEvalRunAlreadyRunningException}, 409, the running run's id). Then the message
 * ({@see AgentEvalSuiteRunMessage}) is dispatched.
 *
 * WORKER ({@see runClaimedRunInWorker()}): refused outside the CLI (the host did not route the message: START_FAILED),
 * the claim ({@see claimRun()}: PREPARING → RUNNING, once), the suite command `--evalRunId=<id>` as a child process,
 * a SIGTERM of the worker written as a stop request, and after the child: a run it left open is ABORTED /
 * PROCESS_LOST.
 *
 * STOP ({@see requestStop()}): PREPARING → STOPPED / START_CANCELLED (the worker finds nothing to claim); RUNNING →
 * STOPPING with `stopRequestedAt` (the suite command reads it every 2 s and stops as on a stop signal).
 *
 * REAPER ({@see reapStaleRuns()}, lazy: the admin reads, a start, a console run's start): a run not claimed within
 * `AI.evalSuite.startClaimTimeoutSeconds` → ABORTED / START_FAILED; a run whose heartbeat is older than
 * `AI.evalSuite.heartbeatStaleSeconds` → ABORTED / PROCESS_LOST: its running case runs stored as ERROR (charged the
 * default unit each), its queued ones as NOT_RUN, the counts recomputed from the stored cases, the slot freed. By hand:
 * {@see releaseRunSlot()} (`app:agent:eval-run-release-slot`).
 *
 * Override points: {@see buildChildProcessArguments()} (the child's command line), {@see dispatchRunMessage()},
 * {@see buildRunSlot()}, {@see isRunningInCli()}, {@see waitForChildProcess()}.
 */
class AgentEvalSuiteRunJobsService extends Service
{
    /**
     * @var array<string, string> The task kind a single evaluation command evaluates, by command name: the suite of its
     * stored cases (which carry none) is the configured suite of that kind that holds the case
     * ({@see buildFollowUpSelection()}, {@see findSuiteNameOfCaseWithoutSuite()})
     */
    public const array SUITE_TASK_KIND_BY_SINGLE_EVAL_COMMAND = [
        'app:agent:eval-tools' => AgentEvalSuiteTask::KIND_TOOLS_CASE,
        'app:agent:eval-selection' => AgentEvalSuiteTask::KIND_SELECTION_CASE,
        'app:agent:eval-recall' => AgentEvalSuiteTask::KIND_RECALL_CASE,
    ];

    /** @var string Why a follow-up selection names no case run: the run left no case run unrun (REST) */
    public const string FOLLOW_UP_EMPTY_REASON_NOTHING_LEFT = 'nothing_left';

    /** @var string Why a follow-up selection names no case run: the run stored no case run (REPEAT, CASE) */
    public const string FOLLOW_UP_EMPTY_REASON_NO_CASES = 'no_cases';

    /** @var string Why a follow-up selection names no case run: none of its stored case runs can be given a suite and flavor */
    public const string FOLLOW_UP_EMPTY_REASON_CASES_WITHOUT_SUITE = 'cases_without_suite';

    /** @var array<string, string> The sentence of each reason a follow-up selection is empty, by reason code */
    public const array FOLLOW_UP_EMPTY_REASON_TEXTS = [
        self::FOLLOW_UP_EMPTY_REASON_NOTHING_LEFT => AgentEvalRunRefusalTexts::FOLLOW_UP_NOTHING_LEFT_MESSAGE,
        self::FOLLOW_UP_EMPTY_REASON_NO_CASES => AgentEvalRunRefusalTexts::FOLLOW_UP_NO_CASES_MESSAGE,
        self::FOLLOW_UP_EMPTY_REASON_CASES_WITHOUT_SUITE => AgentEvalRunRefusalTexts::FOLLOW_UP_CASES_WITHOUT_SUITE_MESSAGE,
    ];

    /** @var string The setting of the seconds a started run may wait for its worker */
    public const string START_CLAIM_TIMEOUT_SETTING = 'AI.evalSuite.startClaimTimeoutSeconds';

    /** @var int The claim timeout when the setting names none */
    public const int DEFAULT_START_CLAIM_TIMEOUT_SECONDS = 120;

    /** @var string The setting of the seconds after which a run without heartbeat is lost */
    public const string HEARTBEAT_STALE_SETTING = 'AI.evalSuite.heartbeatStaleSeconds';

    /** @var int The heartbeat age of a lost run when the setting names none */
    public const int DEFAULT_HEARTBEAT_STALE_SECONDS = 300;

    /** @var string The setting of the share by which a confirmed estimate may differ from the fresh one, in percent */
    public const string ESTIMATE_TOLERANCE_SETTING = 'AI.evalSuite.estimateToleranceForConfirmPercent';

    /** @var float The tolerance when the setting names none */
    public const float DEFAULT_ESTIMATE_TOLERANCE_PERCENT = 5.0;

    /** @var string The setting whether a console run takes the run slot (and ends at once when it is taken) */
    public const string CONSOLE_HONOURS_RUN_LOCK_SETTING = 'AI.evalSuite.consoleHonoursRunLock';

    /** @var string The command an admin-started run runs */
    public const string SUITE_COMMAND = 'app:agent:eval-suite';

    /** @var string The option of the suite command that names the run row */
    public const string EVAL_RUN_ID_OPTION = 'evalRunId';

    /** @var string A follow-up of what a run did not run (its NOT_RUN cases) */
    public const string FOLLOW_UP_KIND_REST = 'REST';

    /** @var string A follow-up that repeats a run's selection */
    public const string FOLLOW_UP_KIND_REPEAT = 'REPEAT';

    public const array FOLLOW_UP_KINDS = [self::FOLLOW_UP_KIND_REST, self::FOLLOW_UP_KIND_REPEAT];

    /** @var int Seconds between two looks at the child process of a run */
    public const int CHILD_POLL_SECONDS = 1;

    /** @var string The finding of a case run that was running when its process was lost */
    public const string PROCESS_LOST_CASE_ERROR = 'the run process was lost while the case ran (no heartbeat): its result is unknown, its cost charged';

    /** @var string The detail of the NOT_RUN rows of a lost run */
    public const string PROCESS_LOST_NOT_RUN_DETAIL = 'the run process was lost before the case started';

    /** @var bool Whether the worker's process received SIGTERM while it waited for the child */
    protected bool $workerStopSignalReceived = false;

    /** @var bool Whether a SIGTERM of the wait still has to be written as a stop request */
    protected bool $workerStopRequestPending = false;

    // ------------------------------------------------------------------ start

    /**
     * Starts a run in the admin (see the class for the gates) and dispatches its message.
     *
     * @param AgentEvalRunSelection $agentEvalRunSelection what to run
     * @param float|null $maxCostInUSD the cap the operator chose
     * @param float|null $confirmedEstimatedCostInUSD the estimate the operator saw and confirmed
     * @param int|null $startedByAccountId the operator
     * @param int|null $followUpOfAgentEvalSuiteRunId the run this one follows
     * @return AgentEvalSuiteRun the run row (PREPARING; ABORTED / START_FAILED when the message ran in this process)
     * @throws AgentEvalRunStartRefusedException 422 with its refusal code
     * @throws AgentEvalRunAlreadyRunningException 409
     */
    public function startRun(
        AgentEvalRunSelection $agentEvalRunSelection,
        ?float $maxCostInUSD,
        ?float $confirmedEstimatedCostInUSD,
        ?int $startedByAccountId,
        ?int $followUpOfAgentEvalSuiteRunId = null
    ): AgentEvalSuiteRun {
        if (!$this->areJobColumnsAvailable()) {
            throw AgentEvalRunStartRefusedException::withCode(AgentEvalRunStartRefusedException::CODE_SCHEMA_MISSING, AgentEvalRunRefusalTexts::SCHEMA_MISSING_MESSAGE);
        }
        if (!$this->isUsageLogEnabled()) {
            throw AgentEvalRunStartRefusedException::withCode(AgentEvalRunStartRefusedException::CODE_USAGE_LOG_OFF, AgentEvalRunRefusalTexts::USAGE_LOG_OFF_MESSAGE);
        }
        if ($maxCostInUSD === null || $maxCostInUSD <= 0.0) {
            throw AgentEvalRunStartRefusedException::withCode(AgentEvalRunStartRefusedException::CODE_CAP_MISSING, AgentEvalRunRefusalTexts::CAP_MISSING_MESSAGE);
        }
        $agentEvalRunEstimate = $this->getEstimateService()->estimateSelection($agentEvalRunSelection);
        $firstBlocker = $agentEvalRunEstimate->blockers->first();
        if ($firstBlocker !== null) {
            throw AgentEvalRunStartRefusedException::withCode($firstBlocker->code, $firstBlocker->message, $agentEvalRunEstimate);
        }
        if ($agentEvalRunEstimate->maxCapInUSD !== null && $maxCostInUSD > $agentEvalRunEstimate->maxCapInUSD + AgentEvalRunEstimateService::CAP_EPSILON_IN_USD) {
            throw AgentEvalRunStartRefusedException::withCode(AgentEvalRunStartRefusedException::CODE_CAP_ABOVE_MAXIMUM, AgentEvalRunRefusalTexts::CAP_ABOVE_MAXIMUM_MESSAGE, $agentEvalRunEstimate);
        }
        if ($maxCostInUSD < $agentEvalRunEstimate->getCostToCoverInUSD()) {
            throw AgentEvalRunStartRefusedException::withCode(AgentEvalRunStartRefusedException::CODE_CAP_BELOW_ESTIMATE, AgentEvalRunRefusalTexts::CAP_BELOW_ESTIMATE_MESSAGE, $agentEvalRunEstimate);
        }
        if ($confirmedEstimatedCostInUSD === null || !$agentEvalRunEstimate->isConfirmedBy($confirmedEstimatedCostInUSD, $this->getEstimateTolerancePercent())) {
            throw AgentEvalRunStartRefusedException::withCode(AgentEvalRunStartRefusedException::CODE_ESTIMATE_CHANGED, AgentEvalRunRefusalTexts::ESTIMATE_CHANGED_MESSAGE, $agentEvalRunEstimate);
        }
        $this->reapStaleRuns();
        $agentEvalSuiteRun = AgentEvalSuiteRun::forStartingRun(
            static::SUITE_COMMAND,
            null,
            null,
            $this->buildUtcNow(),
            AgentEvalSuiteRun::ORIGIN_ADMIN,
            AgentEvalSuiteRun::STATUS_PREPARING,
            $this->buildRunSlot(),
            Config::getStage(),
            $startedByAccountId
        );
        $agentEvalSuiteRun->applySelectionCapAndEstimate($agentEvalRunSelection, $maxCostInUSD, $agentEvalRunEstimate, $agentEvalRunEstimate->plannedCaseRuns);
        $agentEvalSuiteRun->followUpOfAgentEvalSuiteRunId = $followUpOfAgentEvalSuiteRunId;
        $agentEvalSuiteRun = $this->openRunOrRefuseForTakenSlot($agentEvalSuiteRun);
        try {
            $this->dispatchRunMessage($agentEvalSuiteRun);
        } catch (Throwable $dispatchFailure) {
            $this->logRunIssue($dispatchFailure, (int)$agentEvalSuiteRun->id, 'dispatch');
            $this->abortRun((int)$agentEvalSuiteRun->id, AgentEvalSuiteRun::END_REASON_START_FAILED, [AgentEvalSuiteRun::STATUS_PREPARING]);
        }
        return $this->findRun((int)$agentEvalSuiteRun->id) ?? $agentEvalSuiteRun;
    }

    /**
     * Opens the live row of a console run: `RUNNING`, origin CONSOLE, the slot of the stage (unless `$takesRunSlot` is
     * false), the cap and — when the console planned through a selection — the selection and the estimate.
     *
     * @throws AgentEvalRunAlreadyRunningException when the slot is taken (the console ends at once)
     */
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
        $this->reapStaleRuns();
        $agentEvalSuiteRun = AgentEvalSuiteRun::forStartingRun(
            $command,
            $suiteLabel,
            gethostname() ?: null,
            $this->buildUtcNow(),
            AgentEvalSuiteRun::ORIGIN_CONSOLE,
            AgentEvalSuiteRun::STATUS_RUNNING,
            $this->buildRunSlot(),
            Config::getStage(),
            $startedByAccountId
        );
        if (!$takesRunSlot) {
            $agentEvalSuiteRun->activeRunSlot = null;
        }
        $agentEvalSuiteRun->applySelectionCapAndEstimate($agentEvalRunSelection, $maxCostInUSD, $agentEvalRunEstimate, $casesPlanned);
        $agentEvalSuiteRun->heartbeatAt = $this->buildUtcNow();
        return $this->openRunOrRefuseForTakenSlot($agentEvalSuiteRun);
    }

    /**
     * Inserts the row (strict); a taken slot is refused with the running run.
     *
     * @throws AgentEvalRunAlreadyRunningException
     */
    protected function openRunOrRefuseForTakenSlot(AgentEvalSuiteRun $agentEvalSuiteRun): AgentEvalSuiteRun
    {
        try {
            return $this->getSuiteRunsService()->openSuiteRun($agentEvalSuiteRun);
        } catch (UniqueConstraintViolationException) {
            throw AgentEvalRunAlreadyRunningException::forRunningRun($this->findRunHoldingSlot((string)$agentEvalSuiteRun->activeRunSlot));
        }
    }

    /** Override point: dispatches the message of a started run (a host that does not route it runs it here). */
    protected function dispatchRunMessage(AgentEvalSuiteRun $agentEvalSuiteRun): void
    {
        (new AgentEvalSuiteRunMessage((int)$agentEvalSuiteRun->id))->dispatch();
    }

    /** Override point: the run slot of this stage (one run at a time per slot): the stage's name, else `default`. */
    protected function buildRunSlot(): string
    {
        return AgentEvalSuiteRun::buildRunSlotOfStage(Config::getStage());
    }

    // ------------------------------------------------------------------ worker

    /**
     * The worker's part of an admin-started run: refused outside the CLI (START_FAILED), claimed (a run another
     * delivery claimed, or a cancelled one, is left alone), the suite command for it as a child process until it ends;
     * a SIGTERM of the worker meanwhile is written as a stop request (the child stops gracefully and closes the run as
     * STOPPED); a run the child left open is ended ABORTED / PROCESS_LOST.
     */
    public function runClaimedRunInWorker(int $agentEvalSuiteRunId): void
    {
        if (!$this->isRunningInCli()) {
            $this->logRunIssue(new RuntimeException('The eval run message ran outside a worker: route ' . AgentEvalSuiteRunMessage::class . ' to the transport ' . AgentEvalSuiteRunMessage::TRANSPORT), $agentEvalSuiteRunId, 'not routed');
            $this->abortRun($agentEvalSuiteRunId, AgentEvalSuiteRun::END_REASON_START_FAILED, [AgentEvalSuiteRun::STATUS_PREPARING]);
            return;
        }
        if (!$this->claimRun($agentEvalSuiteRunId)) {
            return;
        }
        $childExitCode = null;
        try {
            $childExitCode = $this->waitForChildProcess($agentEvalSuiteRunId);
        } catch (Throwable $childFailure) {
            $this->logRunIssue($childFailure, $agentEvalSuiteRunId, 'child process');
        }
        $agentEvalSuiteRun = $this->findRun($agentEvalSuiteRunId);
        if ($agentEvalSuiteRun !== null && $agentEvalSuiteRun->isActive()) {
            $this->logRunIssue(new RuntimeException('The suite command of the eval run ended without closing it (exit code ' . ($childExitCode ?? 'unknown') . ')'), $agentEvalSuiteRunId, 'process lost');
            $this->closeLostRun($agentEvalSuiteRun, AgentEvalSuiteRun::END_REASON_PROCESS_LOST);
        }
    }

    /**
     * Override point: starts the suite command for the run and waits for it, writing a stop request when the worker
     * receives SIGTERM (the previous signal handler is called afterwards, so the worker still stops after this
     * message). Returns the child's exit code.
     */
    protected function waitForChildProcess(int $agentEvalSuiteRunId): ?int
    {
        $process = new Process($this->buildChildProcessArguments($agentEvalSuiteRunId), DDDService::instance()->getRootDir());
        $process->setTimeout(null);
        // the suite command writes its own files and row; its console output of hours is not kept in this process
        $process->disableOutput();
        $this->workerStopSignalReceived = false;
        $this->workerStopRequestPending = false;
        $previousSignalHandler = $this->installWorkerStopSignalHandler();
        try {
            $process->start();
            while ($process->isRunning()) {
                if (function_exists('pcntl_signal_dispatch')) {
                    pcntl_signal_dispatch();
                }
                if ($this->takeWorkerStopRequest()) {
                    $agentEvalSuiteRun = $this->findRun($agentEvalSuiteRunId);
                    if ($agentEvalSuiteRun !== null) {
                        $this->requestStop($agentEvalSuiteRun, null);
                    }
                }
                sleep(static::CHILD_POLL_SECONDS);
            }
        } finally {
            $this->restoreWorkerStopSignalHandler($previousSignalHandler);
        }
        return $process->getExitCode();
    }

    /**
     * The child's command line: the evaluation PHP binary and memory limit, the console, the suite command with
     * `--evalRunId=<id>`, `--yes` and `--no-interaction`. Override point: a host adds its own options (e.g. the scope
     * options of its cases).
     *
     * @return string[]
     */
    protected function buildChildProcessArguments(int $agentEvalSuiteRunId): array
    {
        return [
            'php',
            '-d',
            'memory_limit=2G',
            DDDService::instance()->getRootDir() . '/bin/console',
            static::SUITE_COMMAND,
            '--' . static::EVAL_RUN_ID_OPTION . '=' . $agentEvalSuiteRunId,
            '--yes',
            '--no-interaction',
        ];
    }

    /** Catches SIGTERM for the wait; returns the handler that was installed before (null without pcntl). */
    protected function installWorkerStopSignalHandler(): mixed
    {
        if (!function_exists('pcntl_signal') || !defined('SIGTERM')) {
            return null;
        }
        $previousSignalHandler = pcntl_signal_get_handler(SIGTERM);
        pcntl_signal(SIGTERM, [$this, 'onWorkerStopSignal']);
        return $previousSignalHandler;
    }

    /** Puts the previous SIGTERM handler back and hands it a SIGTERM that arrived during the wait. */
    protected function restoreWorkerStopSignalHandler(mixed $previousSignalHandler): void
    {
        if (!function_exists('pcntl_signal') || !defined('SIGTERM')) {
            return;
        }
        pcntl_signal(SIGTERM, $previousSignalHandler ?? SIG_DFL);
        if ($this->workerStopSignalReceived && is_callable($previousSignalHandler)) {
            $previousSignalHandler(SIGTERM);
        }
    }

    /** Whether a SIGTERM of the wait still has to be written as a stop request (answered once). */
    protected function takeWorkerStopRequest(): bool
    {
        $workerStopRequestPending = $this->workerStopRequestPending;
        $this->workerStopRequestPending = false;
        return $workerStopRequestPending;
    }

    /** The SIGTERM handler of the wait: noted, acted on in the wait loop. */
    public function onWorkerStopSignal(int $signal): void
    {
        $this->workerStopSignalReceived = true;
        $this->workerStopRequestPending = true;
    }

    /** Override point: whether this process is a CLI process (a worker), not a web request. */
    protected function isRunningInCli(): bool
    {
        return PHP_SAPI === 'cli' || PHP_SAPI === 'phpdbg';
    }

    /**
     * Claims a PREPARING run for this worker: RUNNING with a first heartbeat, once (compare-and-set); false when the
     * run is no longer PREPARING (claimed by another delivery, cancelled, reaped).
     */
    public function claimRun(int $agentEvalSuiteRunId): bool
    {
        $claimedRows = $this->executeRunUpdate(
            'SET `status` = :runningStatus, `heartbeatAt` = :now, `updated` = :now WHERE `id` = :runId AND `status` = :preparingStatus',
            ['runningStatus' => AgentEvalSuiteRun::STATUS_RUNNING, 'preparingStatus' => AgentEvalSuiteRun::STATUS_PREPARING, 'runId' => $agentEvalSuiteRunId]
        );
        return $claimedRows === 1;
    }

    // ------------------------------------------------------------------ stop

    /**
     * Asks a run to stop: PREPARING → STOPPED / START_CANCELLED (the slot freed, the worker finds nothing to claim);
     * RUNNING → STOPPING with the moment and the account; a run already stopping or ended stays as it is.
     *
     * @return AgentEvalSuiteRun the run as stored afterwards
     */
    public function requestStop(AgentEvalSuiteRun $agentEvalSuiteRun, ?int $stopRequestedByAccountId): AgentEvalSuiteRun
    {
        $agentEvalSuiteRunId = (int)$agentEvalSuiteRun->id;
        $cancelledRows = $this->executeRunUpdate(
            'SET `status` = :stoppedStatus, `endReason` = :endReason, `stopRequestedAt` = :now, `stopRequestedByAccountId` = :accountId,'
            . ' `finishedAt` = :now, `activeRunSlot` = NULL, `updated` = :now WHERE `id` = :runId AND `status` = :preparingStatus',
            [
                'stoppedStatus' => AgentEvalSuiteRun::STATUS_STOPPED,
                'endReason' => AgentEvalSuiteRun::END_REASON_START_CANCELLED,
                'accountId' => $stopRequestedByAccountId,
                'runId' => $agentEvalSuiteRunId,
                'preparingStatus' => AgentEvalSuiteRun::STATUS_PREPARING,
            ]
        );
        if ($cancelledRows === 0) {
            $this->executeRunUpdate(
                'SET `status` = :stoppingStatus, `stopRequestedAt` = :now, `stopRequestedByAccountId` = :accountId, `updated` = :now'
                . ' WHERE `id` = :runId AND `status` = :runningStatus',
                [
                    'stoppingStatus' => AgentEvalSuiteRun::STATUS_STOPPING,
                    'accountId' => $stopRequestedByAccountId,
                    'runId' => $agentEvalSuiteRunId,
                    'runningStatus' => AgentEvalSuiteRun::STATUS_RUNNING,
                ]
            );
        }
        return $this->findRun($agentEvalSuiteRunId) ?? $agentEvalSuiteRun;
    }

    /** Whether a stop was asked for the run (its stop moment, or a state that is no longer RUNNING / PREPARING). */
    public function isStopRequested(int $agentEvalSuiteRunId): bool
    {
        $runRow = EntityManagerFactory::getInstance()->getConnection()->fetchAssociative(
            'SELECT `r`.`status`, `r`.`stopRequestedAt` FROM `' . DBAgentEvalSuiteRunModel::getTableName() . '` `r` WHERE `r`.`id` = :runId',
            ['runId' => $agentEvalSuiteRunId]
        );
        if (!is_array($runRow)) {
            return true;
        }
        return $runRow['stopRequestedAt'] !== null
            || !in_array($runRow['status'], [AgentEvalSuiteRun::STATUS_RUNNING, AgentEvalSuiteRun::STATUS_PREPARING], true);
    }

    // ------------------------------------------------------------------ heartbeat and close

    /** Writes the heartbeat (now) and the progress of a running run: one partial write of the two columns. */
    public function writeHeartbeatAndProgress(AgentEvalSuiteRun $agentEvalSuiteRun, AgentEvalSuiteRunProgress $agentEvalSuiteRunProgress): void
    {
        $agentEvalSuiteRun->heartbeatAt = $this->buildUtcNow();
        $agentEvalSuiteRun->progress = $agentEvalSuiteRunProgress;
        $this->getSuiteRunsService()->writeColumnsOfRun($agentEvalSuiteRun, 'heartbeatAt', 'progress');
    }

    /**
     * Ends a run without its process: the state ABORTED (or `$status`), the reason, finished now, the slot freed —
     * only while it is in one of `$fromStatuses` (compare-and-set).
     *
     * @param string[] $fromStatuses
     * @return bool whether this call ended it
     */
    public function abortRun(int $agentEvalSuiteRunId, string $endReason, array $fromStatuses = AgentEvalSuiteRun::ACTIVE_STATUSES, string $status = AgentEvalSuiteRun::STATUS_ABORTED): bool
    {
        $abortedRows = $this->executeRunUpdate(
            'SET `status` = :endStatus, `endReason` = :endReason, `finishedAt` = :now, `activeRunSlot` = NULL, `updated` = :now'
            . ' WHERE `id` = :runId AND `status` IN (:fromStatuses)',
            ['endStatus' => $status, 'endReason' => $endReason, 'runId' => $agentEvalSuiteRunId, 'fromStatuses' => array_values($fromStatuses)],
            ['fromStatuses' => ArrayParameterType::STRING]
        );
        return $abortedRows === 1;
    }

    /**
     * Ends a run whose process is gone: claimed by {@see abortRun()} (so two reapers never both write), then its running
     * case runs stored as ERROR (charged the default unit each) and its queued ones as NOT_RUN (from its last progress,
     * read again after the close: a process still alive wrote its rows together with that progress and writes nothing
     * once the row is closed, so no case run gets a second row), the counts recomputed from every stored case, the
     * cost: the last progress's plus the charges.
     *
     * @return bool whether this call ended it
     */
    public function closeLostRun(AgentEvalSuiteRun $agentEvalSuiteRun, string $endReason): bool
    {
        $agentEvalSuiteRunId = (int)$agentEvalSuiteRun->id;
        if (!$this->abortRun($agentEvalSuiteRunId, $endReason)) {
            return false;
        }
        $agentEvalSuiteRunProgress = $this->findRun($agentEvalSuiteRunId)?->progress ?? $agentEvalSuiteRun->progress;
        $defaultCaseRunCostInUSD = $this->getEstimateService()->getDefaultCaseRunCostInUSD();
        $lostRows = AgentEvalCaseRows::newInstance();
        $runCosts = $agentEvalSuiteRunProgress?->runCosts !== null ? clone $agentEvalSuiteRunProgress->runCosts : AgentEvalRunCosts::newInstance();
        foreach ($agentEvalSuiteRunProgress?->runningCaseRuns->getElements() ?? [] as $runningCaseRun) {
            $lostRow = AgentEvalCaseRow::buildFailedWithError($this->buildRowFieldsOfCaseRun($runningCaseRun), static::PROCESS_LOST_CASE_ERROR);
            $lostRows->add($lostRow);
            $runCosts->chargedCostUsd += $defaultCaseRunCostInUSD;
            $runCosts->chargedCases++;
        }
        $notRunReason = AgentEvalNotApplicableReason::buildRunStoppedReason(static::PROCESS_LOST_NOT_RUN_DETAIL);
        foreach ($agentEvalSuiteRunProgress?->queuedCaseRuns->getElements() ?? [] as $queuedCaseRun) {
            $notRunRow = AgentEvalCaseRow::buildNotApplicable($this->buildRowFieldsOfCaseRun($queuedCaseRun), $notRunReason);
            $lostRows->add($notRunRow);
        }
        $agentEvalSuiteRunsService = $this->getSuiteRunsService();
        $agentEvalSuiteRunsService->appendCases($agentEvalSuiteRun, $lostRows);
        try {
            $this->applyStoredCaseCounts($agentEvalSuiteRun);
            $agentEvalSuiteRun->runCosts = $runCosts;
            $agentEvalSuiteRun->totalCostInUSD = round($runCosts->getTotalCostUsd(), 6);
            $agentEvalSuiteRunsService->writeColumnsOfRun(
                $agentEvalSuiteRun,
                'casesTotal', 'casesPassed', 'casesFailed', 'casesErrored', 'casesNotApplicable', 'casesFailedAsExpected', 'casesNotRun',
                'casesSkipped', 'casesWithoutVerdict', 'runCosts', 'totalCostInUSD'
            );
        } catch (Throwable $countFailure) {
            $this->logRunIssue($countFailure, $agentEvalSuiteRunId, 'counts of a lost run');
        }
        return true;
    }

    /** The identifying row fields of a case run (`case`, `suite`, `model`, `flavor`). */
    protected function buildRowFieldsOfCaseRun(AgentEvalRunSelectedCaseRun $agentEvalRunSelectedCaseRun): array
    {
        return [
            'case' => $agentEvalRunSelectedCaseRun->caseId,
            'suite' => $agentEvalRunSelectedCaseRun->suite,
            'model' => $agentEvalRunSelectedCaseRun->modelName,
            'flavor' => $agentEvalRunSelectedCaseRun->flavor,
        ];
    }

    /** Sets the run's counts per verdict from its stored cases. */
    protected function applyStoredCaseCounts(AgentEvalSuiteRun $agentEvalSuiteRun): void
    {
        $countRows = EntityManagerFactory::getInstance()->getConnection()->fetchAllAssociative(
            'SELECT `c`.`verdict`, COUNT(*) AS `caseCount` FROM `' . DBAgentEvalSuiteCaseModel::getTableName() . '` `c`'
            . ' WHERE `c`.`agentEvalSuiteRunId` = :runId GROUP BY `c`.`verdict`',
            ['runId' => (int)$agentEvalSuiteRun->id]
        );
        $countByVerdict = [];
        foreach ($countRows as $countRow) {
            $countByVerdict[(string)$countRow['verdict']] = (int)$countRow['caseCount'];
        }
        $agentEvalSuiteRun->casesPassed = $countByVerdict[AgentEvalSuiteCase::VERDICT_PASS] ?? 0;
        $agentEvalSuiteRun->casesErrored = $countByVerdict[AgentEvalSuiteCase::VERDICT_ERROR] ?? 0;
        $agentEvalSuiteRun->casesNotApplicable = $countByVerdict[AgentEvalSuiteCase::VERDICT_NOT_APPLICABLE] ?? 0;
        $agentEvalSuiteRun->casesFailedAsExpected = $countByVerdict[AgentEvalSuiteCase::VERDICT_EXPECTED_FAIL] ?? 0;
        $agentEvalSuiteRun->casesNotRun = $countByVerdict[AgentEvalSuiteCase::VERDICT_NOT_RUN] ?? 0;
        $agentEvalSuiteRun->casesSkipped = $countByVerdict[AgentEvalSuiteCase::VERDICT_SKIPPED] ?? 0;
        $agentEvalSuiteRun->casesWithoutVerdict = $countByVerdict[AgentEvalSuiteCase::VERDICT_NO_VERDICT] ?? 0;
        $agentEvalSuiteRun->casesTotal = array_sum($countByVerdict);
        $agentEvalSuiteRun->casesFailed = $agentEvalSuiteRun->casesTotal - $agentEvalSuiteRun->casesPassed - $agentEvalSuiteRun->casesErrored
            - $agentEvalSuiteRun->casesNotApplicable - $agentEvalSuiteRun->casesFailedAsExpected - $agentEvalSuiteRun->casesNotRun
            - $agentEvalSuiteRun->casesSkipped - $agentEvalSuiteRun->casesWithoutVerdict;
    }

    // ------------------------------------------------------------------ reaper

    /**
     * Ends the runs that can no longer end on their own (see the class): PREPARING runs not claimed within the claim
     * timeout (START_FAILED), RUNNING / STOPPING runs whose heartbeat (else start) is older than the stale age
     * (PROCESS_LOST). Never throws (a failing reap is logged): the reads that call it go on.
     *
     * @return int how many runs it ended
     */
    public function reapStaleRuns(): int
    {
        if (!$this->areJobColumnsAvailable()) {
            return 0;
        }
        $reapedRuns = 0;
        try {
            $nowTimestamp = time();
            $connection = EntityManagerFactory::getInstance()->getConnection();
            $tableName = DBAgentEvalSuiteRunModel::getTableName();
            $unclaimedRunIds = $connection->fetchFirstColumn(
                'SELECT `r`.`id` FROM `' . $tableName . '` `r` WHERE `r`.`status` = :preparingStatus AND `r`.`startedAt` < :claimDeadline',
                ['preparingStatus' => AgentEvalSuiteRun::STATUS_PREPARING, 'claimDeadline' => $this->formatUtc($nowTimestamp - $this->getStartClaimTimeoutSeconds())]
            );
            foreach ($unclaimedRunIds as $unclaimedRunId) {
                $reapedRuns += $this->abortRun((int)$unclaimedRunId, AgentEvalSuiteRun::END_REASON_START_FAILED, [AgentEvalSuiteRun::STATUS_PREPARING]) ? 1 : 0;
            }
            $staleRunIds = $connection->fetchFirstColumn(
                'SELECT `r`.`id` FROM `' . $tableName . '` `r` WHERE `r`.`status` IN (:runningStatuses)'
                . ' AND COALESCE(`r`.`heartbeatAt`, `r`.`startedAt`) < :heartbeatDeadline',
                [
                    'runningStatuses' => [AgentEvalSuiteRun::STATUS_RUNNING, AgentEvalSuiteRun::STATUS_STOPPING],
                    'heartbeatDeadline' => $this->formatUtc($nowTimestamp - $this->getHeartbeatStaleSeconds()),
                ],
                ['runningStatuses' => ArrayParameterType::STRING]
            );
            foreach ($staleRunIds as $staleRunId) {
                $staleRun = $this->findRun((int)$staleRunId);
                if ($staleRun !== null && $this->closeLostRun($staleRun, AgentEvalSuiteRun::END_REASON_PROCESS_LOST)) {
                    $reapedRuns++;
                }
            }
        } catch (Throwable $reapFailure) {
            $this->logRunIssue($reapFailure, 0, 'reaper');
        }
        return $reapedRuns;
    }

    /**
     * Frees the slot of a run by hand (`app:agent:eval-run-release-slot`): the run is ended ABORTED / SLOT_RELEASED as a
     * lost run (its running and queued case runs stored). Refused for a run whose heartbeat is younger than the stale
     * age unless `$force` (it may still run: then its process goes on without a slot and closes its row as it ends).
     * Logged to the issues log (warning) with the operator's account.
     *
     * @return AgentEvalSuiteRun the run as stored afterwards
     * @throws BadRequestException for a run that holds no slot, or whose heartbeat is fresh without `$force`
     */
    public function releaseRunSlot(AgentEvalSuiteRun $agentEvalSuiteRun, bool $force, ?int $releasedByAccountId): AgentEvalSuiteRun
    {
        if (!$agentEvalSuiteRun->isActive()) {
            throw new BadRequestException(sprintf('Eval run %d holds no run slot: it is %s.', (int)$agentEvalSuiteRun->id, $agentEvalSuiteRun->getEffectiveStatus()));
        }
        $heartbeatTimestamp = ($agentEvalSuiteRun->heartbeatAt ?? $agentEvalSuiteRun->startedAt)?->getTimestamp() ?? 0;
        $heartbeatAgeSeconds = time() - $heartbeatTimestamp;
        if (!$force && $heartbeatAgeSeconds < $this->getHeartbeatStaleSeconds()) {
            throw new BadRequestException(sprintf(
                'Eval run %d had a heartbeat %d seconds ago and may still run: pass the force option to release its slot anyway.',
                (int)$agentEvalSuiteRun->id,
                $heartbeatAgeSeconds
            ));
        }
        $this->closeLostRun($agentEvalSuiteRun, AgentEvalSuiteRun::END_REASON_SLOT_RELEASED);
        $this->logRunIssue(
            new RuntimeException(sprintf(
                'The run slot of eval run %d was released by hand (account %s, heartbeat %d s ago%s)',
                (int)$agentEvalSuiteRun->id,
                $releasedByAccountId !== null ? (string)$releasedByAccountId : 'none',
                $heartbeatAgeSeconds,
                $force ? ', forced' : ''
            )),
            (int)$agentEvalSuiteRun->id,
            'slot released',
            LogLevel::WARNING
        );
        return $this->findRun((int)$agentEvalSuiteRun->id) ?? $agentEvalSuiteRun;
    }

    // ------------------------------------------------------------------ reads

    /** A run read fresh from the database (rights lifted: the jobs service is the system); null when there is none. */
    public function findRun(int $agentEvalSuiteRunId): ?AgentEvalSuiteRun
    {
        DoctrineEntityRegistry::getInstance()->forgetEntity(DBAgentEvalSuiteRun::class, $agentEvalSuiteRunId);
        DDDService::instance()->deactivateEntityRightsRestrictions();
        try {
            $agentEvalSuiteRun = $this->getSuiteRunsService()->find($agentEvalSuiteRunId, false);
        } finally {
            DDDService::instance()->restoreEntityRightsRestrictionsStateSnapshot();
        }
        return $agentEvalSuiteRun instanceof AgentEvalSuiteRun ? $agentEvalSuiteRun : null;
    }

    /** The run that holds a slot now; null when the slot is free. */
    public function findRunHoldingSlot(string $runSlot): ?AgentEvalSuiteRun
    {
        $runId = EntityManagerFactory::getInstance()->getConnection()->fetchOne(
            'SELECT `r`.`id` FROM `' . DBAgentEvalSuiteRunModel::getTableName() . '` `r` WHERE `r`.`activeRunSlot` = :runSlot',
            ['runSlot' => $runSlot]
        );
        return is_numeric($runId) ? $this->findRun((int)$runId) : null;
    }

    /** The run active on this stage's slot now, after the reaper; null when none runs (or the job columns are missing). */
    public function findActiveRun(): ?AgentEvalSuiteRun
    {
        if (!$this->areJobColumnsAvailable()) {
            return null;
        }
        $this->reapStaleRuns();
        return $this->findRunHoldingSlot($this->buildRunSlot());
    }

    // ------------------------------------------------------------------ follow-ups

    /**
     * The selection of a follow-up of a run: REST — exactly the case runs the run did not run (its NOT_RUN cases); REPEAT
     * — the run's own selection (a console run without one: its stored cases' case runs). A stored case without its
     * suite or flavor (a run of a single evaluation command such as `app:agent:eval-tools`, whose rows carry no `suite`)
     * takes the run's ({@see findSuiteNameOfRunForCasesWithoutSuite()}, {@see findFlavorOfRunForCasesWithoutFlavor()});
     * when the run names no single suite, the suite is decided per case ({@see findSuiteNameOfCaseWithoutSuite()}).
     * A selection that names no case run says why with {@see findFollowUpEmptyReasonCode()}.
     *
     * @throws BadRequestException for another kind
     */
    public function buildFollowUpSelection(AgentEvalSuiteRun $agentEvalSuiteRun, string $kind): AgentEvalRunSelection
    {
        $kind = strtoupper(trim($kind));
        if (!in_array($kind, static::FOLLOW_UP_KINDS, true)) {
            throw new BadRequestException(AgentEvalRunRefusalTexts::FOLLOW_UP_KIND_INVALID_MESSAGE);
        }
        if ($kind === static::FOLLOW_UP_KIND_REPEAT && $agentEvalSuiteRun->selection instanceof AgentEvalRunSelection) {
            return $agentEvalSuiteRun->selection;
        }
        $verdicts = $kind === static::FOLLOW_UP_KIND_REST ? [AgentEvalSuiteCase::VERDICT_NOT_RUN] : null;
        $agentEvalRunSelectedCaseRuns = AgentEvalRunSelectedCaseRuns::newInstance();
        foreach ($this->findCaseRunsOfRun($agentEvalSuiteRun, $verdicts)->getElements() as $agentEvalRunSelectedCaseRun) {
            $agentEvalRunSelectedCaseRuns->add($agentEvalRunSelectedCaseRun);
        }
        return AgentEvalRunSelection::forCaseRuns($agentEvalRunSelectedCaseRuns, $agentEvalSuiteRun->selection);
    }

    /**
     * The selection of one stored case: its case run (suite, case, model, flavor), the harness models of its run. A
     * case without its suite or flavor takes them as in a repeat of its run ({@see buildFollowUpSelection()}); one
     * whose suite or flavor stays unknown gives a selection without case runs.
     */
    public function buildSelectionForCase(AgentEvalSuiteCase $agentEvalSuiteCase): AgentEvalRunSelection
    {
        $agentEvalSuiteRun = $agentEvalSuiteCase->agentEvalSuiteRunId !== null ? $this->findRun($agentEvalSuiteCase->agentEvalSuiteRunId) : null;
        $suiteName = trim((string)$agentEvalSuiteCase->suiteName);
        if ($suiteName === '' && $agentEvalSuiteRun !== null) {
            $suiteName = (string)($this->findSuiteNameOfRunForCasesWithoutSuite($agentEvalSuiteRun)
                ?? $this->findSuiteNameOfCaseWithoutSuite($agentEvalSuiteRun, (string)$agentEvalSuiteCase->caseId, $agentEvalSuiteCase->fixtureName, $this->buildSuiteCatalogOfTaskKindOfRun($agentEvalSuiteRun)));
        }
        $flavor = trim((string)$agentEvalSuiteCase->flavor);
        if ($flavor === '' && $agentEvalSuiteRun !== null) {
            $flavor = (string)$this->findFlavorOfRunForCasesWithoutFlavor($agentEvalSuiteRun);
        }
        $agentEvalRunSelectedCaseRuns = AgentEvalRunSelectedCaseRuns::newInstance();
        if ($suiteName !== '' && $flavor !== '' && trim((string)$agentEvalSuiteCase->caseId) !== '') {
            $agentEvalRunSelectedCaseRun = AgentEvalRunSelectedCaseRun::forCaseRun($suiteName, (string)$agentEvalSuiteCase->caseId, $agentEvalSuiteCase->modelName, $flavor);
            $agentEvalRunSelectedCaseRuns->add($agentEvalRunSelectedCaseRun);
        }
        return AgentEvalRunSelection::forCaseRuns($agentEvalRunSelectedCaseRuns, $agentEvalSuiteRun?->selection);
    }

    /**
     * Why a follow-up selection names no case run ({@see FOLLOW_UP_EMPTY_REASON_TEXTS}): REST — the run left no case run
     * unrun; REPEAT and CASE — the run stored no case run, or none of its stored case runs could be given a suite and a
     * flavor. Null when the selection names case runs, and for a selection by filters (the repeat of an admin run).
     */
    public function findFollowUpEmptyReasonCode(AgentEvalSuiteRun $agentEvalSuiteRun, string $kind, AgentEvalRunSelection $agentEvalRunSelection): ?string
    {
        if ($agentEvalRunSelection->countCaseRuns() !== 0) {
            return null;
        }
        $kind = strtoupper(trim($kind));
        $sql = 'SELECT COUNT(*) FROM `' . DBAgentEvalSuiteCaseModel::getTableName() . '` `c` WHERE `c`.`agentEvalSuiteRunId` = :runId';
        $parameters = ['runId' => (int)$agentEvalSuiteRun->id];
        if ($kind === static::FOLLOW_UP_KIND_REST) {
            $sql .= ' AND `c`.`verdict` = :verdict';
            $parameters['verdict'] = AgentEvalSuiteCase::VERDICT_NOT_RUN;
        }
        $storedCaseCount = (int)EntityManagerFactory::getInstance()->getConnection()->fetchOne($sql, $parameters);
        if ($storedCaseCount === 0) {
            return $kind === static::FOLLOW_UP_KIND_REST ? static::FOLLOW_UP_EMPTY_REASON_NOTHING_LEFT : static::FOLLOW_UP_EMPTY_REASON_NO_CASES;
        }
        return static::FOLLOW_UP_EMPTY_REASON_CASES_WITHOUT_SUITE;
    }

    /** The sentence of a reason code of {@see findFollowUpEmptyReasonCode()}; null for none or an unknown code. */
    public function findFollowUpEmptyReasonText(?string $followUpEmptyReasonCode): ?string
    {
        return $followUpEmptyReasonCode !== null ? (static::FOLLOW_UP_EMPTY_REASON_TEXTS[$followUpEmptyReasonCode] ?? null) : null;
    }

    /**
     * The case runs of a run's stored cases with one of the verdicts (all when null), each once, in their order.
     *
     * @param string[]|null $verdicts
     */
    protected function findCaseRunsOfRun(AgentEvalSuiteRun $agentEvalSuiteRun, ?array $verdicts): AgentEvalRunSelectedCaseRuns
    {
        $sql = 'SELECT `c`.`suiteName`, `c`.`caseId`, `c`.`fixtureName`, `c`.`modelName`, `c`.`flavor` FROM `' . DBAgentEvalSuiteCaseModel::getTableName() . '` `c`'
            . ' WHERE `c`.`agentEvalSuiteRunId` = :runId';
        $parameters = ['runId' => (int)$agentEvalSuiteRun->id];
        $types = [];
        if ($verdicts !== null) {
            $sql .= ' AND `c`.`verdict` IN (:verdicts)';
            $parameters['verdicts'] = $verdicts;
            $types['verdicts'] = ArrayParameterType::STRING;
        }
        $caseRows = EntityManagerFactory::getInstance()->getConnection()->fetchAllAssociative($sql . ' ORDER BY `c`.`id`', $parameters, $types);
        $agentEvalRunSelectedCaseRuns = AgentEvalRunSelectedCaseRuns::newInstance();
        $suiteNameOfRun = false;
        $flavorOfRun = false;
        $suiteCatalogOfTaskKind = null;
        $modelNameOfRun = $agentEvalSuiteRun->getRunOptions()->getModelName();
        foreach ($caseRows as $caseRow) {
            $suiteName = trim((string)($caseRow['suiteName'] ?? ''));
            if ($suiteName === '') {
                $suiteNameOfRun = $suiteNameOfRun === false ? $this->findSuiteNameOfRunForCasesWithoutSuite($agentEvalSuiteRun) : $suiteNameOfRun;
                if ($suiteNameOfRun === null) {
                    $suiteCatalogOfTaskKind ??= $this->buildSuiteCatalogOfTaskKindOfRun($agentEvalSuiteRun);
                    $fixtureName = $caseRow['fixtureName'] ?? null;
                    $suiteName = (string)$this->findSuiteNameOfCaseWithoutSuite(
                        $agentEvalSuiteRun,
                        (string)($caseRow['caseId'] ?? ''),
                        $fixtureName !== null ? (string)$fixtureName : null,
                        $suiteCatalogOfTaskKind
                    );
                } else {
                    $suiteName = $suiteNameOfRun;
                }
            }
            $flavor = trim((string)($caseRow['flavor'] ?? ''));
            if ($flavor === '') {
                $flavorOfRun = $flavorOfRun === false ? $this->findFlavorOfRunForCasesWithoutFlavor($agentEvalSuiteRun) : $flavorOfRun;
                $flavor = (string)$flavorOfRun;
            }
            if ($suiteName === '' || $flavor === '' || trim((string)($caseRow['caseId'] ?? '')) === '') {
                continue;
            }
            $modelName = $caseRow['modelName'] !== null ? (string)$caseRow['modelName'] : $modelNameOfRun;
            $agentEvalRunSelectedCaseRun = AgentEvalRunSelectedCaseRun::forCaseRun($suiteName, (string)$caseRow['caseId'], $modelName, $flavor);
            $agentEvalRunSelectedCaseRuns->add($agentEvalRunSelectedCaseRun);
        }
        return $agentEvalRunSelectedCaseRuns;
    }

    /**
     * The suite of all of a run's stored cases that carry none (rows of a single evaluation command, or of a run before
     * the rows carried their suite): the run's only suite (`suites` of its options with one entry), else the one
     * configured suite (`AI.evalSuite.suites`) whose task kind the run's command evaluates
     * ({@see SUITE_TASK_KIND_BY_SINGLE_EVAL_COMMAND}); null when neither names exactly one suite: the suite is then
     * decided per case ({@see findSuiteNameOfCaseWithoutSuite()}). Override point for an application that maps its own
     * commands.
     */
    protected function findSuiteNameOfRunForCasesWithoutSuite(AgentEvalSuiteRun $agentEvalSuiteRun): ?string
    {
        $runOptions = $agentEvalSuiteRun->getRunOptions();
        $suitesOfRun = $runOptions->getValue('suites');
        if (is_array($suitesOfRun)) {
            $suiteNames = AgentEvalRunSelection::normalizeList($suitesOfRun);
            if (count($suiteNames) === 1) {
                return $suiteNames[0];
            }
        }
        $taskKind = static::SUITE_TASK_KIND_BY_SINGLE_EVAL_COMMAND[(string)$agentEvalSuiteRun->command] ?? null;
        if ($taskKind === null) {
            return null;
        }
        /** @var AgentEvalSuitePlanService $agentEvalSuitePlanService */
        $agentEvalSuitePlanService = DDDService::instance()->getService(AgentEvalSuitePlanService::class);
        $suiteNamesOfTaskKind = [];
        foreach ($agentEvalSuitePlanService->getSuiteDefinitions()->getElements() as $agentEvalSuiteDefinition) {
            if ($agentEvalSuiteDefinition->taskKind === $taskKind) {
                $suiteNamesOfTaskKind[] = $agentEvalSuiteDefinition->suiteName;
            }
        }
        return count($suiteNamesOfTaskKind) === 1 ? $suiteNamesOfTaskKind[0] : null;
    }

    /**
     * The suite of one stored case without one, when the run names no single suite
     * ({@see findSuiteNameOfRunForCasesWithoutSuite()} answered null, e.g. several configured suites of the command's
     * task kind): among the suites of `$suiteCatalogOfTaskKind`, the one whose plan holds the case's fixture and case
     * id; else, when none does, the one that holds the case id; else the one that holds the fixture. A fixture matches by
     * its file name or its skill. Null when no suite or more than one suite matches at the first level that matches at
     * all: the case is left out of the follow-up. Override point.
     *
     * @param AgentEvalSuiteRun $agentEvalSuiteRun the run of the case
     * @param string $caseId the stored case id
     * @param string|null $fixtureName the stored fixture of the case; null when the row names none
     * @param AgentEvalSuiteCatalogEntries $suiteCatalogOfTaskKind the configured suites of the run's task kind with their cases
     * @return string|null
     */
    protected function findSuiteNameOfCaseWithoutSuite(
        AgentEvalSuiteRun $agentEvalSuiteRun,
        string $caseId,
        ?string $fixtureName,
        AgentEvalSuiteCatalogEntries $suiteCatalogOfTaskKind
    ): ?string {
        $caseId = trim($caseId);
        $fixtureName = trim((string)$fixtureName);
        if ($caseId === '') {
            return null;
        }
        $suiteNamesHoldingFixtureAndCase = [];
        $suiteNamesHoldingCase = [];
        $suiteNamesHoldingFixture = [];
        foreach ($suiteCatalogOfTaskKind->getElements() as $agentEvalSuiteCatalogEntry) {
            foreach ($agentEvalSuiteCatalogEntry->cases->getElements() as $agentEvalSuiteCatalogCase) {
                $holdsCase = $agentEvalSuiteCatalogCase->caseId === $caseId;
                $holdsFixture = $fixtureName !== ''
                    && ($agentEvalSuiteCatalogCase->fixtureName === $fixtureName || $agentEvalSuiteCatalogCase->skillName === $fixtureName);
                if ($holdsCase && $holdsFixture) {
                    $suiteNamesHoldingFixtureAndCase[$agentEvalSuiteCatalogEntry->suiteName] = true;
                }
                if ($holdsCase) {
                    $suiteNamesHoldingCase[$agentEvalSuiteCatalogEntry->suiteName] = true;
                }
                if ($holdsFixture) {
                    $suiteNamesHoldingFixture[$agentEvalSuiteCatalogEntry->suiteName] = true;
                }
            }
        }
        foreach ([$suiteNamesHoldingFixtureAndCase, $suiteNamesHoldingCase, $suiteNamesHoldingFixture] as $matchingSuiteNames) {
            if ($matchingSuiteNames !== []) {
                return count($matchingSuiteNames) === 1 ? (string)array_key_first($matchingSuiteNames) : null;
            }
        }
        return null;
    }

    /**
     * The configured suites whose task kind the run's command evaluates ({@see SUITE_TASK_KIND_BY_SINGLE_EVAL_COMMAND}),
     * with the cases their fixtures hold ({@see AgentEvalSuitePlanService::buildSuiteCatalog()}); none for another
     * command. Override point for an application that maps its own commands.
     */
    protected function buildSuiteCatalogOfTaskKindOfRun(AgentEvalSuiteRun $agentEvalSuiteRun): AgentEvalSuiteCatalogEntries
    {
        $suiteCatalogOfTaskKind = AgentEvalSuiteCatalogEntries::newInstance();
        $taskKind = static::SUITE_TASK_KIND_BY_SINGLE_EVAL_COMMAND[(string)$agentEvalSuiteRun->command] ?? null;
        if ($taskKind === null) {
            return $suiteCatalogOfTaskKind;
        }
        /** @var AgentEvalSuitePlanService $agentEvalSuitePlanService */
        $agentEvalSuitePlanService = DDDService::instance()->getService(AgentEvalSuitePlanService::class);
        foreach ($agentEvalSuitePlanService->buildSuiteCatalog()->getElements() as $agentEvalSuiteCatalogEntry) {
            if ($agentEvalSuiteCatalogEntry->taskKind === $taskKind) {
                $suiteCatalogOfTaskKind->add($agentEvalSuiteCatalogEntry);
            }
        }
        return $suiteCatalogOfTaskKind;
    }

    /**
     * The flavor of a run's stored cases that carry none: the run's `flavor` option, else its only entry of `flavors`;
     * null otherwise (those cases are left out of the follow-up). Override point.
     */
    protected function findFlavorOfRunForCasesWithoutFlavor(AgentEvalSuiteRun $agentEvalSuiteRun): ?string
    {
        $runOptions = $agentEvalSuiteRun->getRunOptions();
        $flavor = trim((string)$runOptions->getFlavor());
        if ($flavor !== '') {
            return $flavor;
        }
        $flavorsOfRun = $runOptions->getValue('flavors');
        if (is_array($flavorsOfRun)) {
            $flavors = AgentEvalRunSelection::normalizeList($flavorsOfRun);
            if (count($flavors) === 1) {
                return $flavors[0];
            }
        }
        return null;
    }

    /** What the admin start screen needs to know of this environment ({@see AgentEvalRunEnvironment}). */
    public function buildRunEnvironment(): AgentEvalRunEnvironment
    {
        $agentEvalRunEnvironment = AgentEvalRunEnvironment::newInstance();
        $agentEvalRunEstimateService = $this->getEstimateService();
        $agentEvalRunEnvironment->stage = Config::getStage();
        $agentEvalRunEnvironment->runSlot = $this->buildRunSlot();
        $agentEvalRunEnvironment->jobColumnsAvailable = $this->areJobColumnsAvailable();
        $agentEvalRunEnvironment->usageLogEnabled = $this->isUsageLogEnabled();
        /** @var AgentEvalSuitePlanService $agentEvalSuitePlanService */
        $agentEvalSuitePlanService = DDDService::instance()->getService(AgentEvalSuitePlanService::class);
        $agentEvalRunEnvironment->writeCasesRefusalReason = $agentEvalSuitePlanService->findStageReasonToRefuseWriteCases();
        $agentEvalRunEnvironment->maxProcesses = $agentEvalRunEstimateService->getAdminStartMaxProcesses();
        try {
            $agentEvalRunEnvironment->defaultModelName = $agentEvalSuitePlanService->findDefaultAgentModelName();
            /** @var AgentEvalJudgedRunService $agentEvalJudgedRunService */
            $agentEvalJudgedRunService = DDDService::instance()->getService(AgentEvalJudgedRunService::class);
            $agentEvalRunEnvironment->defaultJudgeModelName = $agentEvalJudgedRunService->getDefaultJudgeModelName();
            $agentEvalRunEnvironment->defaultDriverModelName = $agentEvalJudgedRunService->getDefaultDriverModelName();
        } catch (Throwable) {
            // the screen shows "default" for a model it cannot name
        }
        $agentEvalRunEnvironment->defaultCaseRunCostInUSD = $agentEvalRunEstimateService->getDefaultCaseRunCostInUSD();
        $agentEvalRunEnvironment->capPresetPercents = $agentEvalRunEstimateService->getCapPresetPercents();
        $agentEvalRunEnvironment->maxCapInUSD = $agentEvalRunEstimateService->getAdminStartMaxCapInUSD();
        $agentEvalRunEnvironment->estimateTolerancePercent = $this->getEstimateTolerancePercent();
        $agentEvalRunEnvironment->startClaimTimeoutSeconds = $this->getStartClaimTimeoutSeconds();
        $agentEvalRunEnvironment->heartbeatStaleSeconds = $this->getHeartbeatStaleSeconds();
        return $agentEvalRunEnvironment;
    }

    // ------------------------------------------------------------------ settings

    /** Seconds a started run may wait for its worker (`AI.evalSuite.startClaimTimeoutSeconds`). */
    public function getStartClaimTimeoutSeconds(): int
    {
        $seconds = Config::getSetting(static::START_CLAIM_TIMEOUT_SETTING);
        return is_numeric($seconds) && (int)$seconds > 0 ? (int)$seconds : static::DEFAULT_START_CLAIM_TIMEOUT_SECONDS;
    }

    /** Seconds after which a run without heartbeat is lost (`AI.evalSuite.heartbeatStaleSeconds`). */
    public function getHeartbeatStaleSeconds(): int
    {
        $seconds = Config::getSetting(static::HEARTBEAT_STALE_SETTING);
        return is_numeric($seconds) && (int)$seconds > 0 ? (int)$seconds : static::DEFAULT_HEARTBEAT_STALE_SECONDS;
    }

    /** The share a confirmed estimate may differ from the fresh one (`AI.evalSuite.estimateToleranceForConfirmPercent`). */
    public function getEstimateTolerancePercent(): float
    {
        $percent = Config::getSetting(static::ESTIMATE_TOLERANCE_SETTING);
        return is_numeric($percent) && (float)$percent >= 0.0 ? (float)$percent : static::DEFAULT_ESTIMATE_TOLERANCE_PERCENT;
    }

    /** Whether a console run takes the run slot (`AI.evalSuite.consoleHonoursRunLock`, default true). */
    public function doesConsoleHonourRunLock(): bool
    {
        return Config::getSetting(static::CONSOLE_HONOURS_RUN_LOCK_SETTING) !== false;
    }

    /** Whether model calls book their costs (`AI.usageLog.enabled`). */
    protected function isUsageLogEnabled(): bool
    {
        return $this->getRunCostsService()->isUsageLogEnabled();
    }

    /** Whether the job columns of the stored runs exist. */
    public function areJobColumnsAvailable(): bool
    {
        return $this->getSuiteRunsService()->areJobColumnsAvailable();
    }

    // ------------------------------------------------------------------ helpers

    /**
     * Runs `UPDATE <runs table> <assignments and condition>` with `:now` bound to now (UTC) and forgets the row.
     *
     * @param array<string, mixed> $parameters
     * @param array<string, mixed> $types
     * @return int the affected rows
     */
    protected function executeRunUpdate(string $setAndWhereSql, array $parameters, array $types = []): int
    {
        $parameters['now'] = $this->formatUtc(time());
        $affectedRows = (int)EntityManagerFactory::getInstance()->getConnection()->executeStatement(
            'UPDATE `' . DBAgentEvalSuiteRunModel::getTableName() . '` ' . $setAndWhereSql,
            $parameters,
            $types
        );
        if (isset($parameters['runId'])) {
            DoctrineEntityRegistry::getInstance()->forgetEntity(DBAgentEvalSuiteRun::class, (int)$parameters['runId']);
        }
        return $affectedRows;
    }

    /** A Unix time as the stored moments are written: `Y-m-d H:i:s` in UTC. */
    protected function formatUtc(int $timestamp): string
    {
        return gmdate('Y-m-d H:i:s', $timestamp);
    }

    protected function buildUtcNow(): DateTime
    {
        $utcNow = DateTime::fromTimestamp(time());
        $utcNow->setTimezone(new DateTimeZone('UTC'));
        return $utcNow;
    }

    /** Logs a problem of a run to the issues log (section CLI); a failing log write is swallowed. */
    protected function logRunIssue(Throwable $throwable, int $agentEvalSuiteRunId, string $step, string $logLevel = LogLevel::ERROR): void
    {
        try {
            /** @var IssuesLogService $issuesLogService */
            $issuesLogService = DDDService::instance()->getService(IssuesLogService::class);
            $issuesLogService->logThrowable($throwable, $logLevel, [
                'agentEvalSuiteRunId' => $agentEvalSuiteRunId,
                'agentEvalSuiteRunStep' => $step,
            ], false, IssuesLogService::LOG_MESSAGE_SECTION_CLI);
        } catch (Throwable) {
            // nothing left to report to
        }
    }

    protected function getEstimateService(): AgentEvalRunEstimateService
    {
        /** @var AgentEvalRunEstimateService $agentEvalRunEstimateService */
        $agentEvalRunEstimateService = DDDService::instance()->getService(AgentEvalRunEstimateService::class);
        return $agentEvalRunEstimateService;
    }

    protected function getSuiteRunsService(): AgentEvalSuiteRunsService
    {
        /** @var AgentEvalSuiteRunsService $agentEvalSuiteRunsService */
        $agentEvalSuiteRunsService = DDDService::instance()->getService(AgentEvalSuiteRunsService::class);
        return $agentEvalSuiteRunsService;
    }

    protected function getRunCostsService(): AgentEvalRunCostsService
    {
        /** @var AgentEvalRunCostsService $agentEvalRunCostsService */
        $agentEvalRunCostsService = DDDService::instance()->getService(AgentEvalRunCostsService::class);
        return $agentEvalRunCostsService;
    }
}
