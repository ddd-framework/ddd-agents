<?php

declare(strict_types=1);

namespace DDD\Symfony\Commands\Agents;

use DDD\Domain\AI\Entities\Conversations\AIConversation;
use DDD\Domain\AI\Entities\Conversations\Summaries\AIConversationSummaryBackfillScope;
use DDD\Domain\AI\Entities\Conversations\Usage\AgentAIUsageScope;
use DDD\Domain\AI\Entities\UsageLogs\AIBudgetBypassGrant;
use DDD\Domain\AI\MessageHandlers\AIConversationSummarizeMessage;
use DDD\Domain\AI\Services\Conversations\AIConversationsService;
use DDD\Domain\Common\Entities\Accounts\Account;
use DDD\Infrastructure\Services\DDDService;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Exception\InvalidOptionException;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\Console\Style\SymfonyStyle;
use Throwable;

/**
 * Writes the display summary (the title and text of a history card) of the conversations that have none: the catch-up
 * for conversations whose summary never landed. Selects the root conversations a history list shows — not deleted,
 * with a text of the owner or the assistant, without a summary — newest first
 * ({@see AIConversationsService::findConversationIdsForDisplaySummaryBackfill()}), and runs
 * {@see AIConversationsService::generateAndPersistSummary()} for each: inline (the default; prints the cost the
 * summaries booked) or, with `--async`, as one {@see AIConversationSummarizeMessage} each for the summarize workers
 * (transport `ai_conversation_compaction`).
 *
 * Scope: the space (`--agentSpaceId`, or the options the application's agent-spaces service declares for its own work
 * context, e.g. a location), the account, the conversation ids; without any, every conversation of the installation.
 * `--force-full-rebuild` regenerates every summary in scope from the whole conversation; a title the owner edited by
 * hand is never touched. `--dry-run` lists the ids and counts and writes nothing.
 *
 * A conversation that fails is reported and the run goes on. The model writes in the user's interface language; when
 * it answers nothing usable the conversation gets the fallback title from the owner's first words. The run reads
 * every account's conversations (rights lifted) and works as the account of each conversation (its budget, its
 * envelope; `--ignore-budget` lifts the cap). Rows of older releases (null columns) are read as they are.
 *
 *   php bin/console app:agent:backfill-conversation-summaries --dry-run
 *   php bin/console app:agent:backfill-conversation-summaries --agentSpaceId=12 --limit=500
 *   php bin/console app:agent:backfill-conversation-summaries --accountId=7 --async --limit=0
 *   php bin/console app:agent:backfill-conversation-summaries --conversationIds=101,102 --force-full-rebuild
 */
#[AsCommand(
    name: 'app:agent:backfill-conversation-summaries',
    description: 'Write the display summary (history title and text) of the conversations still without one; --force-full-rebuild regenerates every summary in scope except titles edited by hand.'
)]
class AIConversationBackfillSummariesCommand extends AgentConsoleCommand
{
    /** @var string Only the conversations of this account */
    public const string OPTION_ACCOUNT_ID = 'accountId';

    /** @var string Only these conversations (a comma list of ids) */
    public const string OPTION_CONVERSATION_IDS = 'conversationIds';

    /** @var string At most this many conversations, newest first (0 = all) */
    public const string OPTION_LIMIT = 'limit';

    /** @var string Regenerate every summary in scope from the whole conversation (never a title edited by hand) */
    public const string OPTION_FORCE_FULL_REBUILD = 'force-full-rebuild';

    /** @var string Dispatch one summarize message per conversation instead of summarizing inline */
    public const string OPTION_ASYNC = 'async';

    /** @var string List the ids and counts only */
    public const string OPTION_DRY_RUN = 'dry-run';

    /** @var string The outcome of a conversation that got the model's summary */
    public const string OUTCOME_SUMMARIZED = 'summarized';

    /** @var string The outcome of a conversation that got the fallback title (the model answered nothing usable) */
    public const string OUTCOME_FALLBACK = 'fallback';

    /** @var string The outcome of a conversation the summarizer left as it was (nothing to describe, already covered) */
    public const string OUTCOME_UNCHANGED = 'unchanged';

    /** @var string The outcome of a conversation whose title was edited by hand */
    public const string OUTCOME_MANUAL_TITLE = 'manual title';

