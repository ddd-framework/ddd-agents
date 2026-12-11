<?php

declare(strict_types=1);

namespace DDD\Symfony\Commands\Agents;

use DDD\Domain\AI\Services\Connections\AgentConnectionsService;
use DDD\Infrastructure\Services\DDDService;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Helper\Table;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\Console\Style\SymfonyStyle;

/**
 * The one data step of the connections redesign: the former per-connection default (`isDefaultForItsCapabilities`)
 * becomes the owner's standard account per capability (`AgentConnectionPermission::$isMain`,
 * {@see AgentConnectionsService::moveLegacyDefaultsToOwnerPlace()}). Run after the DDL that adds `isMain` and before
 * the DDL that drops the old column. A dry run without `--apply`; idempotent; changes no level and no access.
 * The folder steps of teams need no data step: a folder without a step works as before.
 */
#[AsCommand(
    name: 'app:agent:connections:redesign-data-step',
    description: 'Connections redesign: list (dry run) or --apply the move of the former per-connection default to the owner\'s standard account per capability.',
)]
class AgentConnectionsRedesignDataStepCommand extends AgentConsoleCommand
{
    public const string OPTION_APPLY = 'apply';

    protected function configure(): void
    {
        $this->addOption(static::OPTION_APPLY, null, InputOption::VALUE_NONE, 'Write the listed marks (without it: a dry run that writes nothing)');
    }

    /** Every account's connections are read and written */
    protected function liftsEntityRightsRestrictions(): bool
    {
        return true;
    }

    protected function executeConsoleWork(InputInterface $input, OutputInterface $output): int
    {
        $symfonyStyle = new SymfonyStyle($input, $output);
        $isApplying = (bool)$input->getOption(static::OPTION_APPLY);
        /** @var AgentConnectionsService $agentConnectionsService */
        $agentConnectionsService = DDDService::instance()->getService(AgentConnectionsService::class);
        $agentConnectionLegacyDefaultMoves = $agentConnectionsService->moveLegacyDefaultsToOwnerPlace($isApplying);
        if ($agentConnectionLegacyDefaultMoves->count() === 0) {
            $symfonyStyle->success('No connection carries the former default (or its column is gone): nothing to move.');
            return self::SUCCESS;
        }
        $table = new Table($output);
        $table->setHeaders(['Connection', 'Owner account', 'Capability', 'Result']);
        foreach ($agentConnectionLegacyDefaultMoves->getElements() as $agentConnectionLegacyDefaultMove) {
            $table->addRow([(string)$agentConnectionLegacyDefaultMove->agentConnectionId, (string)$agentConnectionLegacyDefaultMove->ownerAccountId, $agentConnectionLegacyDefaultMove->capability, $agentConnectionLegacyDefaultMove->result]);
        }
        $table->render();
        if (!$isApplying) {
            $symfonyStyle->note('Dry run: nothing written. Run with --apply to store the marks.');
            return self::SUCCESS;
        }
        $symfonyStyle->success('The former defaults are the owners\' standard accounts now.');
        return self::SUCCESS;
    }
}
