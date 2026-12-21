<?php

declare(strict_types=1);

namespace DDD\Symfony\Commands\Agents\Chronicles;

use DDD\Domain\AI\Services\Chronicles\ChronicleSituationService;
use DDD\Domain\Common\Entities\Accounts\Account;
use DDD\Infrastructure\Services\DDDService;
use DDD\Symfony\Commands\Agents\AgentConsoleCommand;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\OutputInterface;

/**
 * Prints the chronicle block of the situation an account's agent reads (the newest entries), as the package composes it
 * on an inbound message. Read-only.
 *
 *   php bin/console app:agent:chronicle:show-situation --accountId=1
 */
#[AsCommand(name: 'app:agent:chronicle:show-situation', description: 'Print the chronicle block of the situation an account reads (read-only)')]
class AgentChronicleShowSituationCommand extends AgentConsoleCommand
{
    protected function configure(): void
    {
        $this->addOption('accountId', null, InputOption::VALUE_REQUIRED, 'The account');
    }

    protected function liftsEntityRightsRestrictions(): bool
    {
        return true;
    }

    protected function executeConsoleWork(InputInterface $input, OutputInterface $output): int
    {
        $accountId = (int)$input->getOption('accountId');
        if ($accountId <= 0) {
            $output->writeln('<error>--accountId is required</error>');
            return Command::INVALID;
        }
        $accountsService = Account::getService();
        $throwErrorsBefore = $accountsService->disableThrowErrors();
        try {
            $account = $accountsService->find($accountId);
        } finally {
            $accountsService->restoreThrowErrors($throwErrorsBefore);
        }
        if (!$account instanceof Account) {
            $output->writeln('<error>account #' . $accountId . ' not found</error>');
            return Command::INVALID;
        }
        /** @var ChronicleSituationService $chronicleSituationService */
        $chronicleSituationService = DDDService::instance()->getService(ChronicleSituationService::class);
        $situationText = $chronicleSituationService->composeSituationTextForAccount($account);
        $output->writeln($situationText ?? '(no situation: no area source, the block switched off, no readable area, or no entry yet)');
        $output->writeln('');
        $output->writeln(mb_strlen((string)$situationText) . ' characters');
        return Command::SUCCESS;
    }
}