    /** @var string The outcome of a dispatched summarize message */
    public const string OUTCOME_DISPATCHED = 'dispatched';

    protected function configure(): void
    {
        $this->configureAgentSpaceOptions();
        $this
            ->addOption(self::OPTION_ACCOUNT_ID, null, InputOption::VALUE_REQUIRED, 'Only the conversations of this account')
            ->addOption(self::OPTION_CONVERSATION_IDS, null, InputOption::VALUE_REQUIRED, 'Only these conversations (comma-separated ids)')
            ->addOption(self::OPTION_LIMIT, null, InputOption::VALUE_REQUIRED, 'At most this many conversations, newest first (0 = all)', (string)AIConversationSummaryBackfillScope::DEFAULT_LIMIT)
            ->addOption(self::OPTION_FORCE_FULL_REBUILD, null, InputOption::VALUE_NONE, 'Regenerate every summary in scope from the whole conversation, not only the missing ones (a title edited by hand is never touched)')
            ->addOption(self::OPTION_ASYNC, null, InputOption::VALUE_NONE, 'Dispatch one summarize message per conversation to the summarize workers (transport ai_conversation_compaction) instead of summarizing inline')
            ->addOption(self::OPTION_DRY_RUN, null, InputOption::VALUE_NONE, 'List the ids and counts only; nothing is generated or dispatched');
        $this->configureIgnoreBudgetOption();
    }

    protected function usesDefaultAccountForConsoleWork(): bool
    {
        return true;
    }

    protected function liftsEntityRightsRestrictions(): bool
    {
        return true;
    }

    /**
     * Selects the conversations of the scope and summarizes (or dispatches) each, with a progress bar; prints the
     * outcome counts, the failures and the cost the inline summaries booked.
     *
     * @param InputInterface $input
     * @param OutputInterface $output
     * @return int
     */
    protected function executeConsoleWork(InputInterface $input, OutputInterface $output): int
    {
        ini_set('memory_limit', '1024M');
        set_time_limit(0);
        $symfonyStyle = new SymfonyStyle($input, $output);
        $aIConversationSummaryBackfillScope = $this->buildSummaryBackfillScopeFromInput($input);
        $async = (bool)$input->getOption(self::OPTION_ASYNC);
        $forceFullRebuild = $aIConversationSummaryBackfillScope->includeConversationsWithSummary;

        $conversationIds = $this->findConversationIdsToSummarize($aIConversationSummaryBackfillScope);
        $conversationCount = count($conversationIds);
        $scopeDescription = $this->describeScope($aIConversationSummaryBackfillScope);
        if ((bool)$input->getOption(self::OPTION_DRY_RUN)) {
            $symfonyStyle->text("[dry run] {$conversationCount} conversation(s) " . ($forceFullRebuild ? 'to rebuild' : 'without a summary') . " — {$scopeDescription}");
            if ($conversationIds !== []) {
                $symfonyStyle->text('ids: ' . implode(', ', $conversationIds));
            }
            $symfonyStyle->success("dry run: {$conversationCount} conversation(s) would be " . ($async ? 'dispatched' : 'summarized') . '; nothing written.');
            return Command::SUCCESS;
        }
        if ($conversationIds === []) {
            $symfonyStyle->success("No conversation to summarize — {$scopeDescription}.");
            return Command::SUCCESS;
        }
        $this->grantBudgetBypassWhenRequested($input);

        $outcomeCounts = [];
        $failureLines = [];
        $totalCostInUSD = 0.0;
        $symfonyStyle->text(($async ? 'Dispatching' : 'Summarizing') . " {$conversationCount} conversation(s) — {$scopeDescription}");
        $symfonyStyle->progressStart($conversationCount);
        foreach ($conversationIds as $conversationId) {
            try {
                $conversation = $this->findConversationToSummarize($conversationId);
                if (!$conversation instanceof AIConversation) {
                    $failureLines[] = "conversation {$conversationId}: not found";
                } elseif (isset($conversation->summary) && $conversation->summary->manuallyEdited) {
                    $outcomeCounts[self::OUTCOME_MANUAL_TITLE] = ($outcomeCounts[self::OUTCOME_MANUAL_TITLE] ?? 0) + 1;
                } elseif (!$this->actAsAccount($this->findAccountOfConversation($conversation))) {
                    $failureLines[] = "conversation {$conversationId}: no account — skipped";
                } elseif ($async) {
                    $this->requestSummaryOfConversationAsync($conversation);
                    $outcomeCounts[self::OUTCOME_DISPATCHED] = ($outcomeCounts[self::OUTCOME_DISPATCHED] ?? 0) + 1;
                } else {
                    $totalCostInUSD += $this->summarizeConversationInline($conversation, $forceFullRebuild);
                    $outcome = $this->findOutcomeOfInlineSummary($conversation);
                    $outcomeCounts[$outcome] = ($outcomeCounts[$outcome] ?? 0) + 1;
                }
            } catch (Throwable $summaryError) {
                $failureLines[] = "conversation {$conversationId}: {$summaryError->getMessage()}";
            }
            $symfonyStyle->progressAdvance();
        }
        $symfonyStyle->progressFinish();

        foreach ($failureLines as $failureLine) {
            $symfonyStyle->warning($failureLine);
        }
        $outcomeParts = [];
        foreach ($outcomeCounts as $outcome => $outcomeCount) {
            $outcomeParts[] = "{$outcomeCount} {$outcome}";
        }
        $outcomeParts[] = count($failureLines) . ' failed';
        $symfonyStyle->success(
            "{$conversationCount} conversation(s): " . implode(', ', $outcomeParts)
            . ($async ? ' — the summarize workers process the queue.' : sprintf(' — cost %.4f USD.', $totalCostInUSD))
        );
        return Command::SUCCESS;
    }

