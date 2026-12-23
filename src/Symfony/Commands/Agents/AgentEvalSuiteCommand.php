<?php

declare(strict_types=1);

namespace DDD\Symfony\Commands\Agents;

use DDD\Domain\AI\Entities\Conversations\Agent\AgentApplicationWording;
use DDD\Domain\AI\Entities\Conversations\Agent\Decisions\AgentDecisionModelSettings;
use DDD\Domain\AI\Entities\Evals\AgentEvalBaselineChoice;
use DDD\Domain\AI\Entities\Evals\AgentEvalBaselineComparison;
use DDD\Domain\AI\Entities\Evals\AgentEvalCaseRow;
use DDD\Domain\AI\Entities\Evals\AgentEvalNotApplicableReason;
use DDD\Domain\AI\Entities\Evals\AgentEvalRunCosts;
use DDD\Domain\AI\Entities\Evals\AgentEvalCaseRows;
use DDD\Domain\AI\Entities\Evals\AgentEvalCaseRowsOfRun;
use DDD\Domain\AI\Entities\Evals\AgentEvalFixtures;
use DDD\Domain\AI\Entities\Evals\AgentEvalPerformanceComparison;
use DDD\Domain\AI\Entities\Evals\AgentEvalRunSummary;
use DDD\Domain\AI\Entities\Evals\AgentEvalStoredRunOptions;
use DDD\Domain\AI\Entities\Evals\AgentEvalSuiteDecisionLayerSettings;
use DDD\Domain\AI\Entities\Evals\AgentEvalSuiteDefinition;
use DDD\Domain\AI\Entities\Evals\AgentEvalSuiteDefinitions;
use DDD\Domain\AI\Entities\Evals\AgentEvalSuitePlanOptions;
use DDD\Domain\AI\Entities\Evals\AgentEvalSuitePlanSummary;
use DDD\Domain\AI\Entities\Evals\AgentEvalSuiteProgress;
use DDD\Domain\AI\Entities\Evals\AgentEvalSuiteRecord;
use DDD\Domain\AI\Entities\Evals\AgentEvalSuiteRecordRun;
use DDD\Domain\AI\Entities\Evals\AgentEvalSuiteRecordRuns;
use DDD\Domain\AI\Entities\Evals\AgentEvalSuiteRecordSettings;
use DDD\Domain\AI\Entities\Evals\AgentEvalSuiteSchedule;
use DDD\Domain\AI\Entities\Evals\AgentEvalSuiteTask;
use DDD\Domain\AI\Entities\Evals\AgentEvalSuiteTasks;
use DDD\Domain\AI\Entities\Evals\Runs\AgentEvalRunEstimate;
use DDD\Domain\AI\Entities\Evals\Runs\AgentEvalRunEstimateLine;
use DDD\Domain\AI\Entities\Evals\Runs\AgentEvalRunSelectedCaseRun;
use DDD\Domain\AI\Entities\Evals\Runs\AgentEvalRunSelection;
use DDD\Domain\AI\Entities\Evals\Runs\AgentEvalSuiteRunProgress;
use DDD\Domain\AI\Entities\Evals\SuiteRuns\AgentEvalSuiteCases\AgentEvalSuiteCase;
use DDD\Domain\AI\Entities\Evals\SuiteRuns\AgentEvalSuiteRun;
use DDD\Domain\AI\Exceptions\Evals\AgentEvalRunAlreadyRunningException;
use DDD\Domain\AI\Services\AIModelsService;
use DDD\Domain\AI\Services\Eval\AgentEvalResultFilesService;
use DDD\Domain\AI\Services\Eval\AgentEvalRunEstimateService;
use DDD\Domain\AI\Services\Eval\AgentEvalSuiteRunJobsService;
use DDD\Domain\AI\Services\Eval\AgentEvalSuitePlanService;
use DDD\Domain\AI\Services\Eval\AgentEvalSuiteRunsService;
use DDD\Domain\AI\Services\Eval\AgentEvalRunnerService;
use DDD\Infrastructure\Base\DateTime\DateTime;
use DDD\Infrastructure\Services\AuthService;
use DDD\Infrastructure\Services\DDDService;
use DDD\Symfony\Commands\Agents\Eval\AgentEvalSuiteRetriedCase;
use DDD\Symfony\Commands\Agents\Eval\AgentEvalSuiteRunningCase;
use DDD\Symfony\Commands\Agents\Eval\AgentEvalSuiteRunState;
use InvalidArgumentException;
use RuntimeException;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Formatter\OutputFormatter;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\Process\Exception\ProcessTimedOutException;
use Symfony\Component\Process\Process;
use Throwable;

/**
 * The whole evaluation suite in one run: every suite the configuration names (`AI.evalSuite.suites`) on every model
 * in every flavor, each case as its own child process of the evaluation command of its kind, scheduled by
 * {@see AgentEvalSuiteSchedule}: reads in a pool, writes in lanes per agent space and resource, the lanes beside the
 * pool, models and flavors interleaved.
 *
 * Correctness and performance are two verdicts: a run passes its cases, and, against a baseline run, it must not need
 * more model calls, turns, seconds or money than before. The exit code fails on either.
 *
 * The command only starts, watches and collects processes and prints: the planning is
 * {@see AgentEvalSuitePlanService}, the schedule {@see AgentEvalSuiteSchedule}, the files
 * {@see AgentEvalResultFilesService}, the numbers the record objects ({@see AgentEvalSuiteRecord}), the stored run
 * {@see AgentEvalSuiteRunsService}.
 *
 * Stopping a run: a `STOP` file in the run folder, a first SIGINT / SIGTERM, a passed `--max-duration` or a stop asked
 * on the run's live row (an operator in the admin, the worker's SIGTERM; read every {@see STOP_CHECK_INTERVAL_SECONDS})
 * stops new starts. While cases are still queued, the stop drops the queue (each dropped case a NOT_RUN row) and ends
 * every running case that changes no live state (running writes finish and restore); once the queue is empty, the
 * running cases all finish. A second signal ends every running case.
 *
 * The live record (once the job columns of the stored runs exist): the run's row is written at its start (origin
 * CONSOLE, the cap of `--max-cost`) and holds the run slot of the stage — a run that finds the slot taken ends at once
 * with {@see EXIT_ANOTHER_RUN_ACTIVE}, naming the running run (`--ignore-run-lock`, or the setting
 * `AI.evalSuite.consoleHonoursRunLock` false, runs without the slot); every {@see PROGRESS_INTERVAL_SECONDS} its
 * heartbeat, progress and new case rows are written; at the end it is closed with its end reason. A run started in the
 * admin runs as `--evalRunId=<id>`: the selection, the cap and the harness models come from the row (planned by
 * {@see AgentEvalSuitePlanService::planTasksOfSelection()}, so the command's planning override points do not apply), the
 * worker already claimed it. Write cases a production stage refuses are planned as SKIPPED rows and start no child.
 *
 * Override points for an application (a subclass that repeats `#[AsCommand]` with this name):
 * {@see getDefaultModelName()}, {@see getRetriedInfrastructureErrors()}, {@see getChildCommandNameOfKind()},
 * {@see buildApplicationArgumentsOfTask()}, {@see buildPlanOptions()}, {@see buildFixturesOfSuite()},
 * {@see configureApplicationOptions()}, {@see isIsolateWholeScopeRequested()}, {@see getDecisionLayerLabel()},
 * {@see describeStopRequest()}.
 *
 * LIVE: real model and tool calls in the children.
 */
#[AsCommand(
    name: 'app:agent:eval-suite',
    aliases: ['app:ai-agent:eval-suite'],
    description: 'Run the whole eval suite in parallel (reads pooled, writes in lanes per agent space and resource); report correctness and performance, compare with a baseline (live).'
)]
class AgentEvalSuiteCommand extends AgentEvalConsoleCommand
{
    use AgentEvalArmOptionsTrait;

    /** @var string The option that keeps the AI budget cap (the budget is lifted for every child by default) */
    public const string OPTION_ENFORCE_BUDGET = 'enforce-budget';

    /** @var string The option that makes a write exclude every read of its agent space */
    public const string OPTION_ISOLATE_SCOPES = 'isolate-scopes';

    /** @var string The `--baseline` value that takes the newest comparable former suite run */
    public const string BASELINE_LATEST = 'latest';

    /** @var string The child command of a case of a tools-style fixture */
    public const string CHILD_COMMAND_TOOLS_CASE = 'app:agent:eval-tools';

    /** @var string[] The SKIP lines of the cases the planning leaves out because their fixture's skill is not registered */
    protected array $skillNotRegisteredSkipLines = [];

    /**
     * @var AgentEvalFixtures|null The fixtures the planned tools suites run: the source of the comparisons between
     * cases (`expect.performance.lowerThanCase`), applied once all rows of a run are in
     */
    protected ?AgentEvalFixtures $plannedToolsFixtures = null;

    /** @var string The child command of a skill-selection case */
    public const string CHILD_COMMAND_SELECTION_CASE = 'app:agent:eval-selection';

    /** @var string The child command of a recall case */
    public const string CHILD_COMMAND_RECALL_CASE = 'app:agent:eval-recall';

    /** @var string How the settings name the conversation's own model (a run without a model name; as its run key) */
    public const string DEFAULT_MODEL_LABEL = 'default';

    /** @var string The label in front of the decision-layer figures of the plan */
    public const string DECISION_LAYER_LABEL = 'decision';

    /** @var int The default of `--max-processes` */
    public const int DEFAULT_MAX_PROCESSES = 24;

    /** @var int The default of `--head-start-seconds` */
    public const int DEFAULT_HEAD_START_SECONDS = 45;

    /** @var int The default of `--stagger-ms` */
    public const int DEFAULT_STAGGER_MILLISECONDS = 500;

    /** @var float Seconds between two writes of the progress file */
    public const float PROGRESS_INTERVAL_SECONDS = 5.0;

    /** @var int Microseconds between two looks at the running processes */
    public const int POLL_INTERVAL_MICROSECONDS = 100_000;

    /** @var float Seconds between two reads of the live row's stop request */
    public const float STOP_CHECK_INTERVAL_SECONDS = 2.0;

    /** @var string The option that names the run row of a run started in the admin */
    public const string OPTION_EVAL_RUN_ID = 'evalRunId';

    /** @var string The option that runs without the run slot */
    public const string OPTION_IGNORE_RUN_LOCK = 'ignore-run-lock';

    /** @var int The exit code of a console run that found the run slot taken (it started nothing) */
    public const int EXIT_ANOTHER_RUN_ACTIVE = 5;

    /** @var AgentEvalSuiteRun|null The live row this command opened or runs, while it is open */
    protected ?AgentEvalSuiteRun $openAgentEvalSuiteRun = null;

    /** @var int Seconds a stopped process gets before it is killed */
    public const int STOP_TIMEOUT_SECONDS = 3;

    /** @var int The longest error tail of a child that left no result */
    public const int CHILD_ERROR_TAIL_LENGTH = 600;

    /** @var int The longest failure, error or detail text of a case line */
    public const int CASE_LINE_TEXT_LENGTH = 220;

    /**
     * @var string[] What makes a failed case an INFRASTRUCTURE failure (a database deadlock, a model transport
     * timeout): the case said nothing about the agent, so it runs once more. Matched against the row's error text.
     */
    public const array RETRIED_INFRASTRUCTURE_ERRORS = [
        'Deadlock found when trying to get lock',
        'Lock wait timeout exceeded',
        'cURL error 28',
        // the model provider refused the connection or closed it without an answer
        'cURL error 7',
        'cURL error 52',
        // the model provider reset the connection while the answer was read
        'cURL error 56',
        // the TLS handshake with the model provider broke off (unexpected eof while reading)
        'cURL error 35',
        'MySQL server has gone away',
        // processes booting in the same moment race for the compiled container: a file of it is gone
        '/var/cache/',
    ];

    /** @var bool Whether the cases started (a stop signal before stops the process as usual) */
    protected bool $casesStarted = false;

    protected function configure(): void
    {
        $agentEvalSuiteDefinitions = $this->findSuiteDefinitions();
        $defaultSuiteNames = $agentEvalSuiteDefinitions->getDefaultSuiteNames();
        $this
            ->addOption('suites', null, InputOption::VALUE_OPTIONAL, 'Comma list of suites: ' . implode(', ', $agentEvalSuiteDefinitions->getSuiteNames()) . '. Default: every suite the configuration plans by default.', $defaultSuiteNames !== [] ? implode(',', $defaultSuiteNames) : null)
            ->addOption('models', null, InputOption::VALUE_OPTIONAL, 'Comma list of agent models (AIModel names). Default: the one default model.', $this->getDefaultModelName())
            ->addOption('flavors', null, InputOption::VALUE_OPTIONAL, 'Comma list of flavors: call (deterministic, single-shot) and judge (simulated owner + judge). A suite the configuration binds to some flavors runs in those only.', AgentEvalSuiteTask::FLAVOR_CALL . ',' . AgentEvalSuiteTask::FLAVOR_JUDGE)
            ->addOption('skill', null, InputOption::VALUE_OPTIONAL, 'Only the tools-style fixtures whose skill or file name matches')
            ->addOption('case', null, InputOption::VALUE_OPTIONAL, 'Only the case with this id, or the cases of a comma-separated list of ids (in every selected suite that has them)')
            ->addOption('max-processes', null, InputOption::VALUE_OPTIONAL, 'How many case processes run at the same time.', (string)static::DEFAULT_MAX_PROCESSES)
            ->addOption('head-start-seconds', null, InputOption::VALUE_OPTIONAL, 'The first case runs ALONE until it finished or this many seconds passed: it compiles both containers (console and the MCP executor\'s), which processes booting in the same moment would race for.', (string)static::DEFAULT_HEAD_START_SECONDS)
            ->addOption('stagger-ms', null, InputOption::VALUE_OPTIONAL, 'Milliseconds between two process starts after the head start.', (string)static::DEFAULT_STAGGER_MILLISECONDS)
            ->addOption(static::OPTION_ISOLATE_SCOPES, null, InputOption::VALUE_NONE, 'Conservative lanes: a write excludes EVERY read of its agent space, not only the reads of its resource. Slower; for a fixture whose reads depend on a resource another fixture writes.')
            ->addOption('include-async', null, InputOption::VALUE_NONE, 'Also run cases marked `executionMode: async` inline (debugging only, never a coverage claim).')
            ->addOption('transient', null, InputOption::VALUE_NONE, 'Do NOT persist the conversations of the tools-style and the selection cases. Without an id no decision site runs — the run then measures the loop without the decision layer.')
            ->addOption('judge-model', null, InputOption::VALUE_OPTIONAL, 'The judge (verdict) model of the judge flavor (default: the runner\'s).')
            ->addOption('driver-model', null, InputOption::VALUE_OPTIONAL, 'The simulated-owner (driver) model of the judge flavor (default: the runner\'s).')
            ->addOption('baseline', null, InputOption::VALUE_OPTIONAL, 'A former suite run to compare the performance with: its folder, or `latest` (the newest suite run before this one that shares at least 5 and at least half of the planned cases; the chosen run and the skipped ones are printed).')
            ->addOption('performance-tolerance', null, InputOption::VALUE_OPTIONAL, 'Percent a performance number may grow over the baseline before it counts as a regression.', (string)AgentEvalBaselineComparison::DEFAULT_TOLERANCE_PERCENT)
            ->addOption('label', null, InputOption::VALUE_OPTIONAL, 'A short label for the run folder (e.g. effort-low).')
            ->addOption('dry-run', null, InputOption::VALUE_NONE, 'Print the plan (tasks, lanes, waves, the estimated wall time) and start nothing.')
            ->addOption('json', null, InputOption::VALUE_NONE, 'Print the suite record as JSON at the end instead of the report.')
            ->addOption(static::OPTION_EVAL_RUN_ID, null, InputOption::VALUE_REQUIRED, 'Run the eval run started in the admin with this id (its worker passes it): selection, cap and harness models come from its row.')
            ->addOption(static::OPTION_IGNORE_RUN_LOCK, null, InputOption::VALUE_NONE, 'Run even while another eval run holds the run slot of this stage (the live row is written without the slot).');
        $this->configureBudgetOption();
        $this->configureMaxDurationOption();
        $this->configureCostLimitOptions();
        $this->configureEvalScopeOptions();
        $this->addEvalArmOptions();
        $this->configureApplicationOptions();
    }

