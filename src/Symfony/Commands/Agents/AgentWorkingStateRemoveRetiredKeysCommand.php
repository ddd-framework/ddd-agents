<?php

declare(strict_types=1);

namespace DDD\Symfony\Commands\Agents;

use DDD\Domain\AI\Entities\Conversations\Agent\AgentWorkingState;
use DDD\Domain\AI\Services\Conversations\AIConversationsService;
use DDD\Infrastructure\Services\DDDService;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\Console\Style\SymfonyStyle;

/**
 * Removes the keys a stored agent working state held before 3.28.0 and never holds again
 * ({@see AgentWorkingState::RETIRED_REPOSITORY_KEYS}: which admin typed an owner row, and the list of rows another
 * account typed) from every conversation. A dry run by default (counts the conversations that hold one); `--apply`
 * removes them window by window of conversation ids, ONE statement per window that changes only those keys
 * ({@see AIConversationsService::removeRetiredWorkingStateKeysInIdWindow()}), so a turn writing at the same time
 * loses nothing. Safe to run again; ends with the count of what is left. Run it once every process (web and workers)
 * uses 3.28.0 or later: an older worker could write the key again.
 */
#[AsCommand(
    name: 'app:agent:working-state:remove-retired-keys',
    description: 'Count (dry run) or remove (--apply) the working-state keys no longer stored since 3.28.0, in id windows'
)]
class AgentWorkingStateRemoveRetiredKeysCommand extends AgentConsoleCommand
{
    public const string OPTION_APPLY = 'apply';

    public const string OPTION_BATCH = 'batch';

    public const int DEFAULT_BATCH_SIZE = 2000;

    protected function configure(): void
    {
        $this
            ->addOption(static::OPTION_APPLY, null, InputOption::VALUE_NONE, 'Remove the keys (without it: a dry run that only counts)')
            ->addOption(static::OPTION_BATCH, null, InputOption::VALUE_REQUIRED, 'Conversation ids per window', (string)static::DEFAULT_BATCH_SIZE);
    }

    /** Every conversation is read and written, whoever owns it */
    protected function liftsEntityRightsRestrictions(): bool
    {
        return true;
    }

    protected function executeConsoleWork(InputInterface $input, OutputInterface $output): int
    {
        set_time_limit(0);
        $symfonyStyle = new SymfonyStyle($input, $output);
        $isApplying = (bool)$input->getOption(static::OPTION_APPLY);
        $batchSizeOption = (string)$input->getOption(static::OPTION_BATCH);
        if (!ctype_digit($batchSizeOption) || (int)$batchSizeOption <= 0) {
            $symfonyStyle->error('--batch takes a positive number of conversation ids.');
            return self::INVALID;
        }
        $batchSize = (int)$batchSizeOption;
        /** @var AIConversationsService $aIConversationsService */
        $aIConversationsService = DDDService::instance()->getService(AIConversationsService::class);
        $highestConversationId = $aIConversationsService->findHighestConversationId();
        $symfonyStyle->text('Keys: ' . implode(', ', AgentWorkingState::RETIRED_REPOSITORY_KEYS) . '; conversation ids 1 to ' . $highestConversationId . ', ' . $batchSize . ' per window.');

        $holdingCount = 0;
        $changedCount = 0;
        $symfonyStyle->progressStart((int)ceil(max(1, $highestConversationId) / $batchSize));
        for ($fromConversationId = 1; $fromConversationId <= $highestConversationId; $fromConversationId += $batchSize) {
            $toConversationId = $fromConversationId + $batchSize - 1;
            if ($isApplying) {
                $changedCount += $aIConversationsService->removeRetiredWorkingStateKeysInIdWindow($fromConversationId, $toConversationId);
            } else {
                $holdingCount += $aIConversationsService->countConversationsHoldingRetiredWorkingStateKeys($fromConversationId, $toConversationId);
            }
            $symfonyStyle->progressAdvance();
        }
        $symfonyStyle->progressFinish();

        $leftCount = $isApplying
            ? $aIConversationsService->countConversationsHoldingRetiredWorkingStateKeys(1, max(1, $aIConversationsService->findHighestConversationId()))
            : $holdingCount;
        if (!$isApplying) {
            $symfonyStyle->note($holdingCount . ' conversation(s) hold a retired key. Nothing was written; run with --apply to remove them.');
            return self::SUCCESS;
        }
        $symfonyStyle->text('Changed: ' . $changedCount . ' conversation(s). Left holding a retired key: ' . $leftCount . '.');
        if ($leftCount > 0) {
            $symfonyStyle->warning('Some conversations still hold a retired key: a process older than 3.28.0 may still write it. Run again once every process uses 3.28.0.');
            return self::FAILURE;
        }
        $symfonyStyle->success('No conversation holds a retired key.');
        return self::SUCCESS;
    }
}