    /**
     * The scope the options name: the space (by id or by the application's options), the account, the ids, the limit
     * and whether summaries are rebuilt.
     *
     * @param InputInterface $input
     * @return AIConversationSummaryBackfillScope
     * @throws InvalidOptionException for an id that is no positive whole number
     */
    protected function buildSummaryBackfillScopeFromInput(InputInterface $input): AIConversationSummaryBackfillScope
    {
        $aIConversationSummaryBackfillScope = AIConversationSummaryBackfillScope::newInstance();
        $agentSpace = $this->resolveAgentSpaceFromInput($input);
        if ($agentSpace !== null) {
            $aIConversationSummaryBackfillScope->agentSpaceId = (int)$agentSpace->id;
        }
        $accountIdValue = trim((string)$input->getOption(self::OPTION_ACCOUNT_ID));
        if ($accountIdValue !== '') {
            if (!ctype_digit($accountIdValue) || (int)$accountIdValue <= 0) {
                throw new InvalidOptionException('--' . self::OPTION_ACCOUNT_ID . " must be a positive whole number, got '{$accountIdValue}'");
            }
            $aIConversationSummaryBackfillScope->accountId = (int)$accountIdValue;
        }
        $conversationIdsValue = trim((string)$input->getOption(self::OPTION_CONVERSATION_IDS));
        if ($conversationIdsValue !== '') {
            foreach (explode(',', $conversationIdsValue) as $conversationIdValue) {
                $conversationIdValue = trim($conversationIdValue);
                if ($conversationIdValue === '') {
                    continue;
                }
                if (!ctype_digit($conversationIdValue) || (int)$conversationIdValue <= 0) {
                    throw new InvalidOptionException('--' . self::OPTION_CONVERSATION_IDS . " takes positive whole numbers, got '{$conversationIdValue}'");
                }
                $aIConversationSummaryBackfillScope->conversationIds[] = (int)$conversationIdValue;
            }
        }
        $aIConversationSummaryBackfillScope->limit = max(0, (int)$input->getOption(self::OPTION_LIMIT));
        $aIConversationSummaryBackfillScope->includeConversationsWithSummary = (bool)$input->getOption(self::OPTION_FORCE_FULL_REBUILD);
        return $aIConversationSummaryBackfillScope;
    }

    /** The scope in one line of the output. */
    protected function describeScope(AIConversationSummaryBackfillScope $aIConversationSummaryBackfillScope): string
    {
        $scopeParts = [];
        if ($aIConversationSummaryBackfillScope->agentSpaceId !== null) {
            $scopeParts[] = 'space ' . $aIConversationSummaryBackfillScope->agentSpaceId;
        }
        if ($aIConversationSummaryBackfillScope->accountId !== null) {
            $scopeParts[] = 'account ' . $aIConversationSummaryBackfillScope->accountId;
        }
        if ($aIConversationSummaryBackfillScope->conversationIds !== []) {
            $scopeParts[] = count($aIConversationSummaryBackfillScope->conversationIds) . ' named conversation(s)';
        }
        $scopeParts[] = $aIConversationSummaryBackfillScope->limit > 0 ? 'limit ' . $aIConversationSummaryBackfillScope->limit : 'no limit';
        return implode(', ', $scopeParts);
    }