    /**
     * Override point: the options of the application's own kinds and words, declared after the module's. The default:
     * none.
     *
     * @return void
     */
    protected function configureApplicationOptions(): void
    {
    }

    /**
     * The budget option of the suite: `--enforce-budget` keeps the cap; without it every child gets `--ignore-budget`
     * ({@see buildBudgetArgumentsForChild()}).
     *
     * @return void
     */
    protected function configureBudgetOption(): void
    {
        $this->addOption(static::OPTION_ENFORCE_BUDGET, null, InputOption::VALUE_NONE, 'Keep the AI-budget cap of the test accounts (default: lifted for the run, as for every eval).');
    }

    /** The budget is lifted for the run unless `--enforce-budget` was passed. */
    protected function isBudgetBypassRequested(InputInterface $input): bool
    {
        return !($input->hasOption(static::OPTION_ENFORCE_BUDGET) && (bool)$input->getOption(static::OPTION_ENFORCE_BUDGET));
    }

    /** The suite stops gracefully on SIGINT / SIGTERM once its cases run. */
    protected function handlesStopSignals(): bool
    {
        return true;
    }

    /**
     * Before the first case started, a stop signal ends the process as it always did (exit code 128 + signal); once
     * cases run, it is counted ({@see AgentEvalConsoleCommand::handleSignal()}) and the run stops gracefully.
     */
    public function handleSignal(int $signal, int|false $previousExitCode = 0): int|false
    {
        if (!$this->casesStarted) {
            $this->closeOpenRunBeforeCases(AgentEvalSuiteRun::END_REASON_STOPPED_BY_USER);
            return 128 + $signal;
        }
        return parent::handleSignal($signal, $previousExitCode);
    }

    protected function executeConsoleWork(InputInterface $input, OutputInterface $output): int
    {
        ini_set('memory_limit', '2G');
        set_time_limit(0);
        $this->openAgentEvalSuiteRun = null;
        $agentEvalSuiteRunOfAdmin = null;
        if ($this->stringOption($input, static::OPTION_EVAL_RUN_ID) !== null) {
            $agentEvalSuiteRunOfAdmin = $this->findClaimedRunOfOption($input, $output);
            if ($agentEvalSuiteRunOfAdmin === null) {
                return Command::INVALID;
            }
            $this->applyRunOfAdminToInput($input, $agentEvalSuiteRunOfAdmin);
        }
        $asJson = (bool)$input->getOption('json');
        $agentEvalSuiteDefinitions = $this->findSuiteDefinitions();
        $suites = $this->parseList((string)$input->getOption('suites'), $agentEvalSuiteDefinitions->getSuiteNames(), 'suites');
        $modelNames = $this->parseModelNames($input);
        $flavors = $this->parseList((string)$input->getOption('flavors'), [AgentEvalSuiteTask::FLAVOR_CALL, AgentEvalSuiteTask::FLAVOR_JUDGE], 'flavors');
        $evalArms = $this->resolveEvalArmOptions($input);
        $visionCapabilityByModelName = $this->buildVisionCapabilityByModelName($modelNames);
        $this->skillNotRegisteredSkipLines = [];
        $agentEvalSuiteTasks = $agentEvalSuiteRunOfAdmin?->selection instanceof AgentEvalRunSelection
            ? $this->getEstimateService()->planTasksOfSelection($agentEvalSuiteRunOfAdmin->selection)
            : $this->planTasks($input, $agentEvalSuiteDefinitions, $suites, $modelNames, $flavors, $visionCapabilityByModelName);
        if (!$asJson) {
            foreach ($this->skillNotRegisteredSkipLines as $skipLine) {
                $output->writeln($skipLine);
            }
        }
        if ($agentEvalSuiteTasks->count() === 0) {
            $output->writeln('<error>No case matched — nothing to run.</error>');
            if ($agentEvalSuiteRunOfAdmin !== null) {
                $this->getRunJobsService()->abortRun((int)$agentEvalSuiteRunOfAdmin->id, AgentEvalSuiteRun::END_REASON_START_FAILED);
            }
            return Command::INVALID;
        }
        $agentEvalSuiteSchedule = AgentEvalSuiteSchedule::forProcesses(
            max(1, (int)$input->getOption('max-processes')),
            max(0, (int)$input->getOption('stagger-ms')) / 1000,
            $this->isIsolateWholeScopeRequested($input)
        );
        $agentEvalSuitePlanSummary = $agentEvalSuiteSchedule->summarizePlan($agentEvalSuiteTasks);
        if ($agentEvalSuitePlanSummary->unschedulableTasks > 0) {
            throw new RuntimeException($agentEvalSuitePlanSummary->unschedulableTasks . ' case(s) can never start under the lane rules — the plan is inconsistent');
        }
        $agentEvalSuiteRecordSettings = $this->buildRunSettings($input, $modelNames, $flavors, $suites, $evalArms, $agentEvalSuiteSchedule);
        if (!$asJson) {
            $this->writePlan($output, $agentEvalSuitePlanSummary, $agentEvalSuiteRecordSettings);
        }
        $maxCostInUSD = $this->resolveMaxCostInUSD($input);
        $isDryRun = (bool)$input->getOption('dry-run');
        if (!$asJson && $isDryRun) {
            $judgedTaskCount = $agentEvalSuiteTasks->countTasksOfFlavor(AgentEvalSuiteTask::FLAVOR_JUDGE);
            if ($judgedTaskCount > 0) {
                $output->writeln('<comment>' . OutputFormatter::escape($this->getRunCostsService()->estimateJudgedRunCost($judgedTaskCount, $maxCostInUSD)->buildEstimateLine()) . '</comment>');
            }
            $this->writeEstimateLines($output, $this->getEstimateService()->estimateSelection($this->buildSelectionOfInput($input, $suites, $modelNames, $flavors)));
        }
        // the operator answers before the run takes its slot: no slot is held while a person decides
        if (!$asJson && !$isDryRun && $agentEvalSuiteRunOfAdmin === null
            && !$this->confirmJudgedRunEstimate($input, $output, $agentEvalSuiteTasks->countTasksOfFlavor(AgentEvalSuiteTask::FLAVOR_JUDGE), $maxCostInUSD)
        ) {
            $output->writeln('<comment>Not started: declined after the cost estimate.</comment>');
            $this->closeOpenRunBeforeCases(AgentEvalSuiteRun::END_REASON_START_CANCELLED);
            return static::EXIT_DECLINED;
        }
        if (!$isDryRun) {
            if ($agentEvalSuiteRunOfAdmin !== null) {
                $this->openAgentEvalSuiteRun = $agentEvalSuiteRunOfAdmin;
            } else {
                $runSlotRefusal = $this->openConsoleRunUnlessSlotTaken($input, $suites, $modelNames, $flavors, $maxCostInUSD, $agentEvalSuiteTasks->count());
                if ($runSlotRefusal !== null) {
                    $this->getErrorOutput($output)->writeln('<error>' . OutputFormatter::escape($runSlotRefusal) . '</error>');
                    return static::EXIT_ANOTHER_RUN_ACTIVE;
                }
            }
        }
        if ($isDryRun) {
            if ($asJson) {
                $output->writeln($this->getResultFilesService()->encodeJsonDocument(['settings' => $agentEvalSuiteRecordSettings->toArray(), 'plan' => $agentEvalSuitePlanSummary->toArray()]));
            }
            return Command::SUCCESS;
        }
        try {
            return $this->runSuite($input, $output, $agentEvalSuiteTasks, $agentEvalSuiteSchedule, $agentEvalSuitePlanSummary, $agentEvalSuiteRecordSettings);
        } catch (Throwable $runFailure) {
            // the run cannot close its row itself: it ends now, not at the reaper's heartbeat age
            if ($this->openAgentEvalSuiteRun !== null) {
                $this->getRunJobsService()->abortRun((int)$this->openAgentEvalSuiteRun->id, AgentEvalSuiteRun::END_REASON_PROCESS_LOST);
                $this->openAgentEvalSuiteRun = null;
            }
            throw $runFailure;
        }
    }

    // ------------------------------------------------------------------ the live record

    /**
     * The run of `--evalRunId`, claimed by its worker (RUNNING); null (the reason printed) when there is no such run or
     * it is in another state.
     */
    protected function findClaimedRunOfOption(InputInterface $input, OutputInterface $output): ?AgentEvalSuiteRun
    {
        $evalRunIdValue = (string)$this->stringOption($input, static::OPTION_EVAL_RUN_ID);
        $agentEvalSuiteRun = ctype_digit($evalRunIdValue) ? $this->getRunJobsService()->findRun((int)$evalRunIdValue) : null;
        if ($agentEvalSuiteRun === null) {
            $output->writeln('<error>--' . static::OPTION_EVAL_RUN_ID . ': no eval run ' . OutputFormatter::escape($evalRunIdValue) . '.</error>');
            return null;
        }
        if ($agentEvalSuiteRun->status !== AgentEvalSuiteRun::STATUS_RUNNING) {
            $output->writeln('<error>--' . static::OPTION_EVAL_RUN_ID . ': eval run ' . (int)$agentEvalSuiteRun->id . ' is ' . $agentEvalSuiteRun->getEffectiveStatus() . ', not claimed by a worker (RUNNING).</error>');
            return null;
        }
        return $agentEvalSuiteRun;
    }

    /**
     * The options a run of the admin takes from its row: the cap, the harness models, the processes of an admin start,
     * a folder label naming the run, `--yes`.
     */
    protected function applyRunOfAdminToInput(InputInterface $input, AgentEvalSuiteRun $agentEvalSuiteRun): void
    {
        $agentEvalRunSelection = $agentEvalSuiteRun->selection ?? AgentEvalRunSelection::newInstance();
        $input->setOption(static::OPTION_MAX_COST, $agentEvalSuiteRun->maxCostInUSD !== null ? (string)$agentEvalSuiteRun->maxCostInUSD : '0');
        $input->setOption('judge-model', $agentEvalRunSelection->judgeModelName);
        $input->setOption('driver-model', $agentEvalRunSelection->driverModelName);
        $input->setOption('suites', $agentEvalRunSelection->suites !== [] ? implode(',', $agentEvalRunSelection->suites) : $input->getOption('suites'));
        $input->setOption('flavors', implode(',', $agentEvalRunSelection->getPlannedFlavors()));
        $plannedModelNames = [];
        foreach ($agentEvalRunSelection->getPlannedModelNames() as $plannedModelName) {
            $plannedModelNames[] = $plannedModelName ?? static::DEFAULT_MODEL_LABEL;
        }
        $input->setOption('models', $agentEvalRunSelection->modelNames !== [] ? implode(',', $plannedModelNames) : $input->getOption('models'));
        $input->setOption('max-processes', (string)$this->getEstimateService()->getAdminStartMaxProcesses());
        $input->setOption('label', $this->stringOption($input, 'label') ?? 'run' . (int)$agentEvalSuiteRun->id);
        $input->setOption(static::OPTION_YES, true);
    }

    /**
     * Opens the live row of a console run when the job columns exist; null when it is open (or no live row is kept),
     * else the refusal line naming the run that holds the slot.
     *
     * @param string[] $suites
     * @param array $modelNames
     * @param string[] $flavors
     */
    protected function openConsoleRunUnlessSlotTaken(InputInterface $input, array $suites, array $modelNames, array $flavors, ?float $maxCostInUSD, int $casesPlanned): ?string
    {
        $agentEvalSuiteRunJobsService = $this->getRunJobsService();
        if (!$agentEvalSuiteRunJobsService->areJobColumnsAvailable()) {
            return null;
        }
        $takesRunSlot = !(bool)$input->getOption(static::OPTION_IGNORE_RUN_LOCK) && $agentEvalSuiteRunJobsService->doesConsoleHonourRunLock();
        try {
            $this->openAgentEvalSuiteRun = $agentEvalSuiteRunJobsService->openConsoleRun(
                (string)$this->getName(),
                $this->stringOption($input, 'label'),
                $maxCostInUSD,
                $this->buildSelectionOfInput($input, $suites, $modelNames, $flavors),
                null,
                $casesPlanned,
                isset(AuthService::instance()->getAccount()->id) ? (int)AuthService::instance()->getAccount()->id : null,
                $takesRunSlot
            );
        } catch (AgentEvalRunAlreadyRunningException $alreadyRunning) {
            return sprintf(
                'Not started: %s holds the run slot of this stage. Wait until it ends, stop it, or pass --%s to run beside it (exit code %d).',
                $alreadyRunning->describeRunningRun(),
                static::OPTION_IGNORE_RUN_LOCK,
                static::EXIT_ANOTHER_RUN_ACTIVE
            );
        }
        return null;
    }

