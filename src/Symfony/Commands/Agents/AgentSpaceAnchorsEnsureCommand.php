<?php

declare(strict_types=1);

namespace DDD\Symfony\Commands\Agents;

use DDD\Domain\AI\Entities\AgentSpaces\AgentSpace;
use DDD\Domain\AI\Entities\AgentSpaces\Anchors\AgentSpaceAnchor;
use DDD\Domain\AI\Services\AgentSpaces\AgentSpaceAnchorsService;
use DDD\Domain\Common\Entities\Accounts\Account;
use DDD\Infrastructure\Services\DDDService;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\OutputInterface;
use Throwable;

/**
 * Creates the anchored spaces that do not exist yet ({@see AgentSpaceAnchorsService}): the shared space of the configured
 * audience (when the shared kind is on), and with `--accountId` the personal space of that account (when the personal
 * kind is on; refused for an account the application gives none). Idempotent: an existing space is printed, never
 * changed. Refuses while no kind is switched on or the table is missing (exit 1, with the reason).
 *
 *   php bin/console app:agent:space-anchors:ensure
 *   php bin/console app:agent:space-anchors:ensure --accountId=42
 */
#[AsCommand(
    name: 'app:agent:space-anchors:ensure',
    description: 'Create the shared space and, with --accountId, the personal space of that account when they do not exist yet; prints their agent space ids.',
)]
class AgentSpaceAnchorsEnsureCommand extends AgentConsoleCommand
{
    public const string OPTION_ACCOUNT_ID = 'accountId';

    protected function configure(): void
    {
        $this->addOption(static::OPTION_ACCOUNT_ID, null, InputOption::VALUE_REQUIRED, 'Also create the personal space of this account');
    }

    protected function liftsEntityRightsRestrictions(): bool
    {
        return true;
    }

    /**
     * @return int `Command::SUCCESS`; `Command::FAILURE` while the feature cannot be used or a space is refused;
     *             `Command::INVALID` for an account id that is no positive number or names no account
     */
    protected function executeConsoleWork(InputInterface $input, OutputInterface $output): int
    {
        /** @var AgentSpaceAnchorsService $agentSpaceAnchorsService */
        $agentSpaceAnchorsService = DDDService::instance()->getService(AgentSpaceAnchorsService::class);
        if (!$agentSpaceAnchorsService->areAnchorsUsable()) {
            $output->writeln('<error>' . ($agentSpaceAnchorsService->isAnyKindEnabled()
                ? 'The anchored spaces are switched on, but the table AgentSpaceAnchors does not exist yet (app:entity:show-sql AgentSpaceAnchor, or the schema diff).'
                : 'No kind of anchored space is switched on (AI.agentSpaceAnchors.shared.enabled, AI.agentSpaceAnchors.personal.enabled).') . '</error>');
            return Command::FAILURE;
        }
        $account = null;
        $accountIdOption = $input->getOption(static::OPTION_ACCOUNT_ID);
        if ($accountIdOption !== null) {
            if (!ctype_digit((string)$accountIdOption) || (int)$accountIdOption < 1) {
                $output->writeln("<error>--accountId must be a positive number, not '$accountIdOption'</error>");
                return Command::INVALID;
            }
            $account = Account::getService()->find((int)$accountIdOption);
            if (!$account instanceof Account) {
                $output->writeln("<error>No account $accountIdOption.</error>");
                return Command::INVALID;
            }
        }
        try {
            if ($agentSpaceAnchorsService->isKindUsable(AgentSpaceAnchor::KIND_SHARED)) {
                $sharedAudienceKey = $agentSpaceAnchorsService->getSharedAudienceKey();
                $sharedAgentSpace = $agentSpaceAnchorsService->findOrCreateSharedAgentSpace($sharedAudienceKey);
                $output->writeln(sprintf('Shared space "%s" (%s): agent space %d', $sharedAudienceKey, $agentSpaceAnchorsService->getConfiguration()->getSharedSpaceName(), AgentSpace::getIdOfStoredAgentSpace($sharedAgentSpace)));
            }
            if ($account !== null) {
                $agentSpaceAnchorsService->requireKindUsable(AgentSpaceAnchor::KIND_PERSONAL);
                $personalAgentSpace = $agentSpaceAnchorsService->findOrCreatePersonalAgentSpace($account);
                $output->writeln(sprintf('Personal space of account %d: agent space %d', (int)$account->id, AgentSpace::getIdOfStoredAgentSpace($personalAgentSpace)));
            }
        } catch (Throwable $throwable) {
            $output->writeln('<error>' . $throwable->getMessage() . '</error>');
            return Command::FAILURE;
        }
        return Command::SUCCESS;
    }
}
