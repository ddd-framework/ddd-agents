<?php

declare(strict_types=1);

namespace DDD\Symfony\Commands\Agents;

use DDD\Domain\AI\Services\Conversations\FileChanges\AIConversationFileChangesService;
use DDD\Infrastructure\Services\DDDService;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\Console\Style\SymfonyStyle;
use Throwable;

/**
 * The retention purge of the conversation file changes: deletes the rows older than the retention (the setting
 * `AI.fileChanges.retentionDays`, default 180 days) in batches, with their stored diffs. Erasing a conversation removes
 * its rows through the foreign-key cascade; this is the table's own age-based lifecycle for conversations that are
 * kept. Run it daily from a cron:
 *
 *   php bin/console app:agent:file-changes-purge
 *   php bin/console app:agent:file-changes-purge --days=365 --batch=2000
 */
#[AsCommand(
    name: 'app:agent:file-changes-purge',
    description: 'Delete conversation file changes older than the retention (default 180 days) with their stored diffs, in batches'
)]
class AgentFileChangesPurgeCommand extends AgentConsoleCommand
{
    protected function configure(): void
    {
        $this
            ->addOption('days', null, InputOption::VALUE_REQUIRED, 'Retention in days (default: the setting AI.fileChanges.retentionDays)')
            ->addOption('batch', null, InputOption::VALUE_REQUIRED, 'Rows per DELETE batch', '5000')
            ->addOption('dryRun', null, InputOption::VALUE_NONE, 'Print the retention and exit without deleting');
    }

    protected function usesDefaultAccountForConsoleWork(): bool
    {
        return true;
    }

    /**
     * Deletes the file changes past the retention and their stored diffs.
     *
     * @param InputInterface $input
     * @param OutputInterface $output
     * @return int
     */
    protected function executeConsoleWork(InputInterface $input, OutputInterface $output): int
    {
        ini_set('memory_limit', '512M');
        set_time_limit(1800);
        $symfonyStyle = new SymfonyStyle($input, $output);
        /** @var AIConversationFileChangesService $aiConversationFileChangesService */
        $aiConversationFileChangesService = DDDService::instance()->getService(AIConversationFileChangesService::class);
        $daysOption = $input->getOption('days');
        $retentionDays = $daysOption !== null ? max(1, (int)$daysOption) : $aiConversationFileChangesService->getSettings()->retentionDays;
        $batchSize = max(1, (int)$input->getOption('batch'));
        if ((bool)$input->getOption('dryRun')) {
            $symfonyStyle->note("dry-run: would delete file changes older than {$retentionDays} days with their stored diffs, in batches of {$batchSize}");
            return Command::SUCCESS;
        }
        try {
            $aiConversationFileChangesPurge = $aiConversationFileChangesService->purgeOlderThanDays($retentionDays, $batchSize);
            $symfonyStyle->success(
                "deleted {$aiConversationFileChangesPurge->deletedRowCount} file changes older than {$retentionDays} days, "
                . "erased {$aiConversationFileChangesPurge->erasedDiffCount} stored diffs"
            );
            return Command::SUCCESS;
        } catch (Throwable $purgeError) {
            $symfonyStyle->error($purgeError->getMessage());
            return Command::FAILURE;
        }
    }
}