    /**
     * The selection the console options describe (suites, models, flavors, cases, skill, harness models): stored on the
     * console run's row (its signature groups runs of the same selection) and estimated by `--dry-run`.
     *
     * @param string[] $suites
     * @param array $modelNames
     * @param string[] $flavors
     */
    protected function buildSelectionOfInput(InputInterface $input, array $suites, array $modelNames, array $flavors): AgentEvalRunSelection
    {
        $selectionModelNames = [];
        foreach ($modelNames as $modelName) {
            $selectionModelNames[] = (string)$modelName;
        }
        $caseIds = $this->stringOption($input, 'case') !== null ? explode(',', (string)$this->stringOption($input, 'case')) : [];
        $agentEvalRunSelection = AgentEvalRunSelection::fromFilters($suites, $selectionModelNames, $flavors, $caseIds, $this->stringOption($input, 'skill'));
        $agentEvalRunSelection->judgeModelName = $this->stringOption($input, 'judge-model');
        $agentEvalRunSelection->driverModelName = $this->stringOption($input, 'driver-model');
        return $agentEvalRunSelection;
    }

    /** Closes the open row of a run that ends before its cases started (a decline, a signal): STOPPED. */
    protected function closeOpenRunBeforeCases(string $endReason): void
    {
        if ($this->openAgentEvalSuiteRun === null) {
            return;
        }
        try {
            $this->getRunJobsService()->abortRun((int)$this->openAgentEvalSuiteRun->id, $endReason, AgentEvalSuiteRun::ACTIVE_STATUSES, AgentEvalSuiteRun::STATUS_STOPPED);
        } catch (Throwable) {
            // the reaper ends it after the heartbeat age
        }
        $this->openAgentEvalSuiteRun = null;
    }

    /** The full estimate of `--dry-run`: the lines by part, the range, the skipped write cases, the cap presets, the blockers. */
    protected function writeEstimateLines(OutputInterface $output, AgentEvalRunEstimate $agentEvalRunEstimate): void
    {
        $output->writeln(sprintf(
            '<comment>Estimate: $%.2f for %d case run(s)%s%s · about %d min with %d processes</comment>',
            $agentEvalRunEstimate->costInUSD,
            $agentEvalRunEstimate->countStartedCaseRuns(),
            $agentEvalRunEstimate->rangeRunCount > 0 ? sprintf(' (former runs: $%.2f–$%.2f of %d)', (float)$agentEvalRunEstimate->rangeMinInUSD, (float)$agentEvalRunEstimate->rangeMaxInUSD, $agentEvalRunEstimate->rangeRunCount) : '',
            $agentEvalRunEstimate->skippedCaseRuns > 0 ? sprintf(', %d write case run(s) skipped here', $agentEvalRunEstimate->skippedCaseRuns) : '',
            (int)ceil($agentEvalRunEstimate->estimatedSeconds / 60),
            $agentEvalRunEstimate->maxProcesses
        ));
        foreach ($agentEvalRunEstimate->lines->getElements() as $agentEvalRunEstimateLine) {
            $output->writeln(sprintf(
                '  %-16s %-28s %4d × $%.4f = $%.4f  %s',
                $agentEvalRunEstimateLine->part,
                $agentEvalRunEstimateLine->part === AgentEvalRunEstimateLine::PART_AGENT ? ($agentEvalRunEstimateLine->modelName ?? static::DEFAULT_MODEL_LABEL) : '',
                $agentEvalRunEstimateLine->caseRuns,
                $agentEvalRunEstimateLine->unitCostInUSD,
                $agentEvalRunEstimateLine->costInUSD,
                $agentEvalRunEstimateLine->unitSource
            ));
        }
        if (!$agentEvalRunEstimate->isHistoryReadable) {
            $output->writeln('  <comment>The stored history could not be read: every unit is the default.</comment>');
        }
        $capPresetTexts = [];
        foreach ($agentEvalRunEstimate->capPresets->getElements() as $agentEvalRunCapPreset) {
            $capPresetTexts[] = sprintf('+%d %% = $%.2f', $agentEvalRunCapPreset->percentAboveEstimate, $agentEvalRunCapPreset->capInUSD);
        }
        if ($capPresetTexts !== []) {
            $output->writeln('  Cap presets: ' . implode(', ', $capPresetTexts));
        }
        foreach ($agentEvalRunEstimate->blockers->getElements() as $agentEvalRunEstimateBlocker) {
            $output->writeln('  <comment>Blocked in the admin (' . $agentEvalRunEstimateBlocker->code . '): ' . OutputFormatter::escape($agentEvalRunEstimateBlocker->message) . '</comment>');
        }
    }

    // ------------------------------------------------------------------ the plan

    /** The suites a run can plan (the planning service's, from the configuration). */
    protected function findSuiteDefinitions(): AgentEvalSuiteDefinitions
    {
        return $this->getPlanService()->getSuiteDefinitions();
    }

    /**
     * Override point: the agent model a run without `--models` takes. The default: null, the conversation's own.
     *
     * @return string|null
     */
    protected function getDefaultModelName(): ?string
    {
        return null;
    }

    /**
     * The models of the run in order: the names of `--models` (`default` = the conversation's own), else the default
     * model (null = the conversation's own).
     *
     * @param InputInterface $input
     * @return array model names; null = the conversation default
     */
    protected function parseModelNames(InputInterface $input): array
    {
        $modelsOption = $input->getOption('models');
        if ($modelsOption === null) {
            return [$this->getDefaultModelName()];
        }
        $modelNames = [];
        foreach ($this->parseList((string)$modelsOption, null, 'models') as $modelName) {
            // `default` names the conversation's own model (as a run's settings and a selection write it)
            $modelNames[] = $modelName === static::DEFAULT_MODEL_LABEL ? null : $modelName;
        }
        return $modelNames;
    }

    /**
     * Model name → whether it can see images; the conversation default (null) is the agent's default model, under ''.
     *
     * @param array $modelNames model names; null = the conversation default
     * @return bool[]
     * @throws RuntimeException for a model the catalog does not know
     */
    protected function buildVisionCapabilityByModelName(array $modelNames): array
    {
        $visionCapabilityByModelName = [];
        $aIModelsService = $this->getAIModelsService();
        foreach ($modelNames as $modelName) {
            if ($modelName === null) {
                // the conversation default: the agent's default model, filed under '' (the plan reads a null name as '')
                $defaultAgentModelName = $this->findDefaultAgentModelName();
                $defaultAIModel = $defaultAgentModelName !== null ? $aIModelsService->getAIModelByName($defaultAgentModelName) : null;
                $visionCapabilityByModelName[''] = $defaultAIModel?->hasVisionCapabilities === true;
                continue;
            }
            $aIModel = $aIModelsService->getAIModelByName($modelName);
            if ($aIModel === null) {
                throw new RuntimeException("Unknown model: $modelName");
            }
            $visionCapabilityByModelName[$modelName] = $aIModel->hasVisionCapabilities === true;
        }
        return $visionCapabilityByModelName;
    }

    /**
     * The tasks of every selected suite in the order of `$suites`: per suite its fixtures ({@see buildFixturesOfSuite()})
     * planned in the flavors it runs in (a suite that runs in none of the run's flavors is not planned).
     *
     * @param InputInterface $input
     * @param AgentEvalSuiteDefinitions $agentEvalSuiteDefinitions
     * @param string[] $suites
     * @param array $modelNames model names; null = the conversation default
     * @param string[] $flavors
     * @param bool[] $visionCapabilityByModelName
     * @return AgentEvalSuiteTasks
     */
    protected function planTasks(InputInterface $input, AgentEvalSuiteDefinitions $agentEvalSuiteDefinitions, array $suites, array $modelNames, array $flavors, array $visionCapabilityByModelName): AgentEvalSuiteTasks
    {
        $agentEvalSuitePlanService = $this->getPlanService();
        $agentEvalSuiteTasks = AgentEvalSuiteTasks::newInstance();
        foreach ($suites as $suite) {
            $agentEvalSuiteDefinition = $agentEvalSuiteDefinitions->getBySuiteName($suite);
            $plannedFlavors = $agentEvalSuiteDefinition?->buildPlannedFlavors($flavors) ?? [];
            if ($plannedFlavors === []) {
                continue;
            }
            $agentEvalFixtures = $this->buildFixturesOfSuite($agentEvalSuiteDefinition, $input);
            $agentEvalSuitePlanOptions = $this->buildPlanOptions($input, $modelNames, $plannedFlavors, $visionCapabilityByModelName);
            if ($agentEvalSuiteDefinition->taskKind === AgentEvalSuiteTask::KIND_TOOLS_CASE) {
                array_push($this->skillNotRegisteredSkipLines, ...$this->buildSkillNotRegisteredSkipLinesOfSuite($agentEvalSuiteDefinition->suiteName, $agentEvalFixtures, $agentEvalSuitePlanOptions));
                $this->rememberFixturesOfToolsSuite($agentEvalFixtures);
            }
            $tasksOfSuite = $agentEvalSuitePlanService->buildTasksOfKind($agentEvalSuiteDefinition->taskKind, $agentEvalSuiteDefinition->suiteName, $agentEvalFixtures, $agentEvalSuitePlanOptions);
            $agentEvalSuiteTasks->addTasksOf($tasksOfSuite);
        }
        return $agentEvalSuiteTasks;
    }

    /**
     * The SKIP lines of the cases of a tools suite whose fixture names a skill the application does not register
     * (`SKIP <suite> <case> skill not registered`): the planning leaves them out
     * ({@see AgentEvalSuitePlanService::isSkillOfFixtureRegistered()}); they are no failures.
     *
     * @return string[]
     */
    protected function buildSkillNotRegisteredSkipLinesOfSuite(string $suite, AgentEvalFixtures $agentEvalFixtures, AgentEvalSuitePlanOptions $agentEvalSuitePlanOptions): array
    {
        $skipLines = [];
        foreach ($agentEvalFixtures->getElements() as $agentEvalFixture) {
            if (!$agentEvalFixture->hasCases() || !$agentEvalSuitePlanOptions->matchesSkillFilter($agentEvalFixture)
                || $this->getPlanService()->isSkillOfFixtureRegistered($agentEvalFixture)) {
                continue;
            }
            foreach ($agentEvalFixture->getCases()->getElements() as $agentEvalCase) {
                if ($agentEvalSuitePlanOptions->matchesCaseFilter($agentEvalCase->getId())) {
                    $skipLines[] = sprintf(
                        '  <comment>SKIP</comment> %-10s %-44s %s (%s)',
                        $suite,
                        mb_substr($agentEvalCase->getId(), 0, 44),
                        AgentEvalToolsCommand::SKILL_NOT_REGISTERED_SKIP_REASON,
                        $agentEvalFixture->getSkillName()
                    );
                }
            }
        }
        return $skipLines;
    }

    /**
     * Override point: the fixtures a suite plans. The default: every fixture of its folder.
     *
     * @param AgentEvalSuiteDefinition $agentEvalSuiteDefinition
     * @param InputInterface $input
     * @return AgentEvalFixtures
     */
    protected function buildFixturesOfSuite(AgentEvalSuiteDefinition $agentEvalSuiteDefinition, InputInterface $input): AgentEvalFixtures
    {
        return $this->getPlanService()->findFixturesInFolder($agentEvalSuiteDefinition->fixtureFolder);
    }

    /**
     * Override point: the options one suite is planned with, created by the planning service (the application's class
     * when it has one). The default sets the vision capabilities, the job-queue cases, the skill and case filters and
     * the fallback agent space (`--agentSpaceId`, as given: the suite only forwards it, it never reads the space) and
     * the account of cases without a space (`--accountId`).
     *
     * @param InputInterface $input
     * @param array $modelNames model names; null = the conversation default
     * @param string[] $flavors the flavors the suite is planned in
     * @param bool[] $visionCapabilityByModelName
     * @return AgentEvalSuitePlanOptions
     */
    protected function buildPlanOptions(InputInterface $input, array $modelNames, array $flavors, array $visionCapabilityByModelName): AgentEvalSuitePlanOptions
    {
        $agentEvalSuitePlanOptions = $this->getPlanService()->buildPlanOptions($modelNames, $flavors);
        $agentEvalSuitePlanOptions->visionCapabilityByModelName = $visionCapabilityByModelName;
        $agentEvalSuitePlanOptions->includeAsyncOnlyCases = (bool)$input->getOption('include-async');
        $agentEvalSuitePlanOptions->skillFilter = $this->stringOption($input, 'skill');
        $agentEvalSuitePlanOptions->caseFilter = $this->stringOption($input, 'case');
        $agentSpaceIdValue = $input->hasOption(static::OPTION_AGENT_SPACE_ID) ? $input->getOption(static::OPTION_AGENT_SPACE_ID) : null;
        $agentEvalSuitePlanOptions->fallbackAgentSpaceId = is_numeric($agentSpaceIdValue) ? (int)$agentSpaceIdValue : null;
        // `--accountId`: cases without a space are planned at account level for it (forwarded to every child)
        $agentEvalSuitePlanOptions->fallbackAccountId = $this->resolveFallbackAccountId($input);
        return $agentEvalSuitePlanOptions;
    }

    /**
     * Override point: whether a write excludes every read of its agent space (`--isolate-scopes`).
     *
     * @param InputInterface $input
     * @return bool
     */
    protected function isIsolateWholeScopeRequested(InputInterface $input): bool
    {
        return (bool)$input->getOption(static::OPTION_ISOLATE_SCOPES);
    }

    /**
     * The settings of the run as the suite states them: the models, flavors, suites and arms, whether the
     * conversations are stored, the processes, the isolation, the configured reasoning effort per model and the
     * decision layer as the platform runs it.
     *
     * @param InputInterface $input
     * @param array $modelNames model names; null = the conversation default
     * @param string[] $flavors
     * @param string[] $suites
     * @param string[] $evalArms option name → value
     * @param AgentEvalSuiteSchedule $agentEvalSuiteSchedule
     * @return AgentEvalSuiteRecordSettings
     */
    protected function buildRunSettings(InputInterface $input, array $modelNames, array $flavors, array $suites, array $evalArms, AgentEvalSuiteSchedule $agentEvalSuiteSchedule): AgentEvalSuiteRecordSettings
    {
        $agentEvalSuiteRecordSettings = AgentEvalSuiteRecordSettings::forDecisionLayer(AgentEvalSuiteDecisionLayerSettings::fromDecisionModelSettings(AgentDecisionModelSettings::current()));
        $agentEvalSuiteRecordSettings->modelNames = array_map(static fn (?string $modelName): string => $modelName ?? static::DEFAULT_MODEL_LABEL, $modelNames);
        $agentEvalSuiteRecordSettings->flavors = $flavors;
        $agentEvalSuiteRecordSettings->suites = $suites;
        $agentEvalSuiteRecordSettings->arms = $evalArms;
        $agentEvalSuiteRecordSettings->persistedConversations = !(bool)$input->getOption('transient');
        $agentEvalSuiteRecordSettings->maxProcesses = $agentEvalSuiteSchedule->maxProcesses;
        $agentEvalSuiteRecordSettings->isolateWholeScope = $agentEvalSuiteSchedule->isolateWholeScope;
        $configuredReasoningEffortByModel = [];
        $aIModelsService = $this->getAIModelsService();
        foreach ($modelNames as $modelName) {
            $configuredReasoningEffortByModel[$modelName ?? static::DEFAULT_MODEL_LABEL] = $modelName !== null
                ? $aIModelsService->getAIModelByName($modelName)?->agenticUseCase?->reasoningEffort
                : null;
        }
        $agentEvalSuiteRecordSettings->configuredReasoningEffortByModel = $configuredReasoningEffortByModel;
        return $agentEvalSuiteRecordSettings;
    }

