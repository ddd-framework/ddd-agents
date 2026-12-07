<?php

declare(strict_types=1);

namespace DDD\Symfony\Commands\Agents;

use DDD\Domain\AI\Entities\Connections\AgentConnection;
use DDD\Domain\AI\Entities\Connections\AgentConnectionCapabilityCeilings;
use DDD\Domain\AI\Entities\Connections\AgentConnectionPermission;
use DDD\Domain\AI\Entities\Connections\AgentConnectionsConfiguration;
use DDD\Domain\AI\Exceptions\Connections\AgentConnectionRefusedException;
use DDD\Domain\AI\Services\Connections\AgentConnectionsService;
use DDD\Infrastructure\Services\DDDService;
use Symfony\Component\Console\Attribute\AsCommand;
use DDD\Domain\AI\Services\Connections\AgentConnectionDriveReleasesService;
use DDD\Domain\AI\Entities\Connections\AgentConnectionDriveRoot;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\OutputInterface;

/**
 * Creates (or finds) a FAKE connection of an account for evals: every capability at a chosen level, its world from
 * `AI.agentConnections.adapters.FAKE.fixture`. Refused in production. The eval cases of Agent.Connections.* name the
 * connection by its name.
 */
#[AsCommand(
    name: 'app:agent:connections:seed-fake',
    description: 'Create or find a FAKE AgentConnection of an account for evals (never in production).',
)]
class AgentConnectionsSeedFakeCommand extends AgentConsoleCommand
{
    protected function configure(): void
    {
        $this->addOption('accountId', null, InputOption::VALUE_REQUIRED, 'The account that owns the connection');
        $this->addOption('name', null, InputOption::VALUE_REQUIRED, 'The connection name', 'Test-Postfach');
        $this->addOption('level', null, InputOption::VALUE_REQUIRED, 'Level of every capability', AgentConnectionPermission::LEVEL_SEND_WITH_APPROVAL);
        $this->addOption('connectionId', null, InputOption::VALUE_REQUIRED, 'Take this FAKE connection of the account (and give it --name) instead of finding one by name');
        $this->addOption('driveRoots', null, InputOption::VALUE_REQUIRED, 'Drive items of the FAKE world released as roots, comma-separated ids (e.g. root-vertrieb,shared-marketing); roots not named are removed');
        $this->addOption('agentSpaceId', null, InputOption::VALUE_REQUIRED, 'Release the connection to this agent space (a space the account may share with), replacing an earlier release there');
        $this->addOption('releaseLevel', null, InputOption::VALUE_REQUIRED, 'With --agentSpaceId: the ceiling of every capability in that space (default: --level)');
        $this->addOption('status', null, InputOption::VALUE_REQUIRED, 'The status the connection ends in: ' . implode(', ', self::SEEDABLE_STATUSES) . ' (an eval of an expired, revoked or paused connection)', AgentConnection::STATUS_CONNECTED);
    }

    /** @var string[] The statuses a seeded connection may end in */
    public const array SEEDABLE_STATUSES = [
        AgentConnection::STATUS_CONNECTED,
        AgentConnection::STATUS_EXPIRED,
        AgentConnection::STATUS_GRANT_REVOKED,
        AgentConnection::STATUS_PAUSED,
        AgentConnection::STATUS_ERROR,
    ];

