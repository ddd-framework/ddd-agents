<?php

declare(strict_types=1);

namespace DDD\Symfony\Commands\Agents;

use DDD\Domain\AI\Services\Connections\AgentConnectionsService;
use DDD\Infrastructure\Services\DDDService;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\Console\Style\SymfonyStyle;

/**
 * The optional data step of the permissions release: every connection without a stored purpose stores the purpose its
 * ownership stands for (agent-owned: AGENT, else PERSONAL; {@see AgentConnectionsService::backfillPurposesFromOwnership()})
 * and gets its history entry. Nothing depends on it: a row without a stored purpose already reads that purpose. Run it
 * once after the DDL when the history should show where the purposes came from; idempotent.
 *
 *   php bin/console app:agent:connections:backfill-purposes --dryRun
 *   php bin/console app:agent:connections:backfill-purposes
 */
#[AsCommand(
    name: 'app:agent:connections:backfill-purposes',
    description: 'Store the purpose its ownership stands for on every connection without one (agent-owned: AGENT, else PERSONAL), with its history entry. Optional.',
)]
class AgentConnectionsBackfillPurposesCommand extends AgentConsoleCommand
{
    protected function configure(): void
    {
        $this->addOption('dryRun', null, InputOption::VALUE_NONE, 'Count the connections without a purpose, write nothing');
    }

    protected function executeConsoleWork(InputInterface $input, OutputInterface $output): int
    {
        $symfonyStyle = new SymfonyStyle($input, $output);
        /** @var AgentConnectionsService $agentConnectionsService */
        $agentConnectionsService = DDDService::instance()->getService(AgentConnectionsService::class);
        $isDryRun = (bool)$input->getOption('dryRun');
        $purposeBackfill = $agentConnectionsService->backfillPurposesFromOwnership($isDryRun);
        $byPurpose = $purposeBackfill->describeCountsByPurpose();
        if ($isDryRun) {
            $symfonyStyle->note("{$purposeBackfill->foundCount} connection(s) without a stored purpose" . ($byPurpose !== '' ? " ($byPurpose)" : '') . '; would store them.');
            return Command::SUCCESS;
        }
        $symfonyStyle->success("Stored the purpose of {$purposeBackfill->writtenCount} connection(s)" . ($byPurpose !== '' ? " ($byPurpose)" : '') . '.');
        return Command::SUCCESS;
    }
}