    /**
     * Override point: the label in front of the decision-layer figures of the plan.
     *
     * @return string
     */
    protected function getDecisionLayerLabel(): string
    {
        return static::DECISION_LAYER_LABEL;
    }

    /** The plan as it is printed before the run (and alone in a dry run). */
    protected function writePlan(OutputInterface $output, AgentEvalSuitePlanSummary $agentEvalSuitePlanSummary, AgentEvalSuiteRecordSettings $agentEvalSuiteRecordSettings): void
    {
        $writingTasksByLane = $agentEvalSuitePlanSummary->writingTasksByLane;
        $output->writeln(sprintf('<info>Eval suite</info> — %d case runs · models [%s] · flavors [%s]', $agentEvalSuitePlanSummary->tasks, implode(', ', $agentEvalSuiteRecordSettings->modelNames), implode(', ', $agentEvalSuiteRecordSettings->flavors)));
        $output->writeln('  suites:  ' . $this->renderCounts($agentEvalSuitePlanSummary->tasksBySuite));
        $output->writeln('  access:  ' . $this->renderCounts($agentEvalSuitePlanSummary->tasksByAccess));
        $output->writeln('  lanes:   ' . ($writingTasksByLane === [] ? 'none' : $this->renderCounts(array_slice($writingTasksByLane, 0, 8, true)) . (count($writingTasksByLane) > 8 ? sprintf(' … (%d lanes)', count($writingTasksByLane)) : '')));
        if ($agentEvalSuitePlanSummary->wavesByWaveGroup !== []) {
            $output->writeln('  waves:   ' . $this->renderCounts($agentEvalSuitePlanSummary->wavesByWaveGroup));
        }
        $output->writeln(sprintf(
            '  time:    one after the other %s · planned %s with %d processes (bound by %s)',
            $this->renderDuration($agentEvalSuitePlanSummary->sequentialWallSeconds),
            $this->renderDuration($agentEvalSuitePlanSummary->estimatedWallSeconds),
            $agentEvalSuiteRecordSettings->maxProcesses,
            $agentEvalSuitePlanSummary->boundBy
        ));
        $arms = $agentEvalSuiteRecordSettings->arms;
        $output->writeln(sprintf(
            '  effort:  %s',
            isset($arms[static::ARM_FIXED_REASONING_EFFORT])
                ? 'FIXED ' . $arms[static::ARM_FIXED_REASONING_EFFORT]
                : 'platform default — configured ' . $this->renderCounts(array_map(static fn (?string $effort): string => $effort ?? 'none', $agentEvalSuiteRecordSettings->configuredReasoningEffortByModel)) . ', the effort site may raise a turn'
        ));
        $decisionLayer = $agentEvalSuiteRecordSettings->decisionLayer;
        $output->writeln(sprintf(
            '  %-8s platform %s — %s · turn closing %s%s',
            $this->getDecisionLayerLabel() . ':',
            $decisionLayer->mode,
            $this->renderCounts($decisionLayer->siteModes),
            $decisionLayer->turnClosingMode,
            $agentEvalSuiteRecordSettings->persistedConversations ? '' : ' · <comment>TRANSIENT run: no decision site runs</comment>'
        ));
        $output->writeln('  arms:    ' . ($arms === [] ? 'none — every switch as the platform runs it' : $this->renderCounts($arms)));
        $output->writeln('');
    }

    // ------------------------------------------------------------------ the run

    /**
     * Runs the planned tasks in a new run folder, compares with the baseline, writes the record, stores the run and
     * prints the outcome.
     *
     * @return int SUCCESS when every case passed and the performance did not regress, FAILURE otherwise
     */
    protected function runSuite(
        InputInterface $input,
        OutputInterface $output,
        AgentEvalSuiteTasks $agentEvalSuiteTasks,
        AgentEvalSuiteSchedule $agentEvalSuiteSchedule,
        AgentEvalSuitePlanSummary $agentEvalSuitePlanSummary,
        AgentEvalSuiteRecordSettings $agentEvalSuiteRecordSettings
    ): int {
        $asJson = (bool)$input->getOption('json');
        $agentEvalResultFilesService = $this->getResultFilesService();
        $label = $this->stringOption($input, 'label');
        $suiteDirectory = $agentEvalResultFilesService->createSuiteRunDirectory(time(), $label);
        $baselineReference = $this->stringOption($input, 'baseline');
        $agentEvalBaselineChoice = $agentEvalResultFilesService->findBaselineChoice($baselineReference, $suiteDirectory, $agentEvalSuiteTasks);
        $baselineChoiceText = $agentEvalBaselineChoice?->describe($baselineReference !== static::BASELINE_LATEST);
        if ($baselineChoiceText !== null && !$asJson) {
            $output->writeln($baselineChoiceText);
        }
        $startedAtMicrotime = microtime(true);
        $this->startMaxDurationClock($input);
        $hostWideStopFileWarning = $this->buildHostWideStopFileWarning();
        if ($hostWideStopFileWarning !== null && !$asJson) {
            $output->writeln('<comment>' . $hostWideStopFileWarning . '</comment>');
        }
        $agentEvalSuiteRunState = AgentEvalSuiteRunState::forQueue(
            $agentEvalSuiteSchedule->orderTasksForStart($agentEvalSuiteTasks),
            $agentEvalSuiteSchedule,
            $suiteDirectory,
            $agentEvalSuiteRecordSettings->arms,
            max(0, (int)$input->getOption('head-start-seconds'))
        );
        $agentEvalSuiteRunState->maxCostInUSD = $this->resolveMaxCostInUSD($input);
        $agentEvalSuiteRunState->liveRun = $this->openAgentEvalSuiteRun;
        $agentEvalSuiteRunState->estimate = $this->openAgentEvalSuiteRun?->costEstimate;
        $this->planWriteTasksRefusedOnThisStageAsSkipped($input, $output, $agentEvalSuiteRunState);
        $this->runTasks($input, $output, $agentEvalSuiteRunState);
        $wallSeconds = (int)round(microtime(true) - $startedAtMicrotime);

        $agentEvalSuiteRecordRuns = $this->buildRecordRuns($input, $agentEvalSuiteRunState, $agentEvalBaselineChoice);
        $agentEvalSuiteRecord = AgentEvalSuiteRecord::forFinishedRun(
            (int)$startedAtMicrotime,
            $wallSeconds,
            $this->isStopRequested(),
            $agentEvalSuiteRecordSettings,
            $agentEvalSuitePlanSummary,
            $agentEvalBaselineChoice,
            $baselineChoiceText,
            $agentEvalSuiteRecordRuns
        );
        $agentEvalResultFilesService->writeRecordOfSuiteRun($suiteDirectory, $agentEvalSuiteRecord);
        $this->recordStoredRun($label, (int)$startedAtMicrotime, $agentEvalSuiteRecord, $suiteDirectory, $agentEvalSuiteRunState);
        if ($asJson) {
            $output->writeln($agentEvalResultFilesService->encodeJsonDocument($agentEvalSuiteRecord->toArray()));
        } else {
            $this->writeReport($output, $agentEvalSuiteRecord, $suiteDirectory);
        }
        if ($agentEvalSuiteRunState->budgetReachedLine !== null && $asJson) {
            $this->getErrorOutput($output)->writeln('<comment>' . ucfirst($agentEvalSuiteRunState->budgetReachedLine) . '</comment>');
        }
        if (!$agentEvalSuiteRecord->isSuccessful()) {
            // a failure or a J/NA among the cases that ran stays red; the cases not run never count
            return Command::FAILURE;
        }
        return $agentEvalSuiteRunState->budgetReachedLine !== null ? static::EXIT_BUDGET_REACHED : Command::SUCCESS;
    }

    /**
     * The write tasks this stage refuses (the setting `AI.evalSuite.allowWriteCases`, a production stage) start no
     * child: each is a SKIPPED row ("skipped: write cases not allowed here — …") at once.
     */
    protected function planWriteTasksRefusedOnThisStageAsSkipped(InputInterface $input, OutputInterface $output, AgentEvalSuiteRunState $agentEvalSuiteRunState): void
    {
        $agentEvalSuitePlanService = $this->getPlanService();
        $refusalReason = $agentEvalSuitePlanService->findStageReasonToRefuseWriteCases();
        $refusedTasks = $agentEvalSuitePlanService->buildTasksRefusedOnThisStage($agentEvalSuiteRunState->queue, $refusalReason);
        foreach ($refusedTasks->getElements() as $refusedTask) {
            $skippedRow = AgentEvalCaseRow::buildNotApplicable([], AgentEvalNotApplicableReason::buildWriteCasesNotAllowedReason((string)$refusalReason));
            $skippedRow->stampTask($refusedTask, 0.0);
            $agentEvalSuiteRunState->queue->removeTask($refusedTask);
            $agentEvalSuiteRunState->rowsByRun->addRowOfTask($refusedTask, $skippedRow);
            $agentEvalSuiteRunState->countFinishedRow($skippedRow);
            if (!(bool)$input->getOption('json')) {
                $this->writeFinishedCaseLines($output, $agentEvalSuiteRunState, $refusedTask, $skippedRow);
            }
        }
    }

    /** Starts, watches and collects the case processes until the queue is empty and nothing runs. */
    protected function runTasks(InputInterface $input, OutputInterface $output, AgentEvalSuiteRunState $agentEvalSuiteRunState): void
    {
        $this->casesStarted = true;
        while ($agentEvalSuiteRunState->hasWork()) {
            $this->applyStopRequests($input, $output, $agentEvalSuiteRunState);
            $this->collectFinishedCases($input, $output, $agentEvalSuiteRunState);
            $this->applyCostLimit($input, $output, $agentEvalSuiteRunState);
            $this->startRunnableCases($input, $agentEvalSuiteRunState);
            $this->writeProgressWhenDue($agentEvalSuiteRunState);
            usleep(static::POLL_INTERVAL_MICROSECONDS);
        }
    }

    /**
     * A `STOP` file (the run folder's or the results folder's) and a passed `--max-duration` count as the first stop signal. On a stop while cases are still queued, the queue is dropped and
     * every running case that changes no live state is ended (writes finish and restore); a stop that finds the queue
     * empty ends nothing and the running cases finish. On a second signal every running case is ended.
     */
    protected function applyStopRequests(InputInterface $input, OutputInterface $output, AgentEvalSuiteRunState $agentEvalSuiteRunState): void
    {
        $this->requestStopForStopFilesOrDeadline($agentEvalSuiteRunState->suiteDirectory);
        $this->requestStopForLiveRunWhenDue($agentEvalSuiteRunState);
        if ($this->isStopRequested() && $agentEvalSuiteRunState->queue->count() > 0) {
            if (!(bool)$input->getOption('json')) {
                $output->writeln('<comment>' . $this->describeStopRequest($agentEvalSuiteRunState->queue->count()) . '</comment>');
            }
            $this->keepDroppedQueueAsNotRun($input, $output, $agentEvalSuiteRunState);
            $agentEvalSuiteRunState->queue->clear();
            foreach ($agentEvalSuiteRunState->runningCases->getElements() as $agentEvalSuiteRunningCase) {
                if (!$agentEvalSuiteRunningCase->task->writesLiveState()) {
                    $agentEvalSuiteRunningCase->process->stop(static::STOP_TIMEOUT_SECONDS);
                }
            }
        }
        if ($this->isKillRequested()) {
            foreach ($agentEvalSuiteRunState->runningCases->getElements() as $agentEvalSuiteRunningCase) {
                $agentEvalSuiteRunningCase->process->stop(static::STOP_TIMEOUT_SECONDS);
            }
        }
    }

    /**
     * Asks the live row for a stop at most every {@see STOP_CHECK_INTERVAL_SECONDS}: a stop asked there (an operator in
     * the admin, the worker's SIGTERM) counts as a first stop signal. A failing read is skipped (the next pass reads
     * again).
     */
    protected function requestStopForLiveRunWhenDue(AgentEvalSuiteRunState $agentEvalSuiteRunState): void
    {
        if ($agentEvalSuiteRunState->liveRun === null || $this->isStopRequested()
            || microtime(true) - $agentEvalSuiteRunState->lastStopCheckAtMicrotime < static::STOP_CHECK_INTERVAL_SECONDS
        ) {
            return;
        }
        $agentEvalSuiteRunState->lastStopCheckAtMicrotime = microtime(true);
        try {
            if ($this->getRunJobsService()->isStopRequested((int)$agentEvalSuiteRunState->liveRun->id)) {
                $agentEvalSuiteRunState->stopRequestedOnLiveRun = true;
                $this->requestStop();
            }
        } catch (Throwable) {
            // the next pass asks again
        }
    }

    /**
     * Keeps every queued task of a stop as a NOT_RUN row (neither a pass nor a fail; a follow-up of the rest runs
     * them); a queued second attempt keeps its first attempt as its row, as at the cost limit.
     */
    protected function keepDroppedQueueAsNotRun(InputInterface $input, OutputInterface $output, AgentEvalSuiteRunState $agentEvalSuiteRunState): void
    {
        $runStoppedReason = AgentEvalNotApplicableReason::buildRunStoppedReason($this->describeStopReason($agentEvalSuiteRunState));
        foreach ($agentEvalSuiteRunState->queue->getElements() as $queuedTask) {
            $agentEvalSuiteRetriedCase = $agentEvalSuiteRunState->retriedCases->getByTaskId($queuedTask->taskId);
            if ($agentEvalSuiteRetriedCase !== null) {
                $firstAttemptRow = $agentEvalSuiteRetriedCase->firstAttemptRow;
                $agentEvalSuiteRunState->rowsByRun->addRowOfTask($queuedTask, $firstAttemptRow);
                $agentEvalSuiteRunState->countFinishedRow($firstAttemptRow);
                continue;
            }
            $notRunRow = AgentEvalCaseRow::buildNotApplicable([], $runStoppedReason);
            $notRunRow->stampTask($queuedTask, 0.0);
            $agentEvalSuiteRunState->rowsByRun->addRowOfTask($queuedTask, $notRunRow);
            $agentEvalSuiteRunState->countFinishedRow($notRunRow);
        }
    }

