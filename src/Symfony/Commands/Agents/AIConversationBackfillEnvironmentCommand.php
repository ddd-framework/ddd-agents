<?php

declare(strict_types=1);

namespace DDD\Symfony\Commands\Agents;

use DDD\Domain\AI\Entities\Conversations\AIConversation;
use DDD\Domain\AI\Services\Conversations\AIConversationsService;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\Console\Style\SymfonyStyle;
use Throwable;

/**
 * Copies the environment stamp (`agentWorkingState.environment`) and the eval mark (`runSettings.evalRun`) of every
 * conversation into the indexed columns `environment` and `evalRun`, which the population and recovery predicates read
 * ({@see \DDD\Domain\AI\Repo\DB\Conversations\DBAIConversations::buildEnvironmentPredicate()},
 * {@see \DDD\Domain\AI\Repo\DB\Conversations\DBAIConversations::buildNotAnEvalRunPredicate()}). Run it once after
 * the columns were added; it is idempotent and resumes by itself (only rows whose columns differ are written).
 *
 * With `--stampUnstamped` it first stamps every conversation that carries no environment at all with `--environment`
 * (stamp and column): rows written before the stamp existed, which the production branch of the environment predicate
 * adopts. A conversation is stamped with the environment that created it ({@see AIConversationsService::update()}).
 *
 * Batched writes by id range through the service, no entity load, no rights (the rows belong to every account).
 *
 *   php bin/console app:agent:backfill-conversation-environment --dryRun
 *   php bin/console app:agent:backfill-conversation-environment
 *   php bin/console app:agent:backfill-conversation-environment --verify
 *   php bin/console app:agent:backfill-conversation-environment --stampUnstamped --environment=prod
 */
#[AsCommand(
    name: 'app:agent:backfill-conversation-environment',
    aliases: ['app:ai-conversation:backfill-environment'],
    description: 'Copy the environment stamp and the eval mark of every conversation into their indexed columns.',
)]
class AIConversationBackfillEnvironmentCommand extends AgentConsoleCommand
{
    protected function configure(): void
    {
        $this->addOption('dryRun', null, InputOption::VALUE_NONE, 'Count the conversations whose columns differ, write nothing');
        $this->addOption('verify', null, InputOption::VALUE_NONE, 'Count the conversations whose columns differ; exit 1 when any');
        $this->addOption('batchSize', null, InputOption::VALUE_REQUIRED, 'Ids per UPDATE', '2000');
        $this->addOption(
            'stampUnstamped',
            null,
            InputOption::VALUE_NONE,
            'Also stamp every conversation without an environment with --environment (before the copy)'
        );
        $this->addOption(
            'environment',
            null,
            InputOption::VALUE_REQUIRED,
            'The environment name written onto unstamped conversations (with --stampUnstamped)',
            AIConversationsService::ENVIRONMENT_PRODUCTION
        );
    }

    /**
     * Counts (dry run, verify) or copies the marks into the columns.
     *
     * @param InputInterface $input
     * @param OutputInterface $output
     * @return int
     */
    protected function executeConsoleWork(InputInterface $input, OutputInterface $output): int
    {
        set_time_limit(3600);
        $symfonyStyle = new SymfonyStyle($input, $output);
        $stampUnstamped = (bool)$input->getOption('stampUnstamped');
        $environment = trim((string)$input->getOption('environment'));
        if ($stampUnstamped && $environment === '') {
            $symfonyStyle->error('--environment must not be empty');
            return Command::FAILURE;
        }
        $batchSize = (int)$input->getOption('batchSize');
        if ($batchSize < 1) {
            $symfonyStyle->error('--batchSize must be at least 1');
            return Command::FAILURE;
        }
        /** @var AIConversationsService $aIConversationsService */
        $aIConversationsService = AIConversation::getService();
        try {
            if ((bool)$input->getOption('verify')) {
                $differingCount = $aIConversationsService->countConversationsWhoseIndexedMarksDifferFromDocuments();
                if ($differingCount > 0) {
                    $symfonyStyle->error("{$differingCount} conversation(s) carry columns that differ from their stamps.");
                    return Command::FAILURE;
                }
                $symfonyStyle->success('Every conversation\'s columns match its stamps.');
                return Command::SUCCESS;
            }
            if ((bool)$input->getOption('dryRun')) {
                $differingCount = $aIConversationsService->countConversationsWhoseIndexedMarksDifferFromDocuments();
                $symfonyStyle->note("{$differingCount} conversation(s) carry columns that differ from their stamps; would copy them.");
                if ($stampUnstamped) {
                    $unstampedCount = $aIConversationsService->countConversationsWithoutEnvironment();
                    $symfonyStyle->note("{$unstampedCount} conversation(s) carry no environment stamp; would stamp them '{$environment}'.");
                }
                return Command::SUCCESS;
            }
            if ($stampUnstamped) {
                $stampedRowCount = $aIConversationsService->backfillEnvironmentOnUnstampedConversations($environment);
                $symfonyStyle->text("Stamped {$stampedRowCount} conversation(s) with environment '{$environment}'.");
            }
            $highestConversationId = $aIConversationsService->findHighestConversationId();
            $copiedRowCount = 0;
            for ($fromConversationId = 1; $fromConversationId <= $highestConversationId; $fromConversationId += $batchSize) {
                $toConversationId = $fromConversationId + $batchSize - 1;
                $copiedRowCount += $aIConversationsService->copyIndexedMarksFromDocumentsInIdRange($fromConversationId, $toConversationId);
                if ($output->isVerbose()) {
                    $output->writeln('up to id ' . min($toConversationId, $highestConversationId) . ": {$copiedRowCount} row(s) written");
                }
            }
            $symfonyStyle->success("Copied the marks of {$copiedRowCount} conversation(s) into their columns.");
            return Command::SUCCESS;
        } catch (Throwable $backfillError) {
            $symfonyStyle->error($backfillError->getMessage());
            return Command::FAILURE;
        }
    }
}
