<?php

declare(strict_types=1);

namespace DDD\Symfony\Commands\Agents;

use DDD\Domain\AI\Entities\Connections\AgentConnectionPermission;
use DDD\Domain\AI\Services\Connections\AgentConnectionsService;
use DDD\Infrastructure\Services\AuthService;
use DDD\Infrastructure\Services\DDDService;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Helper\Table;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\Console\Style\SymfonyStyle;

/**
 * Lets the team shares of drive roots that were stored at their connection's FILES level follow the connection.
 *
 * A team share of drive roots (the release of a connection to a space for the roots released there) stored its FILES
 * level as a fixed cap until team shares followed their connection. A share whose stored level equals the
 * connection's own FILES level of now may be such a snapshot or an explicit choice; the row does not tell, so nothing
 * changes by itself. This command lists those shares (a dry run, the default) and, with `--apply`, stores each as "as
 * the connection" ({@see AgentConnectionsService::makeTeamShareFollowConnection()}). Idempotent: a second run finds
 * none. A share below the connection's level is an explicit cap and is never listed.
 */
#[AsCommand(
    name: 'app:agent:connections:team-shares-follow-connection',
    description: 'List the drive team shares stored at their connection\'s FILES level; --apply lets them follow the connection.',
)]
class AgentConnectionsTeamSharesFollowConnectionCommand extends AgentConsoleCommand
{
    public const string OPTION_APPLY = 'apply';

    public const string OPTION_CONNECTION_ID = 'connectionId';

    protected function configure(): void
    {
        $this->addOption(static::OPTION_APPLY, null, InputOption::VALUE_NONE, 'Store the listed shares as "as the connection" (without it: a dry run that writes nothing)')
            ->addOption(static::OPTION_CONNECTION_ID, null, InputOption::VALUE_REQUIRED, 'Only the shares of this connection');
    }

    /** The change is recorded on each connection as the configured console account's */
    protected function usesDefaultAccountForConsoleWork(): bool
    {
        return true;
    }

    /** The shares of every account and space are read and written */
    protected function liftsEntityRightsRestrictions(): bool
    {
        return true;
    }

    protected function executeConsoleWork(InputInterface $input, OutputInterface $output): int
    {
        $symfonyStyle = new SymfonyStyle($input, $output);
        $isApplying = (bool)$input->getOption(static::OPTION_APPLY);
        $connectionIdOption = $input->getOption(static::OPTION_CONNECTION_ID);
        if ($connectionIdOption !== null && (!ctype_digit((string)$connectionIdOption) || (int)$connectionIdOption <= 0)) {
            $symfonyStyle->error('--connectionId takes the id of a connection.');
            return self::INVALID;
        }
        $agentConnectionId = $connectionIdOption !== null ? (int)$connectionIdOption : null;
        /** @var AgentConnectionsService $agentConnectionsService */
        $agentConnectionsService = DDDService::instance()->getService(AgentConnectionsService::class);
        $agentConnectionReleases = $agentConnectionsService->findTeamSharesAtTheirConnectionsLevel($agentConnectionId);
        if ($agentConnectionReleases->count() === 0) {
            $symfonyStyle->success('No team share is stored at its connection\'s FILES level: nothing to change.');
            return self::SUCCESS;
        }
        $table = new Table($output);
        $table->setHeaders(['Release', 'Connection', 'Space', 'Stored FILES level', 'Result']);
        $changedAccountId = (int)(AuthService::instance()->getAccount()?->id ?? 0);
        $changedCount = 0;
        foreach ($agentConnectionReleases->getElements() as $agentConnectionRelease) {
            $storedLevel = $agentConnectionRelease->getCeilingOfCapability(AgentConnectionPermission::CAPABILITY_FILES);
            $result = 'would follow the connection';
            if ($isApplying) {
                $agentConnection = $agentConnectionsService->findIgnoringRights((int)$agentConnectionRelease->agentConnectionId);
                $hasChanged = $agentConnection !== null && $agentConnectionsService->makeTeamShareFollowConnection($agentConnection, $agentConnectionRelease, $changedAccountId);
                $result = $hasChanged ? 'follows the connection' : 'unchanged';
                $changedCount += $hasChanged ? 1 : 0;
            }
            $table->addRow([(string)$agentConnectionRelease->id, (string)$agentConnectionRelease->agentConnectionId, (string)$agentConnectionRelease->agentSpaceId, $storedLevel, $result]);
        }
        $table->render();
        if (!$isApplying) {
            $symfonyStyle->note(sprintf('Dry run: %d team share(s) listed, nothing written. Run with --apply to let them follow their connection.', $agentConnectionReleases->count()));
            return self::SUCCESS;
        }
        $symfonyStyle->success(sprintf('%d team share(s) follow their connection now.', $changedCount));
        return self::SUCCESS;
    }
}