    /** Why the run stopped, as the NOT_RUN rows of its dropped queue say it. */
    protected function describeStopReason(AgentEvalSuiteRunState $agentEvalSuiteRunState): string
    {
        return match (true) {
            $this->isStoppedAtMaxDuration() => 'max duration reached',
            $agentEvalSuiteRunState->stopRequestedOnLiveRun => 'stop requested on the run',
            default => 'stop requested',
        };
    }

    /**
     * Between cases: once the whole measured cost of the run's rows reached the run's limit (`--max-cost`,
     * `AI.evalSuite.maxCostInUSD`), every queued task is kept as a row "not run" (neither a pass nor a fail, no process
     * starts for it), the line is printed and the queue is dropped; the running cases finish. The run then exits with
     * {@see EXIT_BUDGET_REACHED} when what ran passed, with a failure when a case that ran failed or is J/NA.
     */
    protected function applyCostLimit(InputInterface $input, OutputInterface $output, AgentEvalSuiteRunState $agentEvalSuiteRunState): void
    {
        if ($agentEvalSuiteRunState->maxCostInUSD === null || $agentEvalSuiteRunState->queue->count() === 0) {
            return;
        }
        $agentEvalRunCostsService = $this->getRunCostsService();
        $agentEvalRunCosts = $this->measureCostsOfRunSoFar($agentEvalSuiteRunState);
        if (!$agentEvalRunCostsService->isBudgetReached($agentEvalRunCosts, $agentEvalSuiteRunState->maxCostInUSD)) {
            return;
        }
        $agentEvalSuiteRunState->budgetReachedLine = $agentEvalRunCostsService->buildBudgetReachedLine(
            $agentEvalSuiteRunState->maxCostInUSD,
            $agentEvalRunCosts,
            $agentEvalSuiteRunState->finishedCount,
            $agentEvalSuiteRunState->totalTasks
        );
        if (!(bool)$input->getOption('json')) {
            $output->writeln('<comment>' . ucfirst($agentEvalSuiteRunState->budgetReachedLine) . '</comment>');
        }
        $budgetReachedReason = AgentEvalNotApplicableReason::buildBudgetReachedReason($agentEvalSuiteRunState->budgetReachedLine);
        foreach ($agentEvalSuiteRunState->queue->getElements() as $queuedTask) {
            $agentEvalSuiteRetriedCase = $agentEvalSuiteRunState->retriedCases->getByTaskId($queuedTask->taskId);
            if ($agentEvalSuiteRetriedCase !== null) {
                // the case ran and ended on an infrastructure error: its first attempt is its result, never "not run"
                $firstAttemptRow = $agentEvalSuiteRetriedCase->firstAttemptRow;
                $agentEvalSuiteRunState->rowsByRun->addRowOfTask($queuedTask, $firstAttemptRow);
                $agentEvalSuiteRunState->countFinishedRow($firstAttemptRow);
                if (!(bool)$input->getOption('json')) {
                    $this->writeFinishedCaseLines($output, $agentEvalSuiteRunState, $queuedTask, $firstAttemptRow);
                }
                continue;
            }
            $notRunRow = AgentEvalCaseRow::buildNotApplicable([], $budgetReachedReason);
            $notRunRow->stampTask($queuedTask, 0.0);
            $agentEvalSuiteRunState->rowsByRun->addRowOfTask($queuedTask, $notRunRow);
            $agentEvalSuiteRunState->countFinishedRow($notRunRow);
        }
        $agentEvalSuiteRunState->queue->clear();
    }

    /**
     * What the run cost so far: its rows, and the first attempts whose second attempt is still queued or running
     * (paid, in no row yet).
     */
    protected function measureCostsOfRunSoFar(AgentEvalSuiteRunState $agentEvalSuiteRunState): AgentEvalRunCosts
    {
        $agentEvalRunCosts = AgentEvalRunCosts::fromCaseRows($agentEvalSuiteRunState->rowsByRun->buildAllRows());
        $pendingTasks = $agentEvalSuiteRunState->queue->buildCopy();
        $pendingTasks->addTasksOf($agentEvalSuiteRunState->runningCases->buildTasks());
        $firstAttemptCosts = AgentEvalRunCosts::fromCaseRows($agentEvalSuiteRunState->retriedCases->buildFirstAttemptRowsOfPendingTasks($pendingTasks));
        $agentEvalRunCosts->addRunCosts($firstAttemptCosts);
        return $agentEvalRunCosts;
    }

    /**
     * Charges a case whose child left no result (killed at its ceiling, stopped, crashed): its cost is unknown, so it
     * gets {@see AgentEvalRunCostsService::chargeCaseWithoutMeasuredCost()} as its `runCosts` (the case file too), and
     * the cost limit trips on runaway cases.
     */
    protected function chargeRowWithoutResult(AgentEvalSuiteRunState $agentEvalSuiteRunState, AgentEvalSuiteTask $agentEvalSuiteTask, AgentEvalCaseRow $agentEvalCaseRow): void
    {
        $chargedRunCosts = $this->getRunCostsService()->chargeCaseWithoutMeasuredCost($this->measureCostsOfRunSoFar($agentEvalSuiteRunState));
        $agentEvalCaseRow->setValue(AgentEvalRunCosts::ROW_KEY, $chargedRunCosts->toArray());
        $this->getResultFilesService()->writeCaseFileOfSuiteTask($agentEvalSuiteRunState->suiteDirectory, $agentEvalSuiteTask, $agentEvalCaseRow);
    }

    /** Whether a finished child left a readable result file with its case row (read without consuming it). */
    protected function hasChildLeftResult(AgentEvalSuiteRunningCase $agentEvalSuiteRunningCase): bool
    {
        if (!is_file($agentEvalSuiteRunningCase->resultFile)) {
            return false;
        }
        $resultDocument = json_decode((string)file_get_contents($agentEvalSuiteRunningCase->resultFile), true);
        return is_array($resultDocument) && is_array($resultDocument['cases'][0] ?? null);
    }

    /** Collects every case whose child process ended or ran out of time: a retry, or a row of its run. */
    protected function collectFinishedCases(InputInterface $input, OutputInterface $output, AgentEvalSuiteRunState $agentEvalSuiteRunState): void
    {
        foreach ($agentEvalSuiteRunState->runningCases->getElements() as $agentEvalSuiteRunningCase) {
            $timedOut = false;
            try {
                if ($agentEvalSuiteRunningCase->process->isRunning()) {
                    $agentEvalSuiteRunningCase->process->checkTimeout();
                    continue;
                }
            } catch (ProcessTimedOutException) {
                $timedOut = true;
            }
            $childLeftResult = $this->hasChildLeftResult($agentEvalSuiteRunningCase);
            // a child the stop ended before it left a result did not run its case: NOT_RUN, never an error
            $endedByStop = !$timedOut && !$childLeftResult && $this->isStopRequested();
            $agentEvalCaseRow = $endedByStop
                ? $this->collectRowOfCaseEndedByStop($agentEvalSuiteRunState, $agentEvalSuiteRunningCase, $agentEvalSuiteRunningCase->getRunSeconds(microtime(true)))
                : $this->collectRow($agentEvalSuiteRunningCase, $timedOut, $agentEvalSuiteRunningCase->getRunSeconds(microtime(true)), $agentEvalSuiteRunState->suiteDirectory);
            $finishedTask = $agentEvalSuiteRunningCase->task;
            $agentEvalSuiteRunState->runningCases->remove($agentEvalSuiteRunningCase);
            if (!$endedByStop && !$childLeftResult && !is_array($agentEvalCaseRow->getValue(AgentEvalRunCosts::ROW_KEY))) {
                $this->chargeRowWithoutResult($agentEvalSuiteRunState, $finishedTask, $agentEvalCaseRow);
            }
            if ($this->queueRetryOfCase($input, $output, $agentEvalSuiteRunState, $finishedTask, $agentEvalCaseRow)) {
                continue;
            }
            $this->keepRowOfCase($input, $output, $agentEvalSuiteRunState, $finishedTask, $agentEvalCaseRow);
        }
    }

    /**
     * The row of a finished child: its result file's first case, else a failed row with the reason (timed out,
     * stopped, no result); the harness lines of its error output, the task's own facts; written with its message trace
     * as the case file, returned without it.
     */
    protected function collectRow(AgentEvalSuiteRunningCase $agentEvalSuiteRunningCase, bool $timedOut, float $processSeconds, string $suiteDirectory): AgentEvalCaseRow
    {
        $agentEvalResultFilesService = $this->getResultFilesService();
        $agentEvalSuiteTask = $agentEvalSuiteRunningCase->task;
        $this->cleanUpWorkspaceOfChildThatDidNotEndOnItsOwn($agentEvalSuiteRunningCase, $timedOut);
        $agentEvalCaseRow = $agentEvalResultFilesService->findCaseRowOfChildResultFile($agentEvalSuiteRunningCase->resultFile)
            ?? AgentEvalCaseRow::buildFailedWithError([], $this->describeMissingResult($agentEvalSuiteRunningCase, $timedOut));
        $agentEvalCaseRow->removeEmptyError();
        // what the harness did around the agent (setup, capture, restore, after): a refused restore leaves the agent
        // space changed for the next case, so it belongs to the row
        $agentEvalCaseRow->recordHarnessLogOfErrorOutput($this->readErrorOutputOf($agentEvalSuiteRunningCase->process));
        $agentEvalCaseRow->stampTask($agentEvalSuiteTask, $processSeconds);
        $agentEvalResultFilesService->writeCaseFileOfSuiteTask($suiteDirectory, $agentEvalSuiteTask, $agentEvalCaseRow);
        $agentEvalCaseRow->removeKey('messages');
        return $agentEvalCaseRow;
    }

    /** A child that did not end on its own (killed at its ceiling, stopped, crashed) skipped its case's clean-up: it runs here. */
    protected function cleanUpWorkspaceOfChildThatDidNotEndOnItsOwn(AgentEvalSuiteRunningCase $agentEvalSuiteRunningCase, bool $timedOut): void
    {
        if ($agentEvalSuiteRunningCase->workspaceKey === null || (!$timedOut && $agentEvalSuiteRunningCase->process->getExitCode() === 0)) {
            return;
        }
        /** @var AgentEvalRunnerService $agentEvalRunnerService */
        $agentEvalRunnerService = DDDService::instance()->getService(AgentEvalRunnerService::class);
        $agentEvalRunnerService->cleanUpWorkspaceOfEndedChild($agentEvalSuiteRunningCase->workspaceKey, $this->getProgressReporter());
    }

    /**
     * The row of a case whose child the stop ended before it left a result: NOT_RUN with the reason "run stopped"
     * (neither a pass nor a fail, and a rest run of the run runs it again), the harness lines of its error output, the
     * task's own facts; written as the case file. It carries no cost: the child's cost was never measured, and the
     * default unit is charged only to a case that ended without a result on its own (ceiling, crash).
     */
    protected function collectRowOfCaseEndedByStop(AgentEvalSuiteRunState $agentEvalSuiteRunState, AgentEvalSuiteRunningCase $agentEvalSuiteRunningCase, float $processSeconds): AgentEvalCaseRow
    {
        $agentEvalSuiteTask = $agentEvalSuiteRunningCase->task;
        $this->cleanUpWorkspaceOfChildThatDidNotEndOnItsOwn($agentEvalSuiteRunningCase, false);
        $agentEvalCaseRow = AgentEvalCaseRow::buildNotApplicable(
            [],
            AgentEvalNotApplicableReason::buildRunStoppedReason($this->describeStopReason($agentEvalSuiteRunState) . ', ended while it ran')
        );
        $agentEvalCaseRow->recordHarnessLogOfErrorOutput($this->readErrorOutputOf($agentEvalSuiteRunningCase->process));
        $agentEvalCaseRow->stampTask($agentEvalSuiteTask, $processSeconds);
        $this->getResultFilesService()->writeCaseFileOfSuiteTask($agentEvalSuiteRunState->suiteDirectory, $agentEvalSuiteTask, $agentEvalCaseRow);
        $agentEvalCaseRow->removeKey('messages');
        return $agentEvalCaseRow;
    }

    /** Why a child left no result: it ran out of time, the run was stopped, or it ended without one (its error tail). */
    protected function describeMissingResult(AgentEvalSuiteRunningCase $agentEvalSuiteRunningCase, bool $timedOut): string
    {
        $agentEvalSuiteTask = $agentEvalSuiteRunningCase->task;
        if ($timedOut) {
            return "the case's child process exceeded its {$agentEvalSuiteTask->timeoutSeconds}s ceiling and was ended (raise the case's timeoutSeconds when the flow is legitimately that long)";
        }
        if ($this->isStopRequested()) {
            return 'ended by the stop request';
        }
        $process = $agentEvalSuiteRunningCase->process;
        $childOutput = '';
        try {
            $childOutput = trim($process->getErrorOutput()) !== '' ? $process->getErrorOutput() : $process->getOutput();
        } catch (Throwable) {
            // the output of a killed process may be unreadable: the reason stands on its own
        }
        return 'the child process left no result (exit code ' . ($process->getExitCode() ?? '?') . '): '
            . mb_substr(trim((string)preg_replace('/\s+/', ' ', $childOutput)), -static::CHILD_ERROR_TAIL_LENGTH);
    }

    /** The error output of a child; empty when it cannot be read. */
    protected function readErrorOutputOf(Process $process): string
    {
        try {
            return $process->getErrorOutput();
        } catch (Throwable) {
            return '';
        }
    }

    /**
     * Override point: the texts that mark an infrastructure error (the case runs once more).
     *
     * @return string[]
     */
    protected function getRetriedInfrastructureErrors(): array
    {
        return static::RETRIED_INFRASTRUCTURE_ERRORS;
    }

