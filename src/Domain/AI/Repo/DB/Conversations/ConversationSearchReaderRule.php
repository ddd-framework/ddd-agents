<?php

declare(strict_types=1);

namespace DDD\Domain\AI\Repo\DB\Conversations;

use DDD\Domain\Common\Entities\Accounts\Account;
use Symfony\Component\DependencyInjection\Attribute\Exclude;

/**
 * The reader's rule of a search across conversations, open while the queries of that search run: the reader (the
 * acting account) and the searchable spaces that do NOT authorize the read of every conversation in them
 * ({@see \DDD\Domain\AI\Services\Conversations\SemanticSearchService::isAgentSpaceAuthorizingConversationReads()}).
 * While a rule is open, the scope condition of the search ({@see DBAIConversations::restrictToConversationsOfAccountOrAgentSpaces()})
 * keeps a conversation of another account in such a space only when the reader may read it under its conversation
 * read rights — inside the query, so the reader's own hits are never pushed out of the candidate lists by rows the
 * reader cannot see.
 *
 * The rule is opened and closed around the queries by the search
 * ({@see \DDD\Domain\AI\Services\Conversations\SemanticSearchService::openReaderRuleOfSearchScope()},
 * {@see \DDD\Domain\AI\Services\Conversations\SemanticSearchService::closeReaderRuleOfSearchScope()}); rules nest (a
 * stack). It is carried as process state, not as a parameter, so the signatures of the scope queries a host may
 * override stay as they are. A rule applies only to the scope of its own reader (same account id); without an open
 * rule — every space authorizes the read, the default — the queries are those of before.
 *
 * Process state, never a service: {@see \DDD\Domain\AI\Messenger\Conversations\AgentWorkerStateResetter} forgets the
 * rules a job left open ({@see forgetRulesOpenInThisProcess()}).
 */
#[Exclude]
class ConversationSearchReaderRule
{
    /** @var ConversationSearchReaderRule[] the open rules, innermost last */
    protected static array $openRules = [];

    /** @var int[] */
    public readonly array $agentSpaceIdsNotAuthorizingReads;

    /**
     * @param Account $readerAccount the account whose conversation read rights apply (the acting account)
     * @param int[] $agentSpaceIdsNotAuthorizingReads the searchable spaces whose conversations of other accounts need the reader's rights
     */
    public function __construct(public readonly Account $readerAccount, array $agentSpaceIdsNotAuthorizingReads)
    {
        $this->agentSpaceIdsNotAuthorizingReads = DBAIConversations::normalizePositiveIds($agentSpaceIdsNotAuthorizingReads);
    }

    /** Opens `$conversationSearchReaderRule` for the queries that follow, until {@see close()} */
    public static function open(ConversationSearchReaderRule $conversationSearchReaderRule): void
    {
        static::$openRules[] = $conversationSearchReaderRule;
    }

    /** Closes the innermost open rule; nothing when none is open */
    public static function close(): void
    {
        array_pop(static::$openRules);
    }

    /**
     * The innermost open rule when its reader is account `$accountId` (the account of the scope), else null: a scope
     * of another account is never narrowed by this reader's rule.
     */
    public static function findOpenRuleOfReader(int $accountId): ?ConversationSearchReaderRule
    {
        $conversationSearchReaderRule = static::$openRules[array_key_last(static::$openRules) ?? -1] ?? null;
        if (!$conversationSearchReaderRule instanceof ConversationSearchReaderRule) {
            return null;
        }
        return (int)($conversationSearchReaderRule->readerAccount->id ?? 0) === $accountId && $accountId > 0 ? $conversationSearchReaderRule : null;
    }

    /** Forgets every open rule (a new worker job) */
    public static function forgetRulesOpenInThisProcess(): void
    {
        static::$openRules = [];
    }
}
