<?php

declare(strict_types=1);

/**
 * The evaluation suite's files and its schedule — read as `Config::get('AI.evalSuite.<key>')`. An application replaces
 * this file whole with its own `config/app/AI/evalSuite.php` (keys are never merged), so its file names every key.
 *
 * `resultsDirectory`: the folder every evaluation run writes its files to (one folder or one file per run, the case
 *   files, the run summaries, the suite record), read by
 *   {@see \DDD\Domain\AI\Services\Eval\AgentEvalResultFilesService::getResultsDirectory()}. A relative path is taken
 *   relative to the kernel project directory; an absolute path is taken as it is. The retention sweep of that service
 *   deletes only the dated run entries it recognises in this folder, so the folder may hold other files of the
 *   application.
 * `resourceGroupByFixture`: fixture name => resource group. Write cases of fixtures in one group change the same
 *   resource of an agent space and never run at the same time on it; a fixture not listed is its own resource (the
 *   key is its name). Empty in the package.
 * `exclusiveFixtures`: the fixtures whose write cases change state the behaviour of other cases depends on; such a
 *   case runs alone on its agent space. Empty in the package.
 * `suites`: suite name => `['folder' => <fixture folder>, 'kind' => <task kind>, 'default' => <bool>, 'flavors' =>
 *   <string[]>]` — the suites a suite run can plan, read by
 *   {@see \DDD\Domain\AI\Services\Eval\AgentEvalSuitePlanService::getSuiteDefinitions()}. `kind` is a task kind
 *   (`toolsCase`, `selectionCase`, `recallCase` or an application's own); `default` (true when absent) says whether a
 *   run without a suite list takes the suite; `flavors` (every flavor when absent) names the flavors it runs in. A
 *   relative folder is taken relative to the kernel project directory. Empty in the package: it ships no fixtures.
 * `fixturePaths`: name => the default fixture of a single evaluation command, read by
 *   {@see \DDD\Domain\AI\Services\Eval\AgentEvalSuitePlanService::findFixturePath()}; relative to the kernel project
 *   directory unless absolute. `selection` names one fixture FILE (the selection evaluation reads one file); `tools`,
 *   `recall`, `guard` name a file or a folder of fixture files; `eviction` names one file. Empty in the package.
 * `judgeModelName`: the model that gives the verdict of a judged case when the run names none (`--judge-model`), read
 *   by {@see \DDD\Domain\AI\Services\Eval\AgentEvalJudgedRunService::getDefaultJudgeModelName()}; null or empty =
 *   the package's default. A name the model catalog does not know is refused before the first turn.
 * `driverModelName`: the model that plays the owner of a judged case when the run names none (`--driver-model`), read
 *   by {@see \DDD\Domain\AI\Services\Eval\AgentEvalJudgedRunService::getDefaultDriverModelName()}; null or empty =
 *   the package's default.
 * `allowWriteCases`: whether cases that WRITE run in this environment (a case of access `write` / `exclusive`, a run
 *   without the read-only switch, a `restore` block, a state check with its cleanup), read per key with
 *   `Config::getSetting()` by {@see \DDD\Domain\AI\Services\Eval\AgentEvalRunnerService::findReasonToRefuseWriteCases()}.
 *   null (the package's value) = not configured: refused on a production stage (`APP_STAGE` `prod`, `production` or
 *   `live`, any case), allowed everywhere else, an unset `APP_STAGE` included. true / false decide on every stage. A
 *   refused case is skipped ("skipped: write cases not allowed here"). The host hook
 *   `AgentEvalRunHooksService::findReasonToRefuseWriteCases()` can veto further (e.g. a database allow-list).
 * `maxCostInUSD`: the cost limit of one run of `eval-tools` / `eval-suite` in USD, read by
 *   {@see \DDD\Domain\AI\Services\Eval\AgentEvalRunCostsService::resolveMaxCostInUSD()}; `--max-cost` replaces it
 *   for a run. Checked between cases against the run's whole measured cost (agent, decision model, simulated owner,
 *   judge, other); once reached the remaining cases are not run (rows "not run", never failed) and the command exits
 *   with 3. Not unlimited by default: 20.0 when the application's file leaves the key out. null, 0 or a negative value
 *   set by the application (or `--max-cost=0`) = no limit. Any other value that is no number (`'none'`, `true`,
 *   `'2,5'`) is refused before the run (`Command::INVALID`).
 * `unmeasuredCaseCostInUSD`: what a case whose child left no result (killed at its ceiling, stopped, crashed) is charged
 *   at least, in USD: its cost is unknown, never $0. The charge is the higher of this value and the mean cost of the
 *   run's measured cases ({@see \DDD\Domain\AI\Services\Eval\AgentEvalRunCostsService::chargeCaseWithoutMeasuredCost()});
 *   it counts toward the cost limit and the total is marked "estimated". Default 1.0; 0 charges the mean only.
 * `confirmCostEstimate`: whether a judged run started on a terminal without `--yes` asks to go on after printing the
 *   estimate of its judge's cost ({@see \DDD\Domain\AI\Services\Eval\AgentEvalRunCostsService::isEstimateConfirmationRequested()});
 *   a run without a terminal (standard input no terminal) only prints it. Default true; false never asks. A decline
 *   exits with 4.
 * `adminStartMaxProcesses`: the case processes an eval run started in the admin runs at the same time (its suite
 *   command's `--max-processes`), read by
 *   {@see \DDD\Domain\AI\Services\Eval\AgentEvalRunEstimateService::getAdminStartMaxProcesses()}. Each is a PHP
 *   process of up to 2 GB beside the worker and the suite command: size the host of the `ai_eval_runs` consumer for it.
 *   Default 8.
 * `startClaimTimeoutSeconds`: how long a run started in the admin waits for its worker (`ai_eval_runs`) before the
 *   reaper ends it ABORTED / START_FAILED (the transport has no consumer, or the message was lost). Default 120.
 * `heartbeatStaleSeconds`: after how many seconds without a heartbeat (written every 5 s by the suite command) a
 *   running run counts as lost: the reaper ends it ABORTED / PROCESS_LOST, its running cases ERROR and charged, its
 *   queued ones NOT_RUN, and frees the run slot. Default 300; keep it well above the heartbeat interval.
 * `capPresetPercents`: the cost caps the start screen offers, in percent above the estimate (the top of the range of
 *   former runs when that is higher). Default [10, 25, 50].
 * `adminStartMaxCapInUSD`: the highest cost cap a run started in the admin accepts, in USD, read by
 *   {@see \DDD\Domain\AI\Services\Eval\AgentEvalRunEstimateService::getAdminStartMaxCapInUSD()}. The start screen
 *   offers no preset above it (one preset at exactly it instead), a typed cap above it is refused (`cap_above_maximum`),
 *   and a selection whose estimate is above it cannot start (`estimate_above_maximum_cap`). Not named by the
 *   application: its `maxCostInUSD` when its file names that key, else no maximum (the package's 20.0 is only the
 *   console default). null, 0 or a negative value = no maximum.
 * `estimateToleranceForConfirmPercent`: how far the estimate an operator confirmed may be from the fresh one made at
 *   the start before the start answers `estimate_changed`. Default 5.
 * `consoleHonoursRunLock`: whether a console run of `app:agent:eval-suite` takes the run slot of the stage (one run at
 *   a time, admin or console; a console run that finds it taken ends at once with exit code 5). false: console runs
 *   keep their live record without the slot (as `--ignore-run-lock`). Default true.
 */
return [
    'resultsDirectory' => 'var/agent-evals',
    'resourceGroupByFixture' => [],
    'exclusiveFixtures' => [],
    'suites' => [],
    'fixturePaths' => [],
    'judgeModelName' => null,
    'driverModelName' => null,
    'allowWriteCases' => null,
    'maxCostInUSD' => 20.0,
    'unmeasuredCaseCostInUSD' => 1.0,
    'confirmCostEstimate' => true,
    'adminStartMaxProcesses' => 8,
    'startClaimTimeoutSeconds' => 120,
    'heartbeatStaleSeconds' => 300,
    'capPresetPercents' => [10, 25, 50],
    'adminStartMaxCapInUSD' => null,
    'estimateToleranceForConfirmPercent' => 5,
    'consoleHonoursRunLock' => true,
];