    /**
     * Queues the task once more at the head of the queue when its row ended on an infrastructure error, it was not
     * retried before, no stop was asked for and no restore step was refused (a second attempt on a changed agent space
     * could pass). Prints the `RETRY` line.
     *
     * @return bool whether the task runs once more
     */
    protected function queueRetryOfCase(InputInterface $input, OutputInterface $output, AgentEvalSuiteRunState $agentEvalSuiteRunState, AgentEvalSuiteTask $agentEvalSuiteTask, AgentEvalCaseRow $agentEvalCaseRow): bool
    {
        $infrastructureError = $agentEvalCaseRow->findInfrastructureError($this->getRetriedInfrastructureErrors());
        if ($infrastructureError === null
            || $agentEvalSuiteRunState->retriedCases->getByTaskId($agentEvalSuiteTask->taskId) !== null
            || $this->isStopRequested()
            || $agentEvalCaseRow->isRestoreFailed()
        ) {
            return false;
        }
        $agentEvalSuiteRetriedCase = AgentEvalSuiteRetriedCase::forFirstAttempt($agentEvalSuiteTask->taskId, $infrastructureError, $agentEvalCaseRow);
        $agentEvalSuiteRunState->retriedCases->add($agentEvalSuiteRetriedCase);
        $agentEvalSuiteRunState->queue->prependTask($agentEvalSuiteTask);
        if (!(bool)$input->getOption('json')) {
            $output->writeln(sprintf('  <comment>RETRY</comment> %-7s %-10s %-44s <fg=gray>%s</>', $agentEvalSuiteTask->flavor, $agentEvalSuiteTask->suite, mb_substr($agentEvalSuiteTask->caseId, 0, 44), $infrastructureError));
        }
        return true;
    }

    /** Keeps the row of a finished task in its run (a second attempt carries its first), counts it and prints its line. */
    protected function keepRowOfCase(InputInterface $input, OutputInterface $output, AgentEvalSuiteRunState $agentEvalSuiteRunState, AgentEvalSuiteTask $agentEvalSuiteTask, AgentEvalCaseRow $agentEvalCaseRow): void
    {
        $agentEvalSuiteRetriedCase = $agentEvalSuiteRunState->retriedCases->getByTaskId($agentEvalSuiteTask->taskId);
        if ($agentEvalSuiteRetriedCase !== null) {
            $agentEvalCaseRow->markAsRetriedAfter($agentEvalSuiteRetriedCase->infrastructureError, $agentEvalSuiteRetriedCase->firstAttemptRow);
            $this->getResultFilesService()->stampRetryOnCaseFileOfSuiteTask($agentEvalSuiteRunState->suiteDirectory, $agentEvalSuiteTask, $agentEvalSuiteRetriedCase->infrastructureError);
        }
        $agentEvalSuiteRunState->rowsByRun->addRowOfTask($agentEvalSuiteTask, $agentEvalCaseRow);
        $agentEvalSuiteRunState->countFinishedRow($agentEvalCaseRow);
        if (!(bool)$input->getOption('json')) {
            $this->writeFinishedCaseLines($output, $agentEvalSuiteRunState, $agentEvalSuiteTask, $agentEvalCaseRow);
        }
    }

    /** The line of a finished case with its first failures, its error or why it does not apply. */
    protected function writeFinishedCaseLines(OutputInterface $output, AgentEvalSuiteRunState $agentEvalSuiteRunState, AgentEvalSuiteTask $agentEvalSuiteTask, AgentEvalCaseRow $agentEvalCaseRow): void
    {
        $output->writeln(sprintf(
            '  %s %-7s %-10s %-44s %5.0f s%s  <fg=gray>[%d/%d · %d running · %d queued]</>',
            match (true) {
                $agentEvalCaseRow->isSkipped() => '<comment>SKIP</comment>',
                $agentEvalCaseRow->isJudgeUnavailable() => '<comment>J/NA</comment>',
                $agentEvalCaseRow->isNotApplicable() => '<comment>N/A </comment>',
                $agentEvalCaseRow->isPassed() => '<info>PASS</info>',
                $agentEvalCaseRow->getValue('error') !== null => '<error>ERR </error>',
                default => '<error>FAIL</error>',
            },
            $agentEvalSuiteTask->flavor,
            $agentEvalSuiteTask->suite,
            mb_substr($agentEvalSuiteTask->caseId, 0, 44),
            $agentEvalCaseRow->getProcessSeconds(),
            $agentEvalCaseRow->hasPerformance() ? sprintf(' · %d calls · %d turns', (int)$agentEvalCaseRow->getPerformanceNumber('modelCalls'), (int)$agentEvalCaseRow->getPerformanceNumber('ownerTurns')) : '',
            $agentEvalSuiteRunState->finishedCount,
            $agentEvalSuiteRunState->totalTasks,
            $agentEvalSuiteRunState->runningCases->count(),
            $agentEvalSuiteRunState->queue->count()
        ));
        foreach (array_slice((array)($agentEvalCaseRow->getValue('failures') ?? []), 0, 3) as $failure) {
            $output->writeln('         <fg=red>✗ ' . mb_substr((string)$failure, 0, static::CASE_LINE_TEXT_LENGTH) . '</>');
        }
        if ($agentEvalCaseRow->getValue('error') !== null) {
            $output->writeln('         <fg=red>! ' . mb_substr((string)$agentEvalCaseRow->getValue('error'), 0, static::CASE_LINE_TEXT_LENGTH) . '</>');
        }
        if ($agentEvalCaseRow->isNotApplicable()) {
            $output->writeln('         <fg=gray>' . mb_substr($agentEvalCaseRow->getNotApplicableDetail(), 0, static::CASE_LINE_TEXT_LENGTH) . '</>');
        }
    }

    /**
     * Starts what may start: the first case alone (head start), afterwards one start per stagger interval (every
     * runnable task at once without one).
     */
    protected function startRunnableCases(InputInterface $input, AgentEvalSuiteRunState $agentEvalSuiteRunState): void
    {
        if (!$agentEvalSuiteRunState->isStartDue(microtime(true))) {
            return;
        }
        $runnableTasks = $agentEvalSuiteRunState->schedule->selectRunnableTasks($agentEvalSuiteRunState->queue, $agentEvalSuiteRunState->runningCases->buildTasks());
        $startingTasks = $runnableTasks->getElements();
        if ($agentEvalSuiteRunState->startsOneAtATime()) {
            $startingTasks = array_slice($startingTasks, 0, 1);
        }
        foreach ($startingTasks as $agentEvalSuiteTask) {
            $this->startCase($input, $agentEvalSuiteRunState, $agentEvalSuiteTask);
        }
    }

    /** Starts the child process of one task and moves the task from the queue to the running cases. */
    protected function startCase(InputInterface $input, AgentEvalSuiteRunState $agentEvalSuiteRunState, AgentEvalSuiteTask $agentEvalSuiteTask): void
    {
        $resultFile = $this->getResultFilesService()->prepareChildResultFileOfSuiteTask($agentEvalSuiteRunState->suiteDirectory, $agentEvalSuiteTask);
        $processArguments = $this->buildProcessArguments($agentEvalSuiteTask, $input, $resultFile, $agentEvalSuiteRunState->arms);
        // a tools case runs in its own eval workspace: the key's run token comes from here, so a child killed at its
        // ceiling or on a stop can be cleaned up after it (collectRow())
        $workspaceRunToken = $agentEvalSuiteTask->kind === AgentEvalSuiteTask::KIND_TOOLS_CASE ? AgentEvalRunnerService::buildWorkspaceRunToken() : null;
        if ($workspaceRunToken !== null) {
            $processArguments[] = '--workspace-token=' . $workspaceRunToken;
        }
        $process = new Process($processArguments, DDDService::instance()->getRootDir());
        $process->setTimeout((float)$agentEvalSuiteTask->timeoutSeconds);
        $process->start();
        $agentEvalSuiteRunningCase = AgentEvalSuiteRunningCase::forStartedProcess($agentEvalSuiteTask, $process, microtime(true), $resultFile);
        if ($workspaceRunToken !== null) {
            /** @var AgentEvalRunnerService $agentEvalRunnerService */
            $agentEvalRunnerService = DDDService::instance()->getService(AgentEvalRunnerService::class);
            $agentEvalSuiteRunningCase->workspaceKey = $agentEvalRunnerService->buildWorkspaceKeyOfCase($agentEvalSuiteTask->caseId, null, $workspaceRunToken);
        }
        $agentEvalSuiteRunState->runningCases->add($agentEvalSuiteRunningCase);
        $agentEvalSuiteRunState->queue->removeTask($agentEvalSuiteTask);
        $agentEvalSuiteRunState->recordStart(microtime(true));
    }

    /** Rewrites the progress file every {@see PROGRESS_INTERVAL_SECONDS}. */
    protected function writeProgressWhenDue(AgentEvalSuiteRunState $agentEvalSuiteRunState): void
    {
        if (microtime(true) - $agentEvalSuiteRunState->lastProgressAtMicrotime < static::PROGRESS_INTERVAL_SECONDS) {
            return;
        }
        $agentEvalSuiteRunState->lastProgressAtMicrotime = microtime(true);
        $agentEvalSuiteProgress = AgentEvalSuiteProgress::takenAt(time());
        $agentEvalSuiteProgress->total = $agentEvalSuiteRunState->totalTasks;
        $agentEvalSuiteProgress->finished = $agentEvalSuiteRunState->finishedCount;
        $agentEvalSuiteProgress->passed = $agentEvalSuiteRunState->passedCount;
        $agentEvalSuiteProgress->notApplicable = $agentEvalSuiteRunState->notApplicableCount;
        $agentEvalSuiteProgress->queued = $agentEvalSuiteRunState->queue->count();
        $agentEvalSuiteProgress->runningTasks = $agentEvalSuiteRunState->runningCases->buildRunningTasks(microtime(true));
        $this->getResultFilesService()->writeProgressOfSuiteRun($agentEvalSuiteRunState->suiteDirectory, $agentEvalSuiteProgress);
        $this->writeLiveRunProgress($agentEvalSuiteRunState, AgentEvalSuiteRun::STATUS_RUNNING);
    }

    /**
     * With a live row: appends the case rows not stored yet and writes the heartbeat and the progress, together and
     * only while the row is still active ({@see AgentEvalSuiteRunsService::appendCasesAndProgressWhileRunIsActive()}):
     * a row the reaper or a released slot closed gets nothing more. Best effort: a failing write is skipped (the next
     * pass writes again; the rows stay pending).
     */
    protected function writeLiveRunProgress(AgentEvalSuiteRunState $agentEvalSuiteRunState, string $phase): void
    {
        if ($agentEvalSuiteRunState->liveRun === null) {
            return;
        }
        try {
            $pendingRows = $this->buildPendingRowsOfLiveRun($agentEvalSuiteRunState);
            if ($this->getSuiteRunsService()->appendCasesAndProgressWhileRunIsActive(
                $agentEvalSuiteRunState->liveRun,
                $pendingRows,
                $this->buildLiveRunProgress($agentEvalSuiteRunState, $phase)
            )) {
                $this->markRowsAsStoredOnLiveRun($agentEvalSuiteRunState, $pendingRows);
            }
        } catch (Throwable) {
            // the next pass writes again
        }
    }

    /** The rows of the run not stored on the live row yet. */
    protected function buildPendingRowsOfLiveRun(AgentEvalSuiteRunState $agentEvalSuiteRunState): AgentEvalCaseRows
    {
        $pendingRows = AgentEvalCaseRows::newInstance();
        foreach ($agentEvalSuiteRunState->rowsByRun->buildAllRows()->getElements() as $agentEvalCaseRow) {
            if (!isset($agentEvalSuiteRunState->storedRowObjectIds[spl_object_id($agentEvalCaseRow)])) {
                $pendingRows->add($agentEvalCaseRow);
            }
        }
        return $pendingRows;
    }

    /** Rows written on the live row count as stored. */
    protected function markRowsAsStoredOnLiveRun(AgentEvalSuiteRunState $agentEvalSuiteRunState, AgentEvalCaseRows $storedRows): void
    {
        foreach ($storedRows->getElements() as $storedRow) {
            $agentEvalSuiteRunState->storedRowObjectIds[spl_object_id($storedRow)] = true;
        }
    }

    /**
     * The progress of the live row: the counts per verdict of the rows so far (finished = the rows with a verdict, not
     * the ones not run or skipped), what runs and waits, the cost so far
     * (measured plus charged, as the cap is checked) by part, and the projection: the cost so far plus the estimate's
     * mean unit for every case run not finished.
     */
    protected function buildLiveRunProgress(AgentEvalSuiteRunState $agentEvalSuiteRunState, string $phase): AgentEvalSuiteRunProgress
    {
        $agentEvalSuiteRunProgress = AgentEvalSuiteRunProgress::newInstance();
        $agentEvalSuiteRunProgress->takenAt = DateTime::fromTimestamp(time());
        $agentEvalSuiteRunProgress->takenAt->setTimezone(new \DateTimeZone('UTC'));
        $agentEvalSuiteRunProgress->phase = $phase;
        $agentEvalSuiteRunProgress->casesPlanned = $agentEvalSuiteRunState->totalTasks;
        foreach ($agentEvalSuiteRunState->rowsByRun->buildAllRows()->getElements() as $agentEvalCaseRow) {
            $verdict = AgentEvalSuiteCase::fromEvalCaseRow($agentEvalCaseRow)->verdict;
            // finished = ended with a verdict; a case run not run or skipped is counted apart, never as finished
            if ($verdict !== AgentEvalSuiteCase::VERDICT_NOT_RUN && $verdict !== AgentEvalSuiteCase::VERDICT_SKIPPED) {
                $agentEvalSuiteRunProgress->casesFinished++;
            }
            match ($verdict) {
                AgentEvalSuiteCase::VERDICT_PASS => $agentEvalSuiteRunProgress->casesPassed++,
                AgentEvalSuiteCase::VERDICT_ERROR => $agentEvalSuiteRunProgress->casesErrored++,
                AgentEvalSuiteCase::VERDICT_NOT_APPLICABLE => $agentEvalSuiteRunProgress->casesNotApplicable++,
                AgentEvalSuiteCase::VERDICT_NOT_RUN => $agentEvalSuiteRunProgress->casesNotRun++,
                AgentEvalSuiteCase::VERDICT_SKIPPED => $agentEvalSuiteRunProgress->casesSkipped++,
                AgentEvalSuiteCase::VERDICT_NO_VERDICT => $agentEvalSuiteRunProgress->casesWithoutVerdict++,
                default => $agentEvalSuiteRunProgress->casesFailed++,
            };
        }
        $agentEvalSuiteRunProgress->casesQueued = $agentEvalSuiteRunState->queue->count();
        $agentEvalSuiteRunProgress->casesRunning = $agentEvalSuiteRunState->runningCases->count();
        foreach ($agentEvalSuiteRunState->runningCases->buildTasks()->getElements() as $runningTask) {
            $runningCaseRun = AgentEvalRunSelectedCaseRun::forTask($runningTask);
            $agentEvalSuiteRunProgress->runningCaseRuns->add($runningCaseRun);
        }
        foreach ($agentEvalSuiteRunState->queue->getElements() as $queuedTask) {
            $queuedCaseRun = AgentEvalRunSelectedCaseRun::forTask($queuedTask);
            $agentEvalSuiteRunProgress->queuedCaseRuns->add($queuedCaseRun);
        }
        $agentEvalRunCosts = $this->measureCostsOfRunSoFar($agentEvalSuiteRunState);
        $agentEvalSuiteRunProgress->runCosts = $agentEvalRunCosts;
        $agentEvalSuiteRunProgress->costSoFarInUSD = round($agentEvalRunCosts->getTotalCostUsd(), 6);
        $agentEvalSuiteRunProgress->chargedCostInUSD = round($agentEvalRunCosts->chargedCostUsd, 6);
        $agentEvalSuiteRunProgress->maxCostInUSD = $agentEvalSuiteRunState->maxCostInUSD;
        $agentEvalRunEstimate = $agentEvalSuiteRunState->estimate;
        if ($agentEvalRunEstimate !== null && $agentEvalRunEstimate->countStartedCaseRuns() > 0) {
            $meanUnitInUSD = $agentEvalRunEstimate->costInUSD / $agentEvalRunEstimate->countStartedCaseRuns();
            $agentEvalSuiteRunProgress->projectedCostInUSD = round(
                $agentEvalSuiteRunProgress->costSoFarInUSD + $meanUnitInUSD * ($agentEvalSuiteRunProgress->casesQueued + $agentEvalSuiteRunProgress->casesRunning),
                6
            );
        }
        return $agentEvalSuiteRunProgress;
    }