    /**
     * The outcome of an inline summary, read from the conversation afterwards: a summary with a coverage marker is
     * the model's, one without is the fallback title, none means the summarizer left it (nothing to describe).
     */
    protected function findOutcomeOfInlineSummary(AIConversation $conversation): string
    {
        if (!isset($conversation->summary)) {
            return self::OUTCOME_UNCHANGED;
        }
        return $conversation->summary->coveredUpToMessageIndex !== null ? self::OUTCOME_SUMMARIZED : self::OUTCOME_FALLBACK;
    }

    /**
     * The ids of the scope ({@see AIConversationsService::findConversationIdsForDisplaySummaryBackfill()}).
     *
     * @param AIConversationSummaryBackfillScope $aIConversationSummaryBackfillScope
     * @return int[]
     */
    protected function findConversationIdsToSummarize(AIConversationSummaryBackfillScope $aIConversationSummaryBackfillScope): array
    {
        return $this->getAIConversationsService()->findConversationIdsForDisplaySummaryBackfill($aIConversationSummaryBackfillScope);
    }

    /** The conversation, read fresh (no registry copy). */
    protected function findConversationToSummarize(int $conversationId): ?AIConversation
    {
        $conversation = $this->getAIConversationsService()->find($conversationId, false);
        return $conversation instanceof AIConversation ? $conversation : null;
    }

    /** The account of `$conversation`; null without one. */
    protected function findAccountOfConversation(AIConversation $conversation): ?Account
    {
        $account = $conversation->account ?? null;
        return $account instanceof Account ? $account : null;
    }

    /** Dispatches the summarize message of `$conversation` as the account authenticated now. */
    protected function requestSummaryOfConversationAsync(AIConversation $conversation): void
    {
        $this->getAIConversationsService()->generateAndPersistSummary($conversation, async: true);
    }

    /**
     * Summarizes `$conversation` now, inside a usage envelope of the summarize scope billed to its account (with the
     * conversation's own budget bypass, as the summarize worker grants it), and books what the summary cost on the
     * conversation like the worker path does. Returns that cost in USD.
     *
     * @param AIConversation $conversation
     * @param bool $forceFullRebuild
     * @return float
     * @throws Throwable a failed summary (the fallback title is stored before)
     */
    protected function summarizeConversationInline(AIConversation $conversation, bool $forceFullRebuild): float
    {
        $aIConversationsService = $this->getAIConversationsService();
        $aIUsageEnvelopesService = $this->getUsageEnvelopesService();
        $usageEnvelopeContext = $this->openUsageEnvelope(
            isset($conversation->accountId) ? (int)$conversation->accountId : null,
            AgentAIUsageScope::ENVELOPE_AI_CONVERSATION_SUMMARIZE
        );
        $summaryBookedCosts = $aIUsageEnvelopesService->startRecordingBookedCosts();
        try {
            if ($conversation->budgetBypass ?? false) {
                $aIUsageEnvelopesService->grantBudgetBypassIfAnEnvelopeIsOpen(AIBudgetBypassGrant::forReason(AIBudgetBypassGrant::REASON_CONVERSATION_BYPASS));
            }
            $aIConversationsService->generateAndPersistSummary($conversation, async: false, forceFullRebuild: $forceFullRebuild);
        } finally {
            $aIUsageEnvelopesService->stopRecordingBookedCosts($summaryBookedCosts);
            $this->closeUsageEnvelope($usageEnvelopeContext);
            $aIConversationsService->addOverheadCostsToConversation((int)$conversation->id, $summaryBookedCosts);
        }
        return $summaryBookedCosts->totalCostInUSD;
    }

    /** @return AIConversationsService */
    protected function getAIConversationsService(): AIConversationsService
    {
        /** @var AIConversationsService $aIConversationsService */
        $aIConversationsService = DDDService::instance()->getService(AIConversationsService::class);
        return $aIConversationsService;
    }
}
