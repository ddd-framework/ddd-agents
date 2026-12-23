<?php

declare(strict_types=1);

namespace DDD\Symfony\Commands\Agents;

use DDD\Domain\AI\Services\Eval\AgentEvalSuiteRunJobsService;
use DDD\Infrastructure\Exceptions\BadRequestException;
use DDD\Infrastructure\Services\AuthService;
use DDD\Infrastructure\Services\DDDService;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputArgument;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\Console\Style\SymfonyStyle;

/**
 * Frees the run slot of an eval run by hand, the way out when a run holds it and the reaper would wait (its heartbeat is
 * younger than `AI.evalSuite.heartbeatStaleSeconds`) or no read calls the reaper. The run is ended ABORTED /
 * SLOT_RELEASED like a lost run (its running case runs stored as ERROR and charged, its queued ones as NOT_RUN) and the
 * release goes to the issues log as a warning ({@see AgentEvalSuiteRunJobsService::releaseRunSlot()}).
 *
 * Guarded: a run whose heartbeat is fresh may still run; it is released only with `--force` (its process then runs on
 * without the slot and closes its row when it ends). Without an id the command prints the run that holds the slot of
 * this stage and the reaper's verdict.
 *
 *   php bin/console app:agent:eval-run-release-slot            # which run holds the slot
 *   php bin/console app:agent:eval-run-release-slot 42         # release it (stale heartbeat only)
 *   php bin/console app:agent:eval-run-release-slot 42 --force # release it although its heartbeat is fresh
 */
#[AsCommand(
    name: 'app:agent:eval-run-release-slot',
    description: 'Free the run slot of a stuck eval run by hand: ends it ABORTED / SLOT_RELEASED (stale heartbeat, or --force), logged as a warning'
)]
class AgentEvalRunReleaseSlotCommand extends AgentConsoleCommand
{
    /** @var string The option that releases a run whose heartbeat is fresh */
    public const string OPTION_FORCE = 'force';

    protected function configure(): void
    {
        $this
            ->addArgument('evalRunId', InputArgument::OPTIONAL, 'The eval run whose slot to free; without it the run holding the slot is printed')
            ->addOption(static::OPTION_FORCE, null, InputOption::VALUE_NONE, 'Release it although its heartbeat is fresh (it may still run)');
    }

    protected function usesDefaultAccountForConsoleWork(): bool
    {
        return true;
    }

    protected function executeConsoleWork(InputInterface $input, OutputInterface $output): int
    {
        $symfonyStyle = new SymfonyStyle($input, $output);
        /** @var AgentEvalSuiteRunJobsService $agentEvalSuiteRunJobsService */
        $agentEvalSuiteRunJobsService = DDDService::instance()->getService(AgentEvalSuiteRunJobsService::class);
        if (!$agentEvalSuiteRunJobsService->areJobColumnsAvailable()) {
            $symfonyStyle->warning('The stored eval runs have no job columns yet (run their DDL): no run holds a slot.');
            return Command::SUCCESS;
        }
        $evalRunIdValue = trim((string)$input->getArgument('evalRunId'));
        if ($evalRunIdValue === '') {
            $reapedRuns = $agentEvalSuiteRunJobsService->reapStaleRuns();
            $activeRun = $agentEvalSuiteRunJobsService->findActiveRun();
            if ($reapedRuns > 0) {
                $symfonyStyle->note("The reaper ended {$reapedRuns} stale run(s).");
            }
            $symfonyStyle->writeln($activeRun !== null ? 'The run slot is held by ' . $activeRun->getSummaryLine() : 'The run slot of this stage is free.');
            return Command::SUCCESS;
        }
        if (!ctype_digit($evalRunIdValue)) {
            $symfonyStyle->error('The eval run id must be a positive whole number.');
            return Command::INVALID;
        }
        $agentEvalSuiteRun = $agentEvalSuiteRunJobsService->findRun((int)$evalRunIdValue);
        if ($agentEvalSuiteRun === null) {
            $symfonyStyle->error("No eval run {$evalRunIdValue}.");
            return Command::FAILURE;
        }
        try {
            $releasedRun = $agentEvalSuiteRunJobsService->releaseRunSlot(
                $agentEvalSuiteRun,
                (bool)$input->getOption(static::OPTION_FORCE),
                isset(AuthService::instance()->getAccount()->id) ? (int)AuthService::instance()->getAccount()->id : null
            );
        } catch (BadRequestException $refusal) {
            $symfonyStyle->error($refusal->getMessage());
            return Command::FAILURE;
        }
        $symfonyStyle->success('Released: ' . $releasedRun->getSummaryLine());
        return Command::SUCCESS;
    }
}