    // ------------------------------------------------------------------ the child processes

    /**
     * Override point: the command a child of a task of kind `$kind` runs.
     *
     * @param string $kind
     * @return string
     * @throws InvalidArgumentException for a kind without a child command
     */
    protected function getChildCommandNameOfKind(string $kind): string
    {
        return match ($kind) {
            AgentEvalSuiteTask::KIND_TOOLS_CASE => static::CHILD_COMMAND_TOOLS_CASE,
            AgentEvalSuiteTask::KIND_SELECTION_CASE => static::CHILD_COMMAND_SELECTION_CASE,
            AgentEvalSuiteTask::KIND_RECALL_CASE => static::CHILD_COMMAND_RECALL_CASE,
            default => throw new InvalidArgumentException("No child command for the task kind $kind"),
        };
    }

    /**
     * The command line of one case's child process: the case, its fixture and result file, the model, the budget; a
     * recall case adds `--json` only (it seeds and stores on its own, it takes no arms); a tools or selection case adds
     * `--json`, whether its conversations are stored and the scope options as given; a tools case the switches of the
     * tools command; then the application's arguments, the judge's models and the arms.
     *
     * @param AgentEvalSuiteTask $agentEvalSuiteTask
     * @param InputInterface $input
     * @param string $resultFile the file the child writes its result to
     * @param string[] $evalArms option name → value
     * @return string[]
     */
    protected function buildProcessArguments(AgentEvalSuiteTask $agentEvalSuiteTask, InputInterface $input, string $resultFile, array $evalArms): array
    {
        $processArguments = array_merge(
            $this->buildChildConsoleCommandLine($this->getChildCommandNameOfKind($agentEvalSuiteTask->kind)),
            ['--case=' . $agentEvalSuiteTask->caseId, '--fixture=' . $agentEvalSuiteTask->fixturePath, '--result-file=' . $resultFile]
        );
        if ($agentEvalSuiteTask->modelName !== null) {
            $processArguments[] = '--model=' . $agentEvalSuiteTask->modelName;
        }
        $processArguments = array_merge($processArguments, $this->buildBudgetArgumentsForChild($input));
        if ($agentEvalSuiteTask->kind === AgentEvalSuiteTask::KIND_RECALL_CASE) {
            return array_merge($processArguments, ['--json']);
        }
        if ($agentEvalSuiteTask->kind === AgentEvalSuiteTask::KIND_TOOLS_CASE || $agentEvalSuiteTask->kind === AgentEvalSuiteTask::KIND_SELECTION_CASE) {
            $processArguments[] = '--json';
            $processArguments[] = (bool)$input->getOption('transient') ? '--transient' : '--persist-conversations';
            $processArguments = array_merge($processArguments, $this->buildScopeArgumentsForChild($input));
        }
        if ($agentEvalSuiteTask->kind === AgentEvalSuiteTask::KIND_TOOLS_CASE) {
            $processArguments[] = '--no-save';
            $processArguments[] = '--no-prune';
            if ((bool)$input->getOption('include-async')) {
                $processArguments[] = '--include-async';
            }
            if ($agentEvalSuiteTask->flavor === AgentEvalSuiteTask::FLAVOR_JUDGE) {
                $processArguments[] = '--judge';
            }
        }
        $processArguments = array_merge($processArguments, $this->buildApplicationArgumentsOfTask($agentEvalSuiteTask, $input, $resultFile));
        if ($agentEvalSuiteTask->flavor === AgentEvalSuiteTask::FLAVOR_JUDGE) {
            foreach (['judge-model', 'driver-model'] as $modelOptionName) {
                $modelOptionValue = $this->stringOption($input, $modelOptionName);
                if ($modelOptionValue !== null) {
                    $processArguments[] = '--' . $modelOptionName . '=' . $modelOptionValue;
                }
            }
        }
        return array_merge($processArguments, static::buildEvalArmArguments($evalArms));
    }

    /**
     * Override point: the arguments a child of the application's own kind gets after the module's (before the judge's
     * models and the arms). The default: none.
     *
     * @param AgentEvalSuiteTask $agentEvalSuiteTask
     * @param InputInterface $input
     * @param string $resultFile
     * @return string[]
     */
    protected function buildApplicationArgumentsOfTask(AgentEvalSuiteTask $agentEvalSuiteTask, InputInterface $input, string $resultFile): array
    {
        return [];
    }

    // ------------------------------------------------------------------ the record

    /**
     * Per run (in the order its first case finished): the run summary written to `<model>-<flavor>/_summary.json` and
     * the comparison with the baseline run's summary of the same folder.
     */
    protected function buildRecordRuns(InputInterface $input, AgentEvalSuiteRunState $agentEvalSuiteRunState, ?AgentEvalBaselineChoice $agentEvalBaselineChoice): AgentEvalSuiteRecordRuns
    {
        $toleranceOption = $input->getOption('performance-tolerance');
        $tolerancePercent = is_numeric($toleranceOption) ? (float)$toleranceOption : AgentEvalBaselineComparison::DEFAULT_TOLERANCE_PERCENT;
        $agentEvalResultFilesService = $this->getResultFilesService();
        $agentEvalSuiteRecordRuns = AgentEvalSuiteRecordRuns::newInstance();
        foreach ($agentEvalSuiteRunState->rowsByRun->getElements() as $agentEvalCaseRowsOfRun) {
            // each case ran in a child of its own: the comparisons between cases need all rows of the run
            $performanceComparisonLines = $this->applyPerformanceComparisonsOfRunRows($agentEvalCaseRowsOfRun->caseRows);
            $agentEvalRunSummary = AgentEvalRunSummary::buildForSuite($agentEvalCaseRowsOfRun->caseRows, $agentEvalCaseRowsOfRun->modelName, $agentEvalCaseRowsOfRun->flavor, $agentEvalSuiteRunState->arms);
            $agentEvalResultFilesService->writeRunSummaryOfSuiteRun($agentEvalSuiteRunState->suiteDirectory, $agentEvalCaseRowsOfRun->modelName, $agentEvalCaseRowsOfRun->flavor, $agentEvalRunSummary);
            $agentEvalBaselineComparison = $this->buildBaselineComparison($agentEvalBaselineChoice, $agentEvalCaseRowsOfRun, $agentEvalRunSummary, $tolerancePercent);
            $agentEvalSuiteRecordRun = AgentEvalSuiteRecordRun::forRun($agentEvalCaseRowsOfRun->runKey, $agentEvalRunSummary, $agentEvalBaselineComparison);
            $agentEvalSuiteRecordRun->performanceComparisonLines = $performanceComparisonLines;
            $agentEvalSuiteRecordRuns->add($agentEvalSuiteRecordRun);
        }
        return $agentEvalSuiteRecordRuns;
    }

    /** Keeps the fixtures of a planned tools suite for the comparisons between its cases. */
    protected function rememberFixturesOfToolsSuite(AgentEvalFixtures $agentEvalFixtures): void
    {
        $this->plannedToolsFixtures ??= AgentEvalFixtures::newInstance();
        foreach ($agentEvalFixtures->getElements() as $agentEvalFixture) {
            $this->plannedToolsFixtures->add($agentEvalFixture);
        }
    }

    /**
     * Applies the comparisons between cases (`expect.performance.lowerThanCase`, {@see AgentEvalPerformanceComparison})
     * to all rows of one run (one model in one flavor), means over the repetitions of `--repeat`: a case whose figure is
     * not lower fails (and with it the suite). Returns one line per compared figure for the report.
     *
     * @return string[]
     */
    protected function applyPerformanceComparisonsOfRunRows(AgentEvalCaseRows $agentEvalCaseRows): array
    {
        if ($this->plannedToolsFixtures === null) {
            return [];
        }
        return AgentEvalPerformanceComparison::applyComparisonsOfFixturesToRows($this->plannedToolsFixtures, $agentEvalCaseRows);
    }

    /** The comparison of a run with the baseline run's summary of its folder; null without a baseline or such a summary. */
    protected function buildBaselineComparison(?AgentEvalBaselineChoice $agentEvalBaselineChoice, AgentEvalCaseRowsOfRun $agentEvalCaseRowsOfRun, AgentEvalRunSummary $agentEvalRunSummary, float $tolerancePercent): ?AgentEvalBaselineComparison
    {
        if ($agentEvalBaselineChoice?->directory === null) {
            return null;
        }
        $baselineRunSummary = $this->getResultFilesService()->findBaselineRunSummary($agentEvalBaselineChoice->directory, $agentEvalCaseRowsOfRun->modelName, $agentEvalCaseRowsOfRun->flavor);
        if ($baselineRunSummary === null) {
            return null;
        }
        return AgentEvalBaselineComparison::compareCaseRows($agentEvalRunSummary->caseRows, $baselineRunSummary->caseRows, $tolerancePercent);
    }

    /** The run's record in the database, for readers without this host's files; best effort, prints nothing. */
    protected function recordStoredRun(?string $label, int $startedAtTimestamp, AgentEvalSuiteRecord $agentEvalSuiteRecord, string $suiteDirectory, AgentEvalSuiteRunState $agentEvalSuiteRunState): void
    {
        $agentEvalSuiteRunsService = $this->getSuiteRunsService();
        if ($agentEvalSuiteRunState->liveRun !== null) {
            // the rows not stored yet go with the close: a row closed meanwhile by the reaper or a released slot gets
            // neither (the first close wins)
            $pendingRows = $this->buildPendingRowsOfLiveRun($agentEvalSuiteRunState);
            if ($agentEvalSuiteRunsService->closeSuiteRun(
                $agentEvalSuiteRunState->liveRun,
                $agentEvalSuiteRunState->rowsByRun->buildAllRows(),
                $this->isStopRequested() ? AgentEvalSuiteRun::STATUS_STOPPED : AgentEvalSuiteRun::STATUS_FINISHED,
                $this->findEndReasonOfRun($agentEvalSuiteRunState),
                AgentEvalStoredRunOptions::forSuiteRecord($agentEvalSuiteRecord),
                basename($suiteDirectory),
                $this->buildLiveRunProgress($agentEvalSuiteRunState, AgentEvalSuiteRun::STATUS_FINISHED),
                $pendingRows
            )) {
                $this->markRowsAsStoredOnLiveRun($agentEvalSuiteRunState, $pendingRows);
            }
            $this->openAgentEvalSuiteRun = null;
            return;
        }
        $agentEvalSuiteRunsService->recordSuiteRun(
            (string)$this->getName(),
            $label,
            $startedAtTimestamp,
            AgentEvalStoredRunOptions::forSuiteRecord($agentEvalSuiteRecord),
            basename($suiteDirectory),
            $agentEvalSuiteRunState->rowsByRun->buildAllRows()
        );
    }

    /** Why the run ended: max duration, a stop, the cost cap, or every case ran. */
    protected function findEndReasonOfRun(AgentEvalSuiteRunState $agentEvalSuiteRunState): string
    {
        return match (true) {
            $this->isStoppedAtMaxDuration() => AgentEvalSuiteRun::END_REASON_MAX_DURATION,
            $this->isStopRequested() => AgentEvalSuiteRun::END_REASON_STOPPED_BY_USER,
            $agentEvalSuiteRunState->budgetReachedLine !== null => AgentEvalSuiteRun::END_REASON_CAP_REACHED,
            default => AgentEvalSuiteRun::END_REASON_COMPLETED,
        };
    }

    // ------------------------------------------------------------------ the report

    /** The end-of-run report: per run its figures, then the two verdicts and the times. */
    protected function writeReport(OutputInterface $output, AgentEvalSuiteRecord $agentEvalSuiteRecord, string $suiteDirectory): void
    {
        $output->writeln('');
        foreach ($agentEvalSuiteRecord->runs->getElements() as $agentEvalSuiteRecordRun) {
            $this->writeRunReport($output, $agentEvalSuiteRecordRun);
            $this->writeBaselineComparisonLines($output, $agentEvalSuiteRecordRun->baselineComparison);
            $this->writePerformanceComparisonLines($output, $agentEvalSuiteRecordRun);
            $this->writeCaseListLines($output, $agentEvalSuiteRecordRun);
        }
        $output->writeln('');
        $this->writeVerdictLines($output, $agentEvalSuiteRecord, $suiteDirectory);
    }