    protected function executeConsoleWork(InputInterface $input, OutputInterface $output): int
    {
        $agentConnectionsConfiguration = AgentConnectionsConfiguration::current();
        if ($agentConnectionsConfiguration->isProductionStage() || !$agentConnectionsConfiguration->isAdapterEnabled(AgentConnection::PROVIDER_FAKE)) {
            $output->writeln('<error>FAKE connections exist only outside production with the FAKE adapter on.</error>');
            return self::FAILURE;
        }
        $accountId = (int)$input->getOption('accountId');
        $name = (string)$input->getOption('name');
        $level = (string)$input->getOption('level');
        if ($accountId <= 0 || !in_array($level, AgentConnectionPermission::LEVELS, true)) {
            $output->writeln('<error>--accountId and a valid --level are required.</error>');
            return self::FAILURE;
        }
        $status = strtoupper((string)$input->getOption('status'));
        if (!in_array($status, self::SEEDABLE_STATUSES, true)) {
            $output->writeln('<error>--status is one of ' . implode(', ', self::SEEDABLE_STATUSES) . '.</error>');
            return self::FAILURE;
        }
        /** @var AgentConnectionsService $agentConnectionsService */
        $agentConnectionsService = DDDService::instance()->getService(AgentConnectionsService::class);
        DDDService::instance()->deactivateEntityRightsRestrictions();
        try {
            $agentConnection = null;
            foreach ($agentConnectionsService->findOfStage($accountId, false, AgentConnection::PROVIDER_FAKE)->getElements() as $existingConnection) {
                if ($existingConnection->displayName === $name) {
                    $agentConnection = $existingConnection;
                }
            }
            $connectionId = (int)$input->getOption('connectionId');
            if ($connectionId > 0) {
                $agentConnection = null;
                foreach ($agentConnectionsService->findOfStage($accountId, false, AgentConnection::PROVIDER_FAKE)->getElements() as $existingConnection) {
                    if ((int)$existingConnection->id === $connectionId) {
                        $agentConnection = $existingConnection;
                    }
                }
                if ($agentConnection === null) {
                    $output->writeln("<error>No FAKE connection #$connectionId of account $accountId.</error>");
                    return self::FAILURE;
                }
                $agentConnection->displayName = $name;
            }
            if ($agentConnection === null) {
                $agentConnection = $agentConnectionsService->createPendingConnection(AgentConnection::OWNERSHIP_ACCOUNT_GRANTED, AgentConnection::PROVIDER_FAKE, $accountId, $accountId, $name);
                $agentConnection->externalAccountId = 'fake-' . $accountId;
                $agentConnection->externalAddress = 'owner@fake.invalid';
            }
            $agentConnection->status = AgentConnection::STATUS_CONNECTED;
            $agentConnectionsService->persistIgnoringRights($agentConnection);
            $agentConnectionsService->ensurePermissions($agentConnection, AgentConnectionPermission::CAPABILITIES, $accountId);
            foreach (AgentConnectionPermission::CAPABILITIES as $capability) {
                // never above what the application allows (a capability it does not offer stays OFF)
                $agentConnectionsService->setLevel($agentConnection, $capability, AgentConnectionPermission::lowerLevel($level, $agentConnectionsService->findHighestAllowedLevel($agentConnection, $capability)), $accountId);
            }
            $agentSpaceId = (int)$input->getOption('agentSpaceId');
            if ($agentSpaceId > 0) {
                $releaseLevel = (string)($input->getOption('releaseLevel') ?? $level);
                if (!in_array($releaseLevel, AgentConnectionPermission::LEVELS, true)) {
                    $output->writeln('<error>--releaseLevel is one of ' . implode(', ', AgentConnectionPermission::LEVELS) . '.</error>');
                    return self::FAILURE;
                }
                try {
                    $agentConnectionsService->releaseToAgentSpace($agentConnection, $agentSpaceId, AgentConnectionCapabilityCeilings::fromLevelsByCapability(array_fill_keys(AgentConnectionPermission::CAPABILITIES, $releaseLevel)), $accountId);
                } catch (AgentConnectionRefusedException $refused) {
                    $output->writeln("<error>Not released to agent space $agentSpaceId: {$refused->getMessage()}</error>");
                    return self::FAILURE;
                }
                $output->writeln("Released to agent space $agentSpaceId at most at $releaseLevel (lowered to the connection's levels at use).");
            }
            $driveRootsOption = $input->getOption('driveRoots');
            if (is_string($driveRootsOption) && trim($driveRootsOption) !== '') {
                $this->seedDriveRoots($agentConnection, array_values(array_filter(array_map('trim', explode(',', $driveRootsOption)), static fn (string $itemId): bool => $itemId !== '')), $accountId, $output);
            }
            // levels, releases and roots are set on a CONNECTED connection; the status it should end in comes last
            if ($status !== AgentConnection::STATUS_CONNECTED) {
                $agentConnection->status = $status;
                $agentConnectionsService->persistIgnoringRights($agentConnection);
                $output->writeln("Status set to $status.");
            }
        } finally {
            DDDService::instance()->restoreEntityRightsRestrictionsStateSnapshot();
        }
        $output->writeln("FAKE connection #{$agentConnection->id} \"$name\" of account $accountId at $level.");
        return self::SUCCESS;
    }

    /**
     * Makes exactly these FAKE drive items the connection's active roots (picker way): adds the missing ones and removes
     * the ones not named, so a repeated seed leaves the same roots.
     *
     * @param string[] $itemIds
     */
    protected function seedDriveRoots(AgentConnection $agentConnection, array $itemIds, int $accountId, OutputInterface $output): void
    {
        /** @var AgentConnectionDriveReleasesService $driveReleasesService */
        $driveReleasesService = DDDService::instance()->getService(AgentConnectionDriveReleasesService::class);
        foreach ($driveReleasesService->findRootsOfConnection($agentConnection)->getElements() as $agentConnectionDriveRoot) {
            $rootItemId = (string)($agentConnectionDriveRoot->itemId ?? '');
            if ($rootItemId !== '' && !in_array($rootItemId, $itemIds, true)) {
                $driveReleasesService->removeRoot($agentConnection, $rootItemId, $accountId);
            }
        }
        foreach ($itemIds as $itemId) {
            $driveReleasesService->addRoot($agentConnection, $itemId, $accountId, AgentConnectionDriveRoot::WAY_PICKER);
        }
        $output->writeln('Drive roots: ' . implode(', ', $itemIds) . '.');
    }
}
