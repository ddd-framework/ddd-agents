<?php

declare(strict_types=1);

namespace DDD\Tests\Agents\Symfony\Commands\Agents;

use DDD\Domain\AI\Entities\AgentSpaces\AgentSpace;
use DDD\Domain\AI\Entities\Conversations\AIConversation;
use DDD\Domain\AI\Entities\Conversations\AIConversationSummary;
use DDD\Domain\AI\Entities\Conversations\Summaries\AIConversationSummaryBackfillScope;
use DDD\Domain\Common\Entities\Accounts\Account;
use DDD\Infrastructure\Services\AuthService;
use DDD\Symfony\Commands\Agents\AIConversationBackfillSummariesCommand;
use RuntimeException;
use Symfony\Component\Console\Input\InputInterface;

/**
 * The summary backfill over scripted conversations and without a database: the selection answers
 * {@see $scriptedConversationIds} and records the scope; a conversation is read from {@see $conversationsById}; an
 * async request and an inline summary are recorded with the account authenticated at that moment (the inline one
 * stores a summary with a marker and books {@see INLINE_SUMMARY_COST_IN_USD}); a conversation in
 * {@see $failingConversationIds} throws. `--agentSpaceId` names a space without a lookup.
 */
class AIConversationBackfillSummariesProbeCommand extends AIConversationBackfillSummariesCommand
{
    public const float INLINE_SUMMARY_COST_IN_USD = 0.0025;

    public const string SUMMARY_FAILURE_MESSAGE = 'the summarizer is down';

    /** @var int[] What the selection answers */
    public array $scriptedConversationIds = [];

    /** @var AIConversationSummaryBackfillScope[] The scopes the selection was asked with */
    public array $askedScopes = [];

    /** @var array<int, AIConversation> */
    public array $conversationsById = [];

    /** @var int[] The conversations whose summary throws */
    public array $failingConversationIds = [];

    /** @var string[] `async:<id>@<account>` / `inline:<id>@<account>[:full]`, in order */
    public array $recordedSummaryRequests = [];

    protected function findDefaultAccountForConsoleWork(): ?Account
    {
        return null;
    }

    protected function resolveAgentSpaceFromInput(InputInterface $input): ?AgentSpace
    {
        $agentSpaceIdValue = $input->getOption(self::OPTION_AGENT_SPACE_ID);
        if ($agentSpaceIdValue === null) {
            return null;
        }
        $agentSpace = new AgentSpace();
        $agentSpace->id = (int)$agentSpaceIdValue;
        return $agentSpace;
    }

    protected function findConversationIdsToSummarize(AIConversationSummaryBackfillScope $aIConversationSummaryBackfillScope): array
    {
        $this->askedScopes[] = $aIConversationSummaryBackfillScope;
        return $this->scriptedConversationIds;
    }

    protected function findConversationToSummarize(int $conversationId): ?AIConversation
    {
        return $this->conversationsById[$conversationId] ?? null;
    }

    protected function requestSummaryOfConversationAsync(AIConversation $conversation): void
    {
        $this->recordedSummaryRequests[] = 'async:' . $conversation->id . '@' . $this->findAuthenticatedAccountId();
    }

    protected function summarizeConversationInline(AIConversation $conversation, bool $forceFullRebuild): float
    {
        if (in_array((int)$conversation->id, $this->failingConversationIds, true)) {
            throw new RuntimeException(self::SUMMARY_FAILURE_MESSAGE);
        }
        $this->recordedSummaryRequests[] = 'inline:' . $conversation->id . '@' . $this->findAuthenticatedAccountId() . ($forceFullRebuild ? ':full' : '');
        $summary = new AIConversationSummary();
        $summary->title = 'Title ' . $conversation->id;
        $summary->text = 'Text';
        $summary->coveredUpToMessageIndex = 3;
        $conversation->summary = $summary;
        return self::INLINE_SUMMARY_COST_IN_USD;
    }

    protected function findAuthenticatedAccountId(): string
    {
        $authenticatedAccount = AuthService::instance()->getAccount();
        return $authenticatedAccount !== null && isset($authenticatedAccount->id) ? (string)$authenticatedAccount->id : '-';
    }
}