    /** One run's pass rate, its figures per suite, its performance and its speed. */
    protected function writeRunReport(OutputInterface $output, AgentEvalSuiteRecordRun $agentEvalSuiteRecordRun): void
    {
        $agentEvalRunSummary = $agentEvalSuiteRecordRun->runSummary;
        $output->writeln(sprintf(
            '<info>%s · %s</info>: %d/%d passed (%.1f %%)%s%s%s%s',
            $agentEvalSuiteRecordRun->modelName,
            $agentEvalSuiteRecordRun->flavor,
            $agentEvalRunSummary->passed,
            $agentEvalRunSummary->total,
            $agentEvalRunSummary->total > 0 ? 100 * $agentEvalRunSummary->passed / $agentEvalRunSummary->total : 0,
            $agentEvalRunSummary->errors > 0 ? sprintf(' · <error>%d error(s)</error>', $agentEvalRunSummary->errors) : '',
            $agentEvalRunSummary->notApplicable > $agentEvalRunSummary->judgeUnavailable + $agentEvalRunSummary->notRunForBudget
                ? sprintf(' · %d not applicable on their %s (not counted)', $agentEvalRunSummary->notApplicable - $agentEvalRunSummary->judgeUnavailable - $agentEvalRunSummary->notRunForBudget, $this->getAgentSpaceWord())
                : '',
            $agentEvalRunSummary->judgeUnavailable > 0 ? sprintf(' · <error>%d judge unavailable (J/NA, not judged: the run does not pass)</error>', $agentEvalRunSummary->judgeUnavailable) : '',
            $agentEvalRunSummary->notRunForBudget > 0 ? sprintf(' · <comment>%d not run: cost limit reached (not counted)</comment>', $agentEvalRunSummary->notRunForBudget) : ''
        ));
        foreach ($agentEvalSuiteRecordRun->buildFiguresBySuite()->getElements() as $agentEvalFiguresOfSuite) {
            $output->writeln(sprintf(
                '    %-11s %3d/%-3d · %.2f calls/case · %.1f s/owner turn · $%.4f/case',
                $agentEvalFiguresOfSuite->suite,
                $agentEvalFiguresOfSuite->passed,
                $agentEvalFiguresOfSuite->total,
                $agentEvalFiguresOfSuite->performanceRollUp->avgModelCallsPerCase ?? 0.0,
                $agentEvalFiguresOfSuite->performanceRollUp->avgSecondsPerOwnerTurn ?? 0.0,
                $agentEvalFiguresOfSuite->performanceRollUp->avgCostPerCaseUsd ?? 0.0
            ));
        }
        $output->writeln('    <info>' . OutputFormatter::escape($agentEvalRunSummary->runCosts->buildTotalCostLine()) . '</info>');
        $agentEvalPerformanceRollUp = $agentEvalRunSummary->performanceRollUp;
        $output->writeln(sprintf(
            '    performance: %.2f model calls/case · %.2f owner turns/case · %.1f s/owner turn (median %.1f, p90 %.1f) · %.0f tokens/case · $%.4f/case · decision layer %d ms/owner turn',
            $agentEvalPerformanceRollUp->avgModelCallsPerCase,
            $agentEvalPerformanceRollUp->avgOwnerTurnsPerCase,
            $agentEvalPerformanceRollUp->avgSecondsPerOwnerTurn,
            $agentEvalPerformanceRollUp->medianSecondsPerOwnerTurn,
            $agentEvalPerformanceRollUp->p90SecondsPerOwnerTurn,
            $agentEvalPerformanceRollUp->avgTotalTokensPerCase,
            $agentEvalPerformanceRollUp->avgCostPerCaseUsd,
            $agentEvalPerformanceRollUp->avgDecisionModelMsPerOwnerTurn
        ));
        // pictures and priced tools can cost more than the model: both parts and the total, for a run that booked tools
        if ($agentEvalPerformanceRollUp->toolCostUsd > 0) {
            $output->writeln(sprintf(
                '    cost: model $%.4f · tools $%.4f · total $%.4f',
                $agentEvalPerformanceRollUp->modelCostUsd,
                $agentEvalPerformanceRollUp->toolCostUsd,
                $agentEvalPerformanceRollUp->costUsd
            ));
        }
        foreach ($agentEvalPerformanceRollUp->buildSpeedKpiLines() as $speedKpiLine) {
            $output->writeln('    ' . $speedKpiLine);
        }
    }

    /** What grew or shrank against the baseline, and the cases whose model calls grew; nothing when not comparable. */
    protected function writeBaselineComparisonLines(OutputInterface $output, ?AgentEvalBaselineComparison $agentEvalBaselineComparison): void
    {
        if ($agentEvalBaselineComparison === null || !$agentEvalBaselineComparison->comparable) {
            return;
        }
        $output->writeln(sprintf('    against the baseline (%d common cases, tolerance %.0f %%):', $agentEvalBaselineComparison->commonCases, $agentEvalBaselineComparison->tolerancePercent));
        foreach ($agentEvalBaselineComparison->regressions->getElements() as $agentEvalMetricChange) {
            $output->writeln(sprintf('      <error>slower</error>  %-26s %s → %s (%+.1f %%)', $agentEvalMetricChange->metric, $agentEvalMetricChange->baselineValue, $agentEvalMetricChange->currentValue, $agentEvalMetricChange->changePercent));
        }
        foreach ($agentEvalBaselineComparison->improvements->getElements() as $agentEvalMetricChange) {
            $output->writeln(sprintf('      <info>better</info>  %-26s %s → %s (%+.1f %%)', $agentEvalMetricChange->metric, $agentEvalMetricChange->baselineValue, $agentEvalMetricChange->currentValue, $agentEvalMetricChange->changePercent));
        }
        foreach (array_slice($agentEvalBaselineComparison->caseRegressions->getElements(), 0, 10) as $agentEvalCaseRegression) {
            $output->writeln(sprintf('      <comment>case</comment>    %-40s %d → %d model calls', $agentEvalCaseRegression->caseId, $agentEvalCaseRegression->baselineModelCalls, $agentEvalCaseRegression->modelCalls));
        }
        if ($agentEvalBaselineComparison->regressions->count() === 0 && $agentEvalBaselineComparison->improvements->count() === 0) {
            $output->writeln('      inside the tolerance');
        }
    }

    /** The comparisons between cases of the run (`lowerThanCase`): one line per figure, a figure not lower in red. */
    protected function writePerformanceComparisonLines(OutputInterface $output, AgentEvalSuiteRecordRun $agentEvalSuiteRecordRun): void
    {
        if ($agentEvalSuiteRecordRun->performanceComparisonLines === []) {
            return;
        }
        $output->writeln('    comparisons between cases (lowerThanCase, means over the runs):');
        foreach ($agentEvalSuiteRecordRun->performanceComparisonLines as $performanceComparisonLine) {
            $escapedLine = OutputFormatter::escape($performanceComparisonLine);
            $output->writeln(str_ends_with($performanceComparisonLine, 'NOT LOWER') ? '      <error>' . $escapedLine . '</error>' : '      ' . $escapedLine);
        }
    }

    /** The cases a reader looks at first: refused restores, retries, cases that do not apply, failures. */
    protected function writeCaseListLines(OutputInterface $output, AgentEvalSuiteRecordRun $agentEvalSuiteRecordRun): void
    {
        $agentEvalCaseRows = $agentEvalSuiteRecordRun->runSummary->caseRows;
        $restoreFailedCases = $agentEvalCaseRows->describeRestoreFailedCases();
        if ($restoreFailedCases !== []) {
            $output->writeln(sprintf('    <error>%d case(s) left their %s MUTATED — a restore step was refused:</error> %s', count($restoreFailedCases), $this->getAgentSpaceWord(), implode(', ', $restoreFailedCases)));
        }
        $retriedCases = $agentEvalCaseRows->describeRetriedCases();
        if ($retriedCases !== []) {
            $output->writeln(sprintf('    %d case(s) ran twice after an infrastructure error: %s', count($retriedCases), implode(', ', $retriedCases)));
        }
        foreach (array_slice($agentEvalCaseRows->describeNotApplicableCases(), 0, 40) as $notApplicableCase) {
            $output->writeln('    <fg=gray>– ' . mb_substr($notApplicableCase, 0, static::CASE_LINE_TEXT_LENGTH) . '</>');
        }
        foreach (array_slice($agentEvalCaseRows->describeFailedCases(), 0, 40) as $failedCase) {
            $output->writeln('    <fg=red>✗ ' . $failedCase . '</>');
        }
    }

    /** The two verdicts, and the wall time against the case time and the plan. */
    protected function writeVerdictLines(OutputInterface $output, AgentEvalSuiteRecord $agentEvalSuiteRecord, string $suiteDirectory): void
    {
        $correctnessVerdict = $agentEvalSuiteRecord->getCorrectnessVerdict();
        $output->writeln(sprintf(
            'Verdict: correctness <%s>%s</> (%d/%d%s) · performance %s',
            $correctnessVerdict === AgentEvalSuiteRecord::VERDICT_PASSED ? 'info' : 'error',
            $correctnessVerdict,
            $agentEvalSuiteRecord->getPassed(),
            $agentEvalSuiteRecord->getTotal(),
            $agentEvalSuiteRecord->getJudgeUnavailable() > 0 ? sprintf(', %d not judged', $agentEvalSuiteRecord->getJudgeUnavailable()) : '',
            match ($agentEvalSuiteRecord->getPerformanceVerdict()) {
                AgentEvalSuiteRecord::VERDICT_OK => '<info>OK</info>',
                AgentEvalSuiteRecord::VERDICT_REGRESSED => '<error>REGRESSED</error>',
                default => 'not compared (no baseline)',
            }
        ));
        $suiteRunCosts = AgentEvalRunCosts::newInstance();
        foreach ($agentEvalSuiteRecord->runs->getElements() as $agentEvalSuiteRecordRun) {
            $suiteRunCosts->addRunCosts($agentEvalSuiteRecordRun->runSummary->runCosts);
        }
        $output->writeln('<info>' . OutputFormatter::escape(str_replace('TOTAL cost of the run', 'TOTAL cost of the suite run', $suiteRunCosts->buildTotalCostLine())) . '</info>');
        $output->writeln(sprintf(
            'Wall time %s for %s of case time (× %s) — planned %s. Saved: <fg=gray>%s/</>',
            $this->renderDuration($agentEvalSuiteRecord->wallSeconds),
            $this->renderDuration((int)round($agentEvalSuiteRecord->processSeconds)),
            (string)($agentEvalSuiteRecord->getSpeedUp() ?? '?'),
            $this->renderDuration($agentEvalSuiteRecord->planSummary->estimatedWallSeconds),
            $suiteDirectory
        ));
    }

    // ------------------------------------------------------------------ helpers

    /** What the application calls an agent space in a sentence ({@see AgentApplicationWording::$agentSpaceName}). */
    protected function getAgentSpaceWord(): string
    {
        return AgentApplicationWording::current()->agentSpaceName;
    }

    /**
     * The values of a comma list, trimmed, empty and repeated ones dropped; with `$allowedValues` each value is matched
     * without regard to case and written as allowed.
     *
     * @param string $list
     * @param string[]|null $allowedValues null = any non-empty value
     * @param string $optionName
     * @return string[]
     * @throws RuntimeException when the list is empty or names an unknown value
     */
    protected function parseList(string $list, ?array $allowedValues, string $optionName): array
    {
        $values = array_values(array_unique(array_filter(array_map('trim', explode(',', $list)), static fn (string $value): bool => $value !== '')));
        if ($values === []) {
            throw new RuntimeException("--$optionName is empty");
        }
        if ($allowedValues !== null) {
            $allowedValuesByLowerCase = array_combine(array_map('strtolower', $allowedValues), $allowedValues);
            foreach ($values as $index => $value) {
                if (!isset($allowedValuesByLowerCase[strtolower($value)])) {
                    throw new RuntimeException("--$optionName: unknown value '$value' (allowed: " . implode(', ', $allowedValues) . ')');
                }
                $values[$index] = $allowedValuesByLowerCase[strtolower($value)];
            }
        }
        return $values;
    }

    /** The trimmed value of an option; null when it is not given or empty. */
    protected function stringOption(InputInterface $input, string $optionName): ?string
    {
        $optionValue = $input->getOption($optionName);
        return is_string($optionValue) && trim($optionValue) !== '' ? trim($optionValue) : null;
    }

    /**
     * `name count · name count`, a count that is no scalar written as JSON.
     *
     * @param array $counts name → count (a scalar map)
     * @return string
     */
    protected function renderCounts(array $counts): string
    {
        $countTexts = [];
        foreach ($counts as $name => $count) {
            $countTexts[] = $name . ' ' . (is_scalar($count) ? (string)$count : json_encode($count));
        }
        return implode(' · ', $countTexts);
    }

    /** `1 h 05 min` from an hour on, else `4 min 07 s`. */
    protected function renderDuration(int $seconds): string
    {
        return $seconds >= 3600
            ? sprintf('%d h %02d min', intdiv($seconds, 3600), intdiv($seconds % 3600, 60))
            : sprintf('%d min %02d s', intdiv($seconds, 60), $seconds % 60);
    }

    /** The planning service (the application's class, when it replaces it). */
    protected function getPlanService(): AgentEvalSuitePlanService
    {
        /** @var AgentEvalSuitePlanService $agentEvalSuitePlanService */
        $agentEvalSuitePlanService = DDDService::instance()->getService(AgentEvalSuitePlanService::class);
        return $agentEvalSuitePlanService;
    }

    /** The result files service (the application's class, when it replaces it). */
    protected function getResultFilesService(): AgentEvalResultFilesService
    {
        /** @var AgentEvalResultFilesService $agentEvalResultFilesService */
        $agentEvalResultFilesService = DDDService::instance()->getService(AgentEvalResultFilesService::class);
        return $agentEvalResultFilesService;
    }

    /** The model catalog of `mgamadeus/ddd-ai`. */
    protected function getSuiteRunsService(): AgentEvalSuiteRunsService
    {
        /** @var AgentEvalSuiteRunsService $agentEvalSuiteRunsService */
        $agentEvalSuiteRunsService = DDDService::instance()->getService(AgentEvalSuiteRunsService::class);
        return $agentEvalSuiteRunsService;
    }

    protected function getRunJobsService(): AgentEvalSuiteRunJobsService
    {
        /** @var AgentEvalSuiteRunJobsService $agentEvalSuiteRunJobsService */
        $agentEvalSuiteRunJobsService = DDDService::instance()->getService(AgentEvalSuiteRunJobsService::class);
        return $agentEvalSuiteRunJobsService;
    }

    protected function getEstimateService(): AgentEvalRunEstimateService
    {
        /** @var AgentEvalRunEstimateService $agentEvalRunEstimateService */
        $agentEvalRunEstimateService = DDDService::instance()->getService(AgentEvalRunEstimateService::class);
        return $agentEvalRunEstimateService;
    }

    protected function getAIModelsService(): AIModelsService
    {
        /** @var AIModelsService $aIModelsService */
        $aIModelsService = DDDService::instance()->getService(AIModelsService::class);
        return $aIModelsService;
    }
}
