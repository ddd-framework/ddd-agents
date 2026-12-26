<?php

declare(strict_types=1);

namespace DDD\Domain\AI\Services\Conversations;

use DDD\Domain\AI\Services\AgentSpaces\AgentSpaceAnchorsService;
use DDD\Domain\AI\Entities\AgentSpaces\Anchors\AgentSpaceAnchor;
use DDD\Domain\AI\Entities\AgentSpaces\Anchors\AgentSpaceConversationsFilter;
use DDD\Domain\AI\Entities\AgentSpaces\AgentSpace;
use DDD\Domain\AI\Entities\Conversations\AIConversation;
use DDD\Domain\AI\Entities\Conversations\Compaction\AIConversationCompactionNodes;
use DDD\Domain\AI\Entities\Conversations\Messages\AIConversationMessage;
use DDD\Domain\AI\Entities\Conversations\Messages\AIConversationMessages;
use DDD\Domain\AI\Entities\Conversations\Recall\AIConversationSearchGroup;
use DDD\Domain\AI\Entities\Conversations\Recall\ConversationSearchTimings;
use DDD\Domain\AI\Entities\Conversations\Recall\SemanticSearchHit;
use DDD\Domain\AI\Entities\Texts\Embeddings\TextEmbedding;
use DDD\Domain\AI\Exceptions\Texts\Embeddings\TextEmbeddingNotGeneratedException;
use DDD\Domain\AI\Repo\DB\Conversations\Compaction\DBConversationCompactionNodes;
use DDD\Domain\AI\Repo\DB\Conversations\DBAIConversationModel;
use DDD\Domain\AI\Repo\DB\Conversations\Messages\DBAIConversationMessages;
use DDD\Domain\AI\Services\Conversations\Memories\AgentMemoriesService;
use DDD\Domain\AI\Services\Conversations\Rights\AgentAccountRightsService;
use DDD\Domain\AI\Services\Texts\Embeddings\AITextEmbeddingsService;
use DDD\Domain\AI\Services\Texts\Rerank\AIPassageRerankService;
use DDD\Domain\Common\Entities\Accounts\Account;
use DDD\Domain\AI\Entities\Conversations\AIConversations;
use DDD\Domain\AI\Entities\Conversations\Compaction\AIConversationCompactionNode;
use DDD\Domain\AI\Repo\DB\Conversations\ConversationSearchReaderRule;
use DDD\Domain\AI\Repo\DB\Conversations\DBAIConversations;
use DDD\Domain\AI\Services\Conversations\Privacy\AIConversationContentCodecService;
use DDD\Infrastructure\Services\DDDService;
use DDD\Domain\Base\Repo\DB\Doctrine\EntityManagerFactory;
use DDD\Infrastructure\Base\DateTime\DateTime;
use DDD\Infrastructure\Cache\Cache;
use DDD\Infrastructure\Libs\Config;
use DDD\Infrastructure\Services\Service;
use Doctrine\DBAL\ArrayParameterType;
use ReflectionMethod;
use Throwable;

/**
 * The ONE search primitive behind every conversation-recall surface: the REST search box, the global
 * "search all my chats" endpoint, and the agent recall tools (`searchThisConversation`, `searchConversations`, `searchMemory`).
 * They differ only in WHAT they search, the EXCERPT size, and the OUTPUT shape — the retrieval + fuse + rerank +
 * excerpt logic is shared HERE so a fix lands once for all of them.
 *
 * Pipeline — HYBRID multi-signal retrieval (the proven pattern: combine whichever signal a query needs), then LLM
 * precision. FOUR over-fetched candidate signals, all at MESSAGE granularity (the messages carry the recall signal —
 * conversation/node summaries are too generic/sparse to gate on, so nothing here FILTERS recall):
 *   (a) DENSE — cosine over each message's {@see \DDD\Domain\AI\Entities\Conversations\Messages\Embeddings\AIConversationMessageEmbedding} row (semantic);
 *   (b) NODE-region expansion — for each matched compaction node, its best in-range messages (bridges the vocabulary
 *       gap for COMPACTED regions; the summary is never returned — the unit is always a MESSAGE; a BONUS signal, only
 *       present where compaction ran, never a gate);
 *   (c) BM25/KEYWORD — FULLTEXT `MATCH(message) AGAINST(:q)` over `ft_message` (exact terms/names/ids the embedding
 *       misses, needs NO embedding → also covers un-embedded messages); ranked over the message ids, the rows are
 *       loaded in a second query;
 *   (d) RECENCY — a newest-first ranking OVER the retrieved union (nudges fresh-among-relevant; never injects).
 * → dedup by `messageId` → Reciprocal-Rank-Fusion the four rankings → {@see rerank()} (the LLM precision-ORDERING stage,
 * FAST_CHEAP; a verdict that rejects every candidate leaves 0 hits, across conversations the candidates holding every
 * query word stay) → trim to `limit` → window each excerpt.
 *
 * **DEBUGGING ("search returns nothing"):** do NOT curl the endpoint — run
 * the application's search inspection command (a console command that takes a conversation id and a query).
 * It drives THIS pipeline stage-by-stage (embedding-rows → raw vector, rights off/on → fused+reranked → grouped →
 * within-conv) and prints the hit count at each stage, so you see exactly where it drops to zero. It reproduces the two
 * non-obvious bits of the HTTP context that otherwise make a local repro lie: the read rights of the account, and the
 * `#[WithAIEnvelope]` (without an active envelope the {@see rerank()} fail-opens to vector order and HIDES a bad
 * reranker — the very bug that emptied the search box).
 */
class SemanticSearchService extends Service
{
    /** Over-fetch factor before the rerank/trim — vector recall casts wide, the rerank tightens to `limit`. RECALL
     *  queries are meta ("what did we discuss about X"), so the relevant CONTENT often ranks well outside the top few
     *  by raw vector distance; a wide candidate window is what lets the LLM rerank actually SEE and promote it (a
     *  small window starves the rerank — it can only order what it receives). The conversation searches cut it to
     *  {@see MAX_CANDIDATES_PER_LEG} per leg ({@see calculateCandidatesPerLeg()}): the rerank sees at most
     *  {@see MAX_RERANK_CANDIDATES}. */
    public const int OVERFETCH_FACTOR = 8;

    /** Hard bound on the LLM rerank INPUT — the wide over-fetch (and the node-expansion fan-out) must NEVER flood the
     *  FAST_CHEAP reranker: at most this many candidates are sent. They arrive best-first (RRF / vector), so the cap
     *  keeps the most-promising ones. Bounds the call to ~MAX_RERANK_CANDIDATES × RERANK_CANDIDATE_CHARS chars. */
    public const int MAX_RERANK_CANDIDATES = 40;

    /** Default upper bound of the candidates ONE leg of a conversation search reads ({@see calculateCandidatesPerLeg()}):
     *  twice the rerank window. The over-fetch ({@see OVERFETCH_FACTOR} × limit) is cut to it; a larger limit than the
     *  bound still reads the limit. A host widens or narrows it with the setting {@see MAX_CANDIDATES_PER_LEG_SETTING}. */
    public const int MAX_CANDIDATES_PER_LEG = 2 * self::MAX_RERANK_CANDIDATES;

    /** The setting that replaces {@see MAX_CANDIDATES_PER_LEG} (`config/app/AI/conversationRecall.php`; a value below 1
     *  keeps the default) */
    public const string MAX_CANDIDATES_PER_LEG_SETTING = 'AI.conversationRecall.maxCandidatesPerLeg';

    /** How many compaction nodes share one range query of the node leg
     *  ({@see findBestMessagesOfCompactionNodes()}): the node leg costs one range query per this many matched nodes and
     *  one query for the texts, never one query per node. */
    public const int COMPACTION_NODES_PER_RANGE_QUERY = 100;

    /** How long an embedded query text is reused in this process ({@see embedQueryOrEmptyEmbedding()}) */
    public const int QUERY_EMBEDDING_REUSE_SECONDS = 300;

    /** How many embedded query texts this process keeps at most ({@see embedQueryOrEmptyEmbedding()}) */
    public const int MAX_REUSED_QUERY_EMBEDDINGS = 32;

    /** Per-candidate char cap fed to the rerank — a single GIGANTIC message/memory (a 20k-char tool result, a long
     *  SOLUTION) is windowed to a snippet around the query hit, NEVER sent whole. The reranker scores relevance, not
     *  content — a snippet is enough. */
    public const int RERANK_CANDIDATE_CHARS = 400;

    /** Messages pulled from EACH matched node's covered range (the node→messages resolution). */
    public const int MESSAGES_PER_NODE = 2;

    /** Default excerpt size for the lightweight UI path; the agent path passes a large value or 0 (full text). */
    public const int DEFAULT_EXCERPT_CHARS = 200;

    /** Cross-conversation search: max hits kept PER conversation, so the result spans several chats (E4) rather than
     *  being dominated by one. */
    public const int MAX_HITS_PER_CONVERSATION = 2;

    /** Cross-conversation search: max candidates of ONE conversation inside the rerank window
     *  ({@see MAX_RERANK_CANDIDATES}); the others move behind the window. Without it one long chat that repeats the
     *  searched word fills the window and the answer holds a few conversations although more of them match. */
    public const int MAX_RERANK_CANDIDATES_PER_CONVERSATION = 4;

    /** How long a rerank verdict is reused for the same query over the same candidate texts: the model's verdict is
     *  not reproducible call by call, so the same search repeated answers the same hits in this time. */
    public const int RERANK_VERDICT_CACHE_TTL_SECONDS = 600;

    /** The key prefix of the cached rerank verdicts (the rest is a hash of the query and the candidate texts). */
    public const string RERANK_VERDICT_CACHE_KEY_PREFIX = 'agents.searchRerankVerdict.';

    /** The setting whether a searchable space authorizes reading the conversations of other accounts in it
     *  ({@see isAgentSpaceAuthorizingConversationReads()}; `config/app/AI/conversationRecall.php`, default true). */
    public const string AGENT_SPACE_AUTHORIZES_READING_SETTING = 'AI.conversationRecall.agentSpaceAuthorizesReading';

    /** The setting that logs where the time of every search across conversations went
     *  ({@see logTimingsOfSearchAcrossConversations()}; `config/app/AI/conversationRecall.php`, default false). */
    public const string LOG_SEARCH_TIMINGS_SETTING = 'AI.conversationRecall.logSearchTimings';

    /** Where the time of the last search across conversations of this process went; null before one, after
     *  {@see forgetTimingsOfLastSearchAcrossConversations()} and when a host's override skipped the package's search. */
    protected ?ConversationSearchTimings $timingsOfLastSearchAcrossConversations = null;

    /** The queries the last {@see findBestMessagesOfCompactionNodes()} ran (range queries and the load of the kept
     *  messages); before the batching one query per node */
    protected int $messageQueryCountOfLastNodeResolution = 0;

    /** @var array<string, TextEmbedding> Embeddings of recent query texts by scope and text; process memory of this
     *  service, never serialised or returned ({@see embedQueryOrEmptyEmbedding()}) */
    protected array $reusableQueryEmbeddingsByKey = [];

    /** @var array<string, int> When each entry of {@see $reusableQueryEmbeddingsByKey} was stored (seconds) */
    protected array $reusableQueryEmbeddingStoredAtByKey = [];

    /**
     * Where the time of the last search across conversations went ({@see ConversationSearchTimings}): `embedQuery`,
     * `readerRule`, `messageVectorLeg`, `nodeLeg` (with its details `nodeLeg-vectorQuery` and `nodeLeg-messageQueries`,
     * n = the matched nodes and the queries that resolve them to messages: one range query per
     * {@see COMPACTION_NODES_PER_RANGE_QUERY} nodes plus one load), `keywordLeg`, `fusion`, `postFilter`, `rerank`, `hits`, `total`; after
     * {@see searchAcrossConversationsGroupedWithHistoryFilter()} also `groups` (the conversations of the groups read).
     * Null when no search ran since {@see forgetTimingsOfLastSearchAcrossConversations()}.
     */
    public function getTimingsOfLastSearchAcrossConversations(): ?ConversationSearchTimings
    {
        return $this->timingsOfLastSearchAcrossConversations;
    }

    /** Forgets the timings of the last search: a caller that reads them after its search calls this before it */
    public function forgetTimingsOfLastSearchAcrossConversations(): void
    {
        $this->timingsOfLastSearchAcrossConversations = null;
    }

    /** The queries the last node→messages resolution of a node leg ran ({@see findBestMessagesOfCompactionNodes()}) */
    public function getMessageQueryCountOfLastNodeResolution(): int
    {
        return $this->messageQueryCountOfLastNodeResolution;
    }

    /** Forgets the query embeddings this process keeps for reuse ({@see embedQueryOrEmptyEmbedding()}) */
    public function forgetReusableQueryEmbeddings(): void
    {
        $this->reusableQueryEmbeddingsByKey = [];
        $this->reusableQueryEmbeddingStoredAtByKey = [];
    }

    /**
     * Logs `$conversationSearchTimings` at level info with `$context` when the setting {@see LOG_SEARCH_TIMINGS_SETTING}
     * is on (default off). `$surfaceName` names the caller (`searchConversations`, `searchGrouped`). Never throws.
     *
     * @param array<string, scalar|null> $context
     */
    public function logTimingsOfSearchAcrossConversations(string $surfaceName, ?ConversationSearchTimings $conversationSearchTimings, array $context = []): void
    {
        try {
            if ($conversationSearchTimings === null || !(bool)(Config::getSetting(static::LOG_SEARCH_TIMINGS_SETTING) ?? false)) {
                return;
            }
            DDDService::instance()->getLogger()->info('[AgentSearch] ' . $surfaceName . ' timings', ['timings' => $conversationSearchTimings->searchTimings] + $context);
        } catch (Throwable) {
        }
    }

    /**
     * How many candidates each leg of a conversation search reads for `$limit` hits: the over-fetch
     * ({@see OVERFETCH_FACTOR} × `$limit`), at most {@see MAX_CANDIDATES_PER_LEG} (or the setting
     * {@see MAX_CANDIDATES_PER_LEG_SETTING}), never fewer than `$limit`. The rerank sees at most
     * {@see MAX_RERANK_CANDIDATES} of the fused candidates; a leg that reads far more only adds rows no one ranks. The
     * reader's rule is part of the legs' queries, so a bounded window holds no rows the reader may not see.
     */
    public function calculateCandidatesPerLeg(int $limit): int
    {
        $limit = max(1, $limit);
        $maxCandidatesPerLeg = static::MAX_CANDIDATES_PER_LEG;
        try {
            $configuredMaxCandidatesPerLeg = Config::getSetting(static::MAX_CANDIDATES_PER_LEG_SETTING);
            if (is_numeric($configuredMaxCandidatesPerLeg) && (int)$configuredMaxCandidatesPerLeg > 0) {
                $maxCandidatesPerLeg = (int)$configuredMaxCandidatesPerLeg;
            }
        } catch (Throwable) {
        }
        return max($limit, min($limit * self::OVERFETCH_FACTOR, $maxCandidatesPerLeg));
    }

    /**
     * Search ONE conversation. Returns {@see SemanticSearchHit}[] best-first. Empty when the conversation is
     * unpersisted, the query is blank, or nothing matches. `$turnRange` (a `[from, to]` index pair) optionally scopes
     * the direct-message search to a slice the user named ("at the start", "earlier").
     *
     * @param int[]|null $turnRange
     * @return SemanticSearchHit[]
     */
    public function searchWithinConversation(
        AIConversation $conversation,
        string $query,
        int $limit = 5,
        int $excerptChars = self::DEFAULT_EXCERPT_CHARS,
        ?array $turnRange = null
    ): array {
        // a private conversation is never searched: no query embedding, no rerank call, no verdict cached for its texts
        if (!isset($conversation->id) || trim($query) === '') {
            return [];
        }
        $conversationId = (int)$conversation->id;
        /** @var AIConversationContentCodecService $aiConversationContentCodecService */
        $aiConversationContentCodecService = DDDService::instance()->getService(AIConversationContentCodecService::class);
        if ($aiConversationContentCodecService->isConversationContentPrivate($conversationId)) {
            return [];
        }
        // no query embedding → the vector legs find nothing, the keyword leg still answers
        $queryEmbedding = $this->embedQueryOrEmptyEmbedding($query);
        $overFetch = $this->calculateCandidatesPerLeg($limit);

        // (a) direct message hits. A failing vector query (a bad row, the index) degrades to the other legs.
        [$turnFrom, $turnTo] = [$turnRange[0] ?? null, $turnRange[1] ?? null];
        try {
            $directMessages = $this->findMessagesSimilarWithinConversation($queryEmbedding, $conversationId, $overFetch, $turnFrom, $turnTo);
        } catch (Throwable $vectorSearchError) {
            $this->logVectorSearchFailure($vectorSearchError, 'search within conversation ' . $conversationId . ' runs without the message vector leg');
            $directMessages = [];
        }

        // (b) node-region expansion: each matched node → its best in-range messages (the summary itself is dropped).
        try {
            $nodeExpandedMessages = $this->expandNodeRegionsToMessages($queryEmbedding, $conversationId, $overFetch);
        } catch (Throwable $nodeSearchError) {
            $this->logVectorSearchFailure($nodeSearchError, 'search within conversation ' . $conversationId . ' runs without the compaction-node leg');
            $nodeExpandedMessages = [];
        }

        // (c) BM25/keyword leg — lexical complement (exact terms/names the embedding misses, no embedding needed).
        $keywordMessages = $this->findMessagesByKeywordWithinConversation($query, $conversationId, $overFetch, $turnFrom, $turnTo);

        // Build the messageId → message map + the ranked id-lists for fusion (dense + node + keyword + recency).
        $messagesById = $this->indexMessagesById($directMessages, $nodeExpandedMessages, $keywordMessages);
        $directRanking = $this->rankingIds($directMessages);
        $nodeRanking = $this->rankingIds($nodeExpandedMessages);
        $keywordRanking = $this->rankingIds($keywordMessages);
        $recencyRanking = $this->recencyRanking($messagesById);

        $fusedIds = $this->reciprocalRankFusion([$directRanking, $nodeRanking, $keywordRanking, $recencyRanking]);
        $fusedMessages = [];
        foreach ($fusedIds as $messageId) {
            if (isset($messagesById[$messageId])) {
                $fusedMessages[] = $messagesById[$messageId];
            }
        }

        $rankedMessages = $this->rerank($query, $fusedMessages, $conversation->account ?? null);
        $rankedMessages = array_slice($rankedMessages, 0, $limit);

        $hits = [];
        $rank = 0;
        $total = max(count($rankedMessages), 1);
        foreach ($rankedMessages as $message) {
            $hits[] = new SemanticSearchHit(
                messageId: isset($message->id) ? (int)$message->id : null,
                indexInConversation: $message->indexInConversation ?? null,
                role: $message->role ?? null,
                created: $message->getCreatedTime(),
                updated: $message->getModifiedTime(),
                excerpt: $this->windowExcerpt(AIConversationMessage::toSearchableText($message->message ?? ''), $query, $excerptChars),
                relevance: round(1.0 - ($rank / $total) * 0.5, 4), // graded by the rerank order (best-first)
            );
            $rank++;
        }
        return $hits;
    }

    /**
     * The LLM precision stage: rerank the vector candidates by true relevance to the query
     * via the FAST_CHEAP scope (fastest-provider, non-agentic, cheap — reranking N short candidates is light
     * classification, not generation, and the user waits on a search → latency-first). Only the first
     * {@see MAX_RERANK_CANDIDATES} candidates (best-first) are rendered and sent; the rest is dropped. When the call
     * fails, the input order of those candidates is returned unchanged.
     *
     * @param AIConversationMessage[] $candidates
     * @return AIConversationMessage[]
     */
    public function rerank(string $query, array $candidates, ?Account $budgetAccount = null): array
    {
        $candidates = array_slice(array_values($candidates), 0, self::MAX_RERANK_CANDIDATES);
        if (count($candidates) <= 1) {
            return $candidates;
        }
        // Feed the model a bounded snippet per candidate (cheap+fast: short classification, not generation).
        $texts = array_map(
            fn (AIConversationMessage $message): string => $this->windowExcerpt(AIConversationMessage::toSearchableText((string)($message->message ?? '')), $query, self::RERANK_CANDIDATE_CHARS),
            $candidates
        );
        $reordered = [];
        foreach ($this->rerankTextIndices($query, $texts, $budgetAccount) as $candidateIndex) {
            if (isset($candidates[$candidateIndex])) {
                $reordered[] = $candidates[$candidateIndex];
            }
        }
        return $reordered;
    }

    /**
     * The generic LLM precision primitive (shared by message search, memory search, both endpoints): given the query
     * and the candidate TEXTS (index-aligned, best-first), the candidate indices the model judges RELEVANT, best-first.
     * Delegates to ddd-ai's {@see AIPassageRerankService::rerankPassageIndices()}: at most 40 candidates of 400
     * characters are sent, a parseable verdict is honoured exactly (omitted candidates are dropped, an empty verdict is
     * an empty result), only a failed call falls back to the input order, a verdict is cached for 600 s.
     *
     * @param string[] $texts
     * @return int[]
     */
    public function rerankTextIndices(string $query, array $texts, ?Account $budgetAccount = null): array
    {
        /** @var AIPassageRerankService $aiPassageRerankService */
        $aiPassageRerankService = DDDService::instance()->getService(AIPassageRerankService::class);
        return $aiPassageRerankService->rerankPassageIndices($query, $texts, $budgetAccount);
    }

    /**
     * The verdict {@see rerankTextIndices()} stored for the same query over the same candidate texts (in the same
     * order) within {@see RERANK_VERDICT_CACHE_TTL_SECONDS}; null when none is stored or the cache is not reachable.
     * The key is a hash of the query and the texts, so a changed or new message is a new key.
     *
     * @param string[] $texts
     * @return int[]|null
     * @deprecated {@see rerankTextIndices()} no longer reads it: the verdict cache is AIPassageRerankService's.
     */
    protected function findCachedRerankVerdict(string $query, array $texts): ?array
    {
        try {
            $cachedVerdict = Cache::instance()->get($this->buildRerankVerdictCacheKey($query, $texts));
        } catch (Throwable) {
            return null;
        }
        if (!is_array($cachedVerdict)) {
            return null;
        }
        $count = count($texts);
        $verdict = [];
        foreach ($cachedVerdict as $candidateIndex) {
            if (!is_int($candidateIndex) || $candidateIndex < 0 || $candidateIndex >= $count) {
                return null;
            }
            $verdict[] = $candidateIndex;
        }
        return $verdict;
    }

    /**
     * Stores the verdict of {@see rerankTextIndices()} for {@see findCachedRerankVerdict()}; a cache that is not
     * reachable stores nothing (the next search asks the model again).
     *
     * @param string[] $texts
     * @param int[] $verdict
     * @deprecated {@see rerankTextIndices()} no longer reads it: the verdict cache is AIPassageRerankService's.
     */
    protected function storeRerankVerdict(string $query, array $texts, array $verdict): void
    {
        try {
            Cache::instance()->set($this->buildRerankVerdictCacheKey($query, $texts), $verdict, self::RERANK_VERDICT_CACHE_TTL_SECONDS);
        } catch (Throwable) {
            // no cache: the search works, a repeated search asks the model again
        }
    }

    /**
     * @param string[] $texts
     * @deprecated {@see rerankTextIndices()} no longer reads it: the verdict cache is AIPassageRerankService's.
     */
    protected function buildRerankVerdictCacheKey(string $query, array $texts): string
    {
        return self::RERANK_VERDICT_CACHE_KEY_PREFIX . hash('sha256', json_encode([trim($query), array_values($texts)], JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE));
    }

    /**
     * Search the ACCOUNT's persistent memories (the `search_memory` tool) — the SAME primitive over a
     * different store: vector recall (the memory component's similar memories, {@see AgentMemoriesService::findSimilarMemories()};
     * none without a memory component) → FAST_CHEAP rerank → windowed excerpts. The
     * agent path passes a large `$excerptChars` (0 = full memory text). Returns {@see SemanticSearchHit}[] best-first;
     * the memory TYPE rides in the hit's `role` slot, the memory text in the excerpt.
     * `$agentSpace` is the space the search runs for: the memories that apply to it are searched; without a space the
     * search runs at account level and reads the account-wide memories only — never those of the account's spaces.
     *
     * @return SemanticSearchHit[]
     */
    public function searchMemory(
        int $accountId,
        ?AgentSpace $agentSpace,
        string $query,
        int $limit = 5,
        int $excerptChars = 0,
        ?Account $budgetAccount = null
    ): array {
        if (trim($query) === '') {
            return [];
        }
        $overFetch = max($limit * self::OVERFETCH_FACTOR, $limit);
        /** @var AgentMemoriesService $agentMemoriesService */
        $agentMemoriesService = DDDService::instance()->getService(AgentMemoriesService::class);
        $memories = array_values(
            $agentMemoriesService->findSimilarMemories($query, $accountId, $agentSpace, $overFetch)->getElements()
        );
        if ($memories === []) {
            return [];
        }
        // Window each memory to a query-anchored snippet (a SOLUTION/FACT is TEXT-typed and can be long) — same flood
        // guard as the message paths; rerankTextIndices hard-caps it again as a backstop.
        $texts = array_map(
            fn ($memory): string => $this->windowExcerpt((string)($memory->content ?? ''), $query, self::RERANK_CANDIDATE_CHARS),
            $memories
        );
        $order = $this->rerankTextIndices($query, $texts, $budgetAccount);

        $hits = [];
        foreach (array_slice($order, 0, $limit) as $memoryIndex) {
            $memory = $memories[$memoryIndex] ?? null;
            if ($memory === null) {
                continue;
            }
            $hits[] = new SemanticSearchHit(
                messageId: $memory->memoryId,
                indexInConversation: null,
                role: $memory->memoryType,
                created: $memory->createdTime,
                updated: $memory->modifiedTime,
                excerpt: $this->windowExcerpt((string)($memory->content ?? ''), $query, $excerptChars),
                relevance: 1.0,
            );
        }
        return $hits;
    }

    /**
     * Search the conversations of ONE account (episodic recall): the SAME primitive over the
     * account's message corpus → FAST_CHEAP rerank → cap PER conversation (so the result spans chats) → hits
     * carrying their `conversationId` (which chat + when). Every one of the three retrieval queries filters on the
     * conversation's `accountId`; the read rights of the authenticated account apply on top. The filter holds for an
     * account with the admin role too, whose read rights alone restrict nothing. The rerank is attributed to the
     * same account.
     *
     * With `$searchableAgentSpaceIds` the conversations of those spaces (any account) are searched too
     * ({@see AgentConversationRecallService::findSearchableAgentSpaceIds()}). Their rows lie outside the row rights of
     * the conversation tables, so the three retrieval legs then run with the row rights lifted
     * ({@see liftRowRightsForScope()}): every query of a leg carries the scope (account OR spaces) and the
     * filters of the search. The query embedding, the rerank and the hidden/eval filters run under the rights. Where a
     * space does not authorize the read ({@see isAgentSpaceAuthorizingConversationReads()}), a conversation of another
     * account in it is found only when `$account` — the acting account, the reader — may read it under its conversation
     * read rights: the rule is part of the queries of the three legs ({@see openReaderRuleOfSearchScope()}), so the
     * reader's own hits are never pushed out of the candidates by rows it cannot see, and the fused candidates are
     * checked once more ({@see findIdsOfConversationsReadableInSearchScope()}).
     *
     * @param int[] $searchableAgentSpaceIds
     * @return SemanticSearchHit[]
     */
    public function searchAcrossConversations(
        Account $account,
        string $query,
        int $limit = 5,
        int $excerptChars = 0,
        array $searchableAgentSpaceIds = []
    ): array {
        $this->forgetTimingsOfLastSearchAcrossConversations();
        if (trim($query) === '' || !isset($account->id)) {
            return [];
        }
        return $this->searchAcrossConversationsInScope(
            $account,
            $query,
            $limit,
            $excerptChars,
            DBAIConversations::normalizePositiveIds($searchableAgentSpaceIds)
        );
    }

    /**
     * {@see searchAcrossConversations()} kept to the conversations of the history filter `$agentSpaceConversationsFilter`
     * (one space, one history kind: {@see AgentSpaceConversationsFilter}, the filter of the conversations list): every
     * leg applies it inside its query, so the hits fill the limit. Without a filter exactly that method.
     *
     * @param int[] $searchableAgentSpaceIds
     * @return SemanticSearchHit[]
     */
    public function searchAcrossConversationsWithHistoryFilter(
        Account $account,
        string $query,
        int $limit,
        int $excerptChars,
        array $searchableAgentSpaceIds,
        ?AgentSpaceConversationsFilter $agentSpaceConversationsFilter
    ): array {
        if ($agentSpaceConversationsFilter === null) {
            return $this->searchAcrossConversations($account, $query, $limit, $excerptChars, $searchableAgentSpaceIds);
        }
        $this->forgetTimingsOfLastSearchAcrossConversations();
        if (trim($query) === '' || !isset($account->id)) {
            return [];
        }
        return $this->searchAcrossConversationsInScopeWithHistoryFilter(
            $account,
            $query,
            $limit,
            $excerptChars,
            DBAIConversations::normalizePositiveIds($searchableAgentSpaceIds),
            $agentSpaceConversationsFilter
        );
    }

    /**
     * Lifts the row rights when `$searchableAgentSpaceIds` is not empty (the scope condition of the queries that follow
     * is then the authorization). Returns whether it lifted them; the caller passes that to
     * {@see restoreRowRightsAfterScope()} in `finally`.
     *
     * @param int[] $searchableAgentSpaceIds
     */
    protected function liftRowRightsForScope(array $searchableAgentSpaceIds): bool
    {
        if ($searchableAgentSpaceIds === []) {
            return false;
        }
        DDDService::instance()->deactivateEntityRightsRestrictions();
        return true;
    }

    /** Restores the row rights {@see liftRowRightsForScope()} lifted */
    protected function restoreRowRightsAfterScope(bool $rowRightsLifted): void
    {
        if ($rowRightsLifted) {
            DDDService::instance()->restoreEntityRightsRestrictionsStateSnapshot();
        }
    }

    /**
     * The search of {@see searchAcrossConversations()} over the scope: the account's conversations and those of
     * `$searchableAgentSpaceIds`.
     *
     * @param int[] $searchableAgentSpaceIds
     * @return SemanticSearchHit[]
     */
    protected function searchAcrossConversationsInScope(
        Account $account,
        string $query,
        int $limit,
        int $excerptChars,
        array $searchableAgentSpaceIds
    ): array {
        return $this->searchAcrossConversationsInScopeWithHistoryFilter($account, $query, $limit, $excerptChars, $searchableAgentSpaceIds, null);
    }

    /**
     * {@see searchAcrossConversationsInScope()} with the history filter (null = none: the legs of the search without it,
     * so a host's override of a leg keeps working).
     *
     * @param int[] $searchableAgentSpaceIds
     * @return SemanticSearchHit[]
     */
    protected function searchAcrossConversationsInScopeWithHistoryFilter(
        Account $account,
        string $query,
        int $limit,
        int $excerptChars,
        array $searchableAgentSpaceIds,
        ?AgentSpaceConversationsFilter $agentSpaceConversationsFilter
    ): array {
        $searchTimings = new ConversationSearchTimings();
        $this->timingsOfLastSearchAcrossConversations = $searchTimings;
        $searchStartedAt = hrtime(true);
        // no query embedding → the vector legs find nothing, the keyword leg still answers
        $queryEmbedding = $this->embedQueryOrEmptyEmbedding($query);
        $stageStartedAt = $searchTimings->addStage('embedQuery', $searchStartedAt);
        $overFetch = $this->calculateCandidatesPerLeg($limit);

        // the reader's rule inside the three legs' queries where a space does not authorize the read: a conversation of
        // another account the reader cannot read never takes a candidate slot of the reader's own hits
        $readerRuleOpened = $this->openReaderRuleOfSearchScope($account, $searchableAgentSpaceIds);
        $stageStartedAt = $searchTimings->addStage('readerRule', $stageStartedAt);
        try {
            // (a) direct leaf hits across the account's conversations. Like (b), a failing vector query (a bad row, the
            // index) must never take the whole search of the account down: it degrades to the node and keyword legs.
            try {
                $directMessages = $this->findMessagesSimilarAcrossConversationsWithHistoryFilter($account, $queryEmbedding, $overFetch, $searchableAgentSpaceIds, $agentSpaceConversationsFilter);
            } catch (Throwable $vectorSearchError) {
                $this->logVectorSearchFailure($vectorSearchError, 'search across the conversations of account ' . $account->id . ' runs without the message vector leg');
                $directMessages = [];
            }
            $stageStartedAt = $searchTimings->addStage('messageVectorLeg', $stageStartedAt, count($directMessages));

            // (b) RAPTOR node-region expansion ACROSS conversations: each matched compaction-node summary → its best
            // in-range messages (in that node's OWN conversation, the summary itself dropped). Recalls a topic that was
            // COMPACTED in any past conversation — the summary matches even when no single raw leaf does — exactly the
            // (b) path searchWithinConversation already has; this brings the cross-conversation search to the same hybrid.
            // The node path is an ENHANCEMENT over the leaf baseline — a failure here must never break the core recall
            // (graceful degrade to leaf-only, same spirit as the rerank fallback).
            try {
                $nodeExpandedMessages = $this->expandNodeRegionsToMessagesAcrossConversationsWithHistoryFilter($account, $queryEmbedding, $overFetch, $searchableAgentSpaceIds, $agentSpaceConversationsFilter);
            } catch (Throwable $nodeSearchError) {
                $this->logVectorSearchFailure($nodeSearchError, 'search across the conversations of account ' . $account->id . ' runs without the compaction-node leg');
                $nodeExpandedMessages = [];
            }
            $stageStartedAt = $searchTimings->addStage('nodeLeg', $stageStartedAt, count($nodeExpandedMessages));

            // (c) BM25/keyword leg across the account's conversations — lexical complement.
            $keywordMessages = $this->findMessagesByKeywordAcrossConversationsWithHistoryFilter($account, $query, $overFetch, $searchableAgentSpaceIds, $agentSpaceConversationsFilter);
            $stageStartedAt = $searchTimings->addStage('keywordLeg', $stageStartedAt, count($keywordMessages));
        } finally {
            $this->closeReaderRuleOfSearchScope($readerRuleOpened);
        }

        // Fuse the ranked id-lists (dense + node + keyword + recency) then sharpen with the rerank — same as within-conversation.
        $messagesById = $this->indexMessagesById($directMessages, $nodeExpandedMessages, $keywordMessages);
        $directRanking = $this->rankingIds($directMessages);
        $nodeRanking = $this->rankingIds($nodeExpandedMessages);
        $keywordRanking = $this->rankingIds($keywordMessages);
        $recencyRanking = $this->recencyRanking($messagesById);
        $fusedMessages = [];
        foreach ($this->reciprocalRankFusion([$directRanking, $nodeRanking, $keywordRanking, $recencyRanking]) as $messageId) {
            if (isset($messagesById[$messageId])) {
                $fusedMessages[] = $messagesById[$messageId];
            }
        }
        $stageStartedAt = $searchTimings->addStage('fusion', $stageStartedAt, count($fusedMessages));
        // an eval run is no owner history — its conversations never answer "what did we talk about" (unless the history
        // filter asks for them)
        if (!($agentSpaceConversationsFilter?->includeEvalRunConversations ?? false)) {
            $fusedMessages = $this->withoutMessagesOfEvalRuns($fusedMessages);
        }
        // the platform's own runs are no conversation the customer had
        $fusedMessages = $this->withoutMessagesOfCustomerHiddenConversations($fusedMessages);
        // a private conversation is never searched (the queries leave it out already; this holds for a host's legs too)
        $fusedMessages = $this->withoutMessagesOfPrivateConversations($fusedMessages);
        // a conversation of another account in a space that does not authorize the read: only under the reader's rights
        if ($searchableAgentSpaceIds !== []) {
            $fusedMessages = $this->withoutMessagesOfConversationsTheReaderMayNotRead($fusedMessages, $account);
        }
        $stageStartedAt = $searchTimings->addStage('postFilter', $stageStartedAt, count($fusedMessages));
        if ($fusedMessages === []) {
            $searchTimings->addStage('total', $searchStartedAt);
            return [];
        }
        // the rerank sees the first MAX_RERANK_CANDIDATES: spread them over the conversations first
        $fusedMessages = $this->spreadCandidatesOverConversations($fusedMessages, self::MAX_RERANK_CANDIDATES_PER_CONVERSATION);
        $rankedMessages = $this->rerank($query, $fusedMessages, $account);
        // a message holding every word of the query is a hit: the rerank orders it, never drops it
        $rankedMessages = $this->withMessagesHoldingEveryQueryWordAppended($rankedMessages, $fusedMessages, $query);
        $stageStartedAt = $searchTimings->addStage('rerank', $stageStartedAt, min(count($fusedMessages), self::MAX_RERANK_CANDIDATES));

        $hits = [];
        $perConversationCount = [];
        $rank = 0;
        $total = max(count($rankedMessages), 1);
        foreach ($rankedMessages as $message) {
            $conversationId = $message->aiConversationId ?? null;
            // Cap per conversation so one chat can't crowd out the rest (E4 grouping intent).
            if ($conversationId !== null) {
                if (($perConversationCount[$conversationId] ?? 0) >= self::MAX_HITS_PER_CONVERSATION) {
                    $rank++;
                    continue;
                }
                $perConversationCount[$conversationId] = ($perConversationCount[$conversationId] ?? 0) + 1;
            }
            $hits[] = new SemanticSearchHit(
                messageId: isset($message->id) ? (int)$message->id : null,
                indexInConversation: $message->indexInConversation ?? null,
                role: $message->role ?? null,
                created: $message->getCreatedTime(),
                updated: $message->getModifiedTime(),
                excerpt: $this->windowExcerpt(AIConversationMessage::toSearchableText((string)($message->message ?? '')), $query, $excerptChars),
                relevance: round(1.0 - ($rank / $total) * 0.5, 4), // graded by the rerank order (best-first), matching searchWithinConversation
                conversationId: $conversationId,
            );
            $rank++;
            if (count($hits) >= $limit) {
                break;
            }
        }
        $searchTimings->addStage('hits', $stageStartedAt, count($hits));
        $searchTimings->addStage('total', $searchStartedAt);
        return $hits;
    }

    /**
     * Opens the reader's rule ({@see ConversationSearchReaderRule}) for the queries of a search across the
     * conversations of `$readerAccount` and `$searchableAgentSpaceIds`, when at least one of those spaces does not
     * authorize the read ({@see findAgentSpaceIdsNotAuthorizingConversationReads()}): the scope condition of every
     * query then holds the reader's conversation read rights for those spaces. Returns whether it opened one (none: the
     * queries stay exactly as without the rule); the caller passes that to {@see closeReaderRuleOfSearchScope()} in
     * `finally`. The search across conversations, the recall candidates and the read of a found conversation open it;
     * a host that runs its own scope query opens it the same way.
     *
     * @param int[] $searchableAgentSpaceIds
     */
    public function openReaderRuleOfSearchScope(Account $readerAccount, array $searchableAgentSpaceIds): bool
    {
        if ((int)($readerAccount->id ?? 0) < 1) {
            return false;
        }
        $agentSpaceIdsNotAuthorizingReads = $this->findAgentSpaceIdsNotAuthorizingConversationReads($searchableAgentSpaceIds, $readerAccount);
        if ($agentSpaceIdsNotAuthorizingReads === []) {
            return false;
        }
        ConversationSearchReaderRule::open(new ConversationSearchReaderRule($readerAccount, $agentSpaceIdsNotAuthorizingReads));
        return true;
    }

    /** Closes the rule {@see openReaderRuleOfSearchScope()} opened */
    public function closeReaderRuleOfSearchScope(bool $readerRuleOpened): void
    {
        if ($readerRuleOpened) {
            ConversationSearchReaderRule::close();
        }
    }

    /**
     * Of `$agentSpaceIds`, the spaces that do NOT authorize `$readerAccount` to read every conversation in them
     * ({@see isAgentSpaceAuthorizingConversationReads()}); ascending. Default (the setting on): none.
     *
     * @param int[] $agentSpaceIds
     * @return int[]
     */
    public function findAgentSpaceIdsNotAuthorizingConversationReads(array $agentSpaceIds, Account $readerAccount): array
    {
        $agentSpaceIdsNotAuthorizingReads = [];
        foreach (DBAIConversations::normalizePositiveIds($agentSpaceIds) as $agentSpaceId) {
            if (!$this->isAgentSpaceAuthorizingConversationReads($agentSpaceId, $readerAccount)) {
                $agentSpaceIdsNotAuthorizingReads[] = $agentSpaceId;
            }
        }
        return $agentSpaceIdsNotAuthorizingReads;
    }

    /**
     * The dense leg within one conversation: its messages nearest to the query embedding, optionally in a turn range.
     *
     * @return AIConversationMessage[]
     */
    protected function findMessagesSimilarWithinConversation(TextEmbedding $queryEmbedding, int $conversationId, int $overFetch, ?int $turnFrom, ?int $turnTo): array
    {
        return array_values(
            $this->getMessagesRepoClassInstance()->findSimilarByEmbedding($queryEmbedding, $conversationId, $overFetch, $turnFrom, $turnTo)?->getElements() ?? []
        );
    }

    /**
     * The keyword leg within one conversation: its FULLTEXT matches of the query, best first.
     *
     * @return AIConversationMessage[]
     */
    protected function findMessagesByKeywordWithinConversation(string $query, int $conversationId, int $overFetch, ?int $turnFrom, ?int $turnTo): array
    {
        return array_values(
            $this->getMessagesRepoClassInstance()->findByKeyword($query, $conversationId, $overFetch, $turnFrom, $turnTo)?->getElements() ?? []
        );
    }

    /**
     * The dense leg across the account's conversations: the messages nearest to the query embedding.
     *
     * @param int[] $searchableAgentSpaceIds
     * @return AIConversationMessage[]
     */
    protected function findMessagesSimilarAcrossConversations(Account $account, TextEmbedding $queryEmbedding, int $overFetch, array $searchableAgentSpaceIds = []): array
    {
        $rowRightsLifted = $this->liftRowRightsForScope($searchableAgentSpaceIds);
        try {
            return array_values(
                $this->getMessagesRepoClassInstance()->findSimilarAcrossConversationsByEmbedding($account, $queryEmbedding, $overFetch, $searchableAgentSpaceIds)?->getElements() ?? []
            );
        } finally {
            $this->restoreRowRightsAfterScope($rowRightsLifted);
        }
    }

    /**
     * The keyword leg across the account's conversations: the FULLTEXT matches of the query, best first.
     *
     * @param int[] $searchableAgentSpaceIds
     * @return AIConversationMessage[]
     */
    protected function findMessagesByKeywordAcrossConversations(Account $account, string $query, int $overFetch, array $searchableAgentSpaceIds = []): array
    {
        $rowRightsLifted = $this->liftRowRightsForScope($searchableAgentSpaceIds);
        try {
            return array_values(
                $this->getMessagesRepoClassInstance()->findByKeywordAcrossConversations($account, $query, $overFetch, $searchableAgentSpaceIds)?->getElements() ?? []
            );
        } finally {
            $this->restoreRowRightsAfterScope($rowRightsLifted);
        }
    }

    /**
     * {@see findMessagesSimilarAcrossConversations()} with the history filter; null = exactly that method.
     *
     * @param int[] $searchableAgentSpaceIds
     * @return AIConversationMessage[]
     */
    protected function findMessagesSimilarAcrossConversationsWithHistoryFilter(
        Account $account,
        TextEmbedding $queryEmbedding,
        int $overFetch,
        array $searchableAgentSpaceIds,
        ?AgentSpaceConversationsFilter $agentSpaceConversationsFilter
    ): array {
        if ($agentSpaceConversationsFilter === null) {
            return $this->findMessagesSimilarAcrossConversations($account, $queryEmbedding, $overFetch, $searchableAgentSpaceIds);
        }
        $rowRightsLifted = $this->liftRowRightsForScope($searchableAgentSpaceIds);
        try {
            return array_values(
                $this->getMessagesRepoClassInstance()->findSimilarAcrossConversationsByEmbeddingWithHistoryFilter(
                    $account,
                    $queryEmbedding,
                    $overFetch,
                    $searchableAgentSpaceIds,
                    $agentSpaceConversationsFilter
                )?->getElements() ?? []
            );
        } finally {
            $this->restoreRowRightsAfterScope($rowRightsLifted);
        }
    }

    /**
     * {@see findMessagesByKeywordAcrossConversations()} with the history filter; null = exactly that method.
     *
     * @param int[] $searchableAgentSpaceIds
     * @return AIConversationMessage[]
     */
    protected function findMessagesByKeywordAcrossConversationsWithHistoryFilter(
        Account $account,
        string $query,
        int $overFetch,
        array $searchableAgentSpaceIds,
        ?AgentSpaceConversationsFilter $agentSpaceConversationsFilter
    ): array {
        if ($agentSpaceConversationsFilter === null) {
            return $this->findMessagesByKeywordAcrossConversations($account, $query, $overFetch, $searchableAgentSpaceIds);
        }
        $rowRightsLifted = $this->liftRowRightsForScope($searchableAgentSpaceIds);
        try {
            return array_values(
                $this->getMessagesRepoClassInstance()->findByKeywordAcrossConversationsWithHistoryFilter(
                    $account,
                    $query,
                    $overFetch,
                    $searchableAgentSpaceIds,
                    $agentSpaceConversationsFilter
                )?->getElements() ?? []
            );
        } finally {
            $this->restoreRowRightsAfterScope($rowRightsLifted);
        }
    }

    /**
     * Of `$conversationIds` — conversations a search across conversations found in its scope (the reader's own and
     * those of the searchable spaces, read with the row rights lifted) — the ids the reader may see; ascending:
     *
     * - the reader's own conversations;
     * - a conversation of another account in a space that authorizes the read
     *   ({@see isAgentSpaceAuthorizingConversationReads()}, default: every space);
     * - any other one only when `$readerAccount` reads it under its conversation read rights
     *   ({@see DBAIConversations::findIdsOfConversationsReadableByAccountAmong()}).
     *
     * The reader is the ACTING account (the owner of the conversation the turn or the tool call runs in, else the
     * signed-in account), never only the authenticated account: a worker has no request. Fail closed: without a reader
     * (null, or no id) none.
     *
     * @param int[] $conversationIds
     * @param Account|null $readerAccount
     * @return int[]
     */
    public function findIdsOfConversationsReadableInSearchScope(array $conversationIds, ?Account $readerAccount): array
    {
        $conversationIds = DBAIConversations::normalizePositiveIds($conversationIds);
        if ($conversationIds === [] || !$readerAccount instanceof Account || (int)($readerAccount->id ?? 0) < 1) {
            return [];
        }
        /** @var DBAIConversations $conversationsRepository */
        $conversationsRepository = AIConversations::getRepoClassInstance();
        $readableConversationIds = $conversationsRepository->findIdsOfConversationsOfAccountAmong($conversationIds, (int)$readerAccount->id);
        $conversationIdsOfOtherAccounts = array_values(array_diff($conversationIds, $readableConversationIds));
        if ($conversationIdsOfOtherAccounts === []) {
            return $readableConversationIds;
        }
        $authorizingAgentSpaceIds = [];
        foreach ($conversationsRepository->findAgentSpaceIdsOfConversations($conversationIdsOfOtherAccounts) as $agentSpaceId) {
            if ($this->isAgentSpaceAuthorizingConversationReads($agentSpaceId, $readerAccount)) {
                $authorizingAgentSpaceIds[] = $agentSpaceId;
            }
        }
        // a personal space of another account never authorizes, a shared space only its members (a reader of every row excepted)
        /** @var AgentAccountRightsService $agentAccountRightsService */
        $agentAccountRightsService = DDDService::instance()->getService(AgentAccountRightsService::class);
        if (!$agentAccountRightsService->isAccountReaderOfAllAgentRows($readerAccount)) {
            /** @var AgentSpaceAnchorsService $agentSpaceAnchorsService */
            $agentSpaceAnchorsService = DDDService::instance()->getService(AgentSpaceAnchorsService::class);
            $authorizingAgentSpaceIds = array_values(array_diff(
                $authorizingAgentSpaceIds,
                $agentSpaceAnchorsService->findAgentSpaceIdsNotSearchableByAccountIdAmong($authorizingAgentSpaceIds, (int)$readerAccount->id)
            ));
        }
        $readableConversationIds = array_merge(
            $readableConversationIds,
            $conversationsRepository->findIdsOfConversationsInAgentSpacesAmong($conversationIdsOfOtherAccounts, $authorizingAgentSpaceIds)
        );
        $conversationIdsToCheck = array_values(array_diff($conversationIdsOfOtherAccounts, $readableConversationIds));
        if ($conversationIdsToCheck !== []) {
            $readableConversationIds = array_merge(
                $readableConversationIds,
                $conversationsRepository->findIdsOfConversationsReadableByAccountAmong($conversationIdsToCheck, $readerAccount)
            );
        }
        return DBAIConversations::normalizePositiveIds($readableConversationIds);
    }

    /**
     * HOST HOOK: whether the searchable space `$agentSpaceId` authorizes `$readerAccount` to find and read every
     * conversation in it, whose account it is (true), or whether a conversation of another account in it needs the
     * reader's conversation read rights (false). Default: the setting {@see AGENT_SPACE_AUTHORIZES_READING_SETTING}
     * (`AI.conversationRecall.agentSpaceAuthorizesReading`, default true: the space is the authorization). A host that
     * decides per space (a team space authorizes, a space a main account shares with its sub-accounts does not)
     * answers here.
     */
    protected function isAgentSpaceAuthorizingConversationReads(int $agentSpaceId, Account $readerAccount): bool
    {
        $settingValue = Config::getSetting(static::AGENT_SPACE_AUTHORIZES_READING_SETTING);
        if ($settingValue === null) {
            return true;
        }
        return filter_var($settingValue, FILTER_VALIDATE_BOOLEAN, FILTER_NULL_ON_FAILURE) ?? true;
    }

    /**
     * The candidates without the messages of conversations the reader may not see
     * ({@see findIdsOfConversationsReadableInSearchScope()}); a message without a conversation is dropped too.
     *
     * @param AIConversationMessage[] $messages
     * @return AIConversationMessage[]
     */
    protected function withoutMessagesOfConversationsTheReaderMayNotRead(array $messages, ?Account $readerAccount): array
    {
        $conversationIds = [];
        foreach ($messages as $message) {
            if (($message->aiConversationId ?? null) !== null) {
                $conversationIds[] = (int)$message->aiConversationId;
            }
        }
        if ($conversationIds === []) {
            return [];
        }
        $readableConversationIds = array_flip($this->findIdsOfConversationsReadableInSearchScope($conversationIds, $readerAccount));
        $readableMessages = [];
        foreach ($messages as $message) {
            if (($message->aiConversationId ?? null) !== null && isset($readableConversationIds[(int)$message->aiConversationId])) {
                $readableMessages[] = $message;
            }
        }
        return $readableMessages;
    }

    /**
     * The candidates without the messages of conversations a customer never sees
     * ({@see \DDD\Domain\AI\Entities\Conversations\AIConversation::isHiddenFromCustomer()}). Fail-CLOSED: when the
     * lookup fails, nothing is returned rather than a hidden conversation's text.
     *
     * @param AIConversationMessage[] $messages
     * @return AIConversationMessage[]
     */
    protected function withoutMessagesOfCustomerHiddenConversations(array $messages): array
    {
        $conversationIds = [];
        foreach ($messages as $message) {
            if (($message->aiConversationId ?? null) !== null) {
                $conversationIds[(int)$message->aiConversationId] = true;
            }
        }
        if ($conversationIds === []) {
            return $messages;
        }
        try {
            $hiddenConversationIds = AIConversation::getService()->findCustomerHiddenConversationIds(array_keys($conversationIds));
        } catch (Throwable) {
            return [];
        }
        if ($hiddenConversationIds === []) {
            return $messages;
        }
        return array_values(array_filter(
            $messages,
            static fn (AIConversationMessage $message): bool => !in_array((int)($message->aiConversationId ?? 0), $hiddenConversationIds, true)
        ));
    }

    /**
     * The candidates without the messages of PRIVATE conversations ({@see AIConversation::isContentPrivate()}): their
     * texts are never searched, reranked or shown in a search. One id lookup over the candidates' conversations;
     * fail-closed — when the lookup fails, nothing is returned rather than a private conversation's text.
     *
     * @param AIConversationMessage[] $messages
     * @return AIConversationMessage[]
     */
    protected function withoutMessagesOfPrivateConversations(array $messages): array
    {
        $conversationIds = [];
        foreach ($messages as $message) {
            if (($message->aiConversationId ?? null) !== null) {
                $conversationIds[(int)$message->aiConversationId] = true;
            }
        }
        if ($conversationIds === []) {
            return $messages;
        }
        try {
            $privateConversationIds = $this->findPrivateConversationIdsAmong(array_keys($conversationIds));
        } catch (Throwable) {
            return [];
        }
        if ($privateConversationIds === []) {
            return $messages;
        }
        return array_values(array_filter(
            $messages,
            static fn (AIConversationMessage $message): bool => !in_array((int)($message->aiConversationId ?? 0), $privateConversationIds, true)
        ));
    }

    /**
     * The ids among `$conversationIds` whose conversation is private ({@see DBAIConversations::buildIsContentPrivatePredicate()}).
     *
     * @param int[] $conversationIds
     * @return int[]
     */
    protected function findPrivateConversationIdsAmong(array $conversationIds): array
    {
        $conversationsTableName = DBAIConversationModel::getTableName();
        return array_map('intval', EntityManagerFactory::getInstance()->getConnection()->fetchFirstColumn(
            'SELECT `privateConversation`.`id` FROM `' . $conversationsTableName . '` `privateConversation`'
            . ' WHERE `privateConversation`.`id` IN (:conversationIds) AND ' . DBAIConversations::buildIsContentPrivatePredicate('privateConversation'),
            ['conversationIds' => array_map('intval', $conversationIds)],
            ['conversationIds' => ArrayParameterType::INTEGER]
        ));
    }

    /**
     * The candidates without the messages of EVAL-run conversations (`runSettings.evalRun`): an eval conversation is
     * persisted like any other, but its owner is simulated. The history an eval SEEDS for a recall case
     * (`runSettings.evalSeededHistory`) stays. One id lookup over the candidates' conversations; fail-open — an
     * unreadable marker leaves the candidates as they are.
     *
     * @param AIConversationMessage[] $messages
     * @return AIConversationMessage[]
     */
    protected function withoutMessagesOfEvalRuns(array $messages): array
    {
        $conversationIds = [];
        foreach ($messages as $message) {
            if (($message->aiConversationId ?? null) !== null) {
                $conversationIds[(int)$message->aiConversationId] = true;
            }
        }
        if ($conversationIds === []) {
            return $messages;
        }
        try {
            $evalRunConversationIds = $this->findEvalRunConversationIdsAmong(array_keys($conversationIds));
        } catch (Throwable) {
            return $messages;
        }
        if ($evalRunConversationIds === []) {
            return $messages;
        }
        return array_values(array_filter(
            $messages,
            static fn (AIConversationMessage $message): bool => !in_array((int)($message->aiConversationId ?? 0), $evalRunConversationIds, true)
        ));
    }

    /**
     * The ids among `$conversationIds` whose conversation is an eval run (`runSettings.evalRun` is true) that holds
     * no seeded history (`runSettings.evalSeededHistory` is not true). The two marks are read as the text of the
     * JSON value and compared with the text `true`: an absent mark, JSON null and `false` are all "not true".
     *
     * @param int[] $conversationIds
     * @return int[]
     */
    protected function findEvalRunConversationIdsAmong(array $conversationIds): array
    {
        $sqlDialect = EntityManagerFactory::getDialect();
        $evalRunMarkSql = $sqlDialect->jsonFieldText('`runSettings`', 'evalRun');
        $evalSeededHistoryMarkSql = $sqlDialect->jsonFieldText('`runSettings`', 'evalSeededHistory');
        return array_map('intval', EntityManagerFactory::getInstance()->getConnection()->fetchFirstColumn(
            'SELECT `id` FROM `' . DBAIConversationModel::getTableName() . '` WHERE `id` IN (:conversationIds)'
            . " AND ($evalRunMarkSql) = 'true'"
            . " AND COALESCE(($evalSeededHistoryMarkSql), 'false') <> 'true'",
            ['conversationIds' => array_map('intval', $conversationIds)],
            ['conversationIds' => ArrayParameterType::INTEGER]
        ));
    }

    /**
     * The global "search all my chats" result: {@see searchAcrossConversations} flat
     * hits GROUPED by conversation, each group carrying the conversation's title + most-recent matched date, best-group
     * first. Frontend renders "in your chat '<title>' on <date> you said …" instead of a flat scatter. The title is the
     * summary the conversation holds already ({@see AIConversation::getSummaryWithoutGenerating()}); null when it
     * was never summarised. The search generates no summary: one generation is a model call of seconds per result.
     *
     * @return AIConversationSearchGroup[]
     */
    public function searchAcrossConversationsGrouped(Account $account, string $query, int $limit = 5, int $excerptChars = self::DEFAULT_EXCERPT_CHARS): array
    {
        return $this->searchAcrossConversationsGroupedWithHistoryFilter($account, $query, $limit, $excerptChars, null);
    }

    /**
     * {@see searchAcrossConversationsGrouped()} kept to the conversations of the history filter
     * `$agentSpaceConversationsFilter` (the filter of the conversations list, {@see AgentSpaceConversationsFilter}),
     * inside the queries; SHARED and ALL (or a shared space by id) search the colleagues' conversations of the caller's
     * shared spaces too ({@see findSearchableAgentSpaceIdsOfHistoryFilter()}). Null = the search above.
     *
     * @return AIConversationSearchGroup[]
     */
    public function searchAcrossConversationsGroupedWithHistoryFilter(
        Account $account,
        string $query,
        int $limit,
        int $excerptChars,
        ?AgentSpaceConversationsFilter $agentSpaceConversationsFilter
    ): array {
        // Over-fetch hits (cap per conversation already applied inside) so the grouping has several conversations to
        // show; the flat hits arrive best-first, so the first time a conversation appears is its best hit.
        $this->forgetTimingsOfLastSearchAcrossConversations();
        $hits = $agentSpaceConversationsFilter === null
            ? $this->searchAcrossConversations($account, $query, $limit * self::MAX_HITS_PER_CONVERSATION, $excerptChars)
            : $this->searchAcrossConversationsWithHistoryFilter(
                $account,
                $query,
                $limit * self::MAX_HITS_PER_CONVERSATION,
                $excerptChars,
                $this->findSearchableAgentSpaceIdsOfHistoryFilter($account, $agentSpaceConversationsFilter),
                $agentSpaceConversationsFilter
            );
        $groupsStartedAt = hrtime(true);

        // the conversations of the groups shown (the first `$limit` conversations of the hits), read in one query
        $groupConversationIds = [];
        foreach ($hits as $hit) {
            if ($hit->conversationId !== null && !isset($groupConversationIds[$hit->conversationId]) && count($groupConversationIds) < $limit) {
                $groupConversationIds[$hit->conversationId] = $hit->conversationId;
            }
        }
        /** @var array<int, AIConversation> $groupConversationsById method-local */
        $groupConversationsById = [];
        foreach ($this->loadConversationsForGroups(array_values($groupConversationIds))->getElements() as $groupConversation) {
            $groupConversationsById[(int)$groupConversation->id] = $groupConversation;
        }

        /** @var AIConversationSearchGroup[] $groupsByConversationId */
        $groupsByConversationId = [];
        foreach ($hits as $hit) {
            $conversationId = $hit->conversationId;
            if ($conversationId === null) {
                continue;
            }
            if (!isset($groupsByConversationId[$conversationId])) {
                if (count($groupsByConversationId) >= $limit) {
                    continue; // the groups shown are complete — a further conversation is neither loaded nor shown
                }
                $group = new AIConversationSearchGroup();
                $group->conversationId = $conversationId;
                $group->relevance = $hit->relevance;       // first hit = best (hits are best-first)
                $conversation = $groupConversationsById[$conversationId] ?? null;
                // The conversation's own created/modified timestamps (its changeHistory) — modifiedTime is its
                // most-recent activity. The FE needs both for each result it lists, hence they ride on the group.
                $group->created = $this->formatChangeTime($conversation?->getCreatedTime());
                $group->updated = $this->formatChangeTime($conversation?->getModifiedTime());
                $summary = $conversation?->getSummaryWithoutGenerating();
                // isset() (not ?->) — `title`/`text` are typed properties WITHOUT a default: on a summary that holds
                // neither, `$summary?->text` throws "must not be accessed before initialization" (the `?->` only
                // guards a null $summary). isset() is false for a null $summary and for an uninitialised property.
                $group->title = isset($summary->title) ? $summary->title : null;
                $group->summary = isset($summary->text) ? $summary->text : null;
                $groupsByConversationId[$conversationId] = $group;
            }
            $group = $groupsByConversationId[$conversationId];
            $group->hits[] = $hit;
        }
        // the conversations of the groups: one read for all of them
        $this->timingsOfLastSearchAcrossConversations?->addStage('groups', $groupsStartedAt, count($groupsByConversationId));
        $this->logTimingsOfSearchAcrossConversations('searchGrouped', $this->timingsOfLastSearchAcrossConversations, [
            'accountId' => isset($account->id) ? (int)$account->id : null,
            'groups' => count($groupsByConversationId),
        ]);

        return array_values($groupsByConversationId);
    }

    /**
     * The spaces of other accounts the history filter `$agentSpaceConversationsFilter` searches: the shared spaces whose
     * audience `$account` belongs to when the filter shows them (kind SHARED or ALL, or one of them by id) — the list of
     * that filter shows the colleagues' conversations there, so the search does too. None without a filter: the search
     * of the history keeps to the account's own conversations.
     *
     * @return int[]
     */
    protected function findSearchableAgentSpaceIdsOfHistoryFilter(Account $account, ?AgentSpaceConversationsFilter $agentSpaceConversationsFilter): array
    {
        if ($agentSpaceConversationsFilter === null || ($agentSpaceConversationsFilter->kind === null && $agentSpaceConversationsFilter->agentSpaceId === null)) {
            return [];
        }
        /** @var AgentSpaceAnchorsService $agentSpaceAnchorsService */
        $agentSpaceAnchorsService = DDDService::instance()->getService(AgentSpaceAnchorsService::class);
        $sharedAgentSpaceIds = $agentSpaceAnchorsService->findSharedAgentSpaceIdsOfMember($account);
        if ($agentSpaceConversationsFilter->agentSpaceId !== null) {
            return in_array($agentSpaceConversationsFilter->agentSpaceId, $sharedAgentSpaceIds, true) ? [$agentSpaceConversationsFilter->agentSpaceId] : [];
        }
        $showsSharedSpaces = in_array($agentSpaceConversationsFilter->kind, [AgentSpaceAnchor::KIND_SHARED, AgentSpaceConversationsFilter::KIND_ALL], true);
        return $showsSharedSpaces ? $sharedAgentSpaceIds : [];
    }

    /**
     * Load the conversation behind a search-result group ONCE so the group can read its title/summary AND its
     * created/modified timestamps off the same entity (instead of two finds). Read-only; returns null on any miss.
     */
    protected function loadConversationForGroup(int $conversationId): ?AIConversation
    {
        try {
            return AIConversation::getService()->find($conversationId);
        } catch (Throwable) {
            return null;
        }
    }

    /**
     * The conversations behind the search-result groups `$conversationIds`, read in ONE query under the read rights
     * ({@see DBAIConversations::findConversationsByIds()}); an id that cannot be read is left out, a failing read leaves
     * every group without its conversation (as {@see loadConversationForGroup()} does per group). A host that overrides
     * {@see loadConversationForGroup()} keeps its override: the groups are then read through it, one by one.
     *
     * @param int[] $conversationIds
     */
    public function loadConversationsForGroups(array $conversationIds): AIConversations
    {
        $conversations = AIConversations::newInstance();
        if ($conversationIds === []) {
            return $conversations;
        }
        if ($this->isOverriddenByASubclass('loadConversationForGroup')) {
            foreach ($conversationIds as $conversationId) {
                $conversation = $this->loadConversationForGroup((int)$conversationId);
                if ($conversation instanceof AIConversation) {
                    $conversations->add($conversation);
                }
            }
            return $conversations;
        }
        try {
            /** @var DBAIConversations $conversationsRepository */
            $conversationsRepository = AIConversations::getRepoClassInstance();
            return $conversationsRepository->findConversationsByIds($conversationIds);
        } catch (Throwable) {
            return $conversations;
        }
    }

    /**
     * Whether a subclass of this service (an application's) declares `$methodName`: a batched read then goes through
     * that per-item method as before the batching, so the application's override keeps working.
     */
    protected function isOverriddenByASubclass(string $methodName): bool
    {
        return (new ReflectionMethod($this, $methodName))->getDeclaringClass()->getName() !== self::class;
    }

    /**
     * Window a message down to `$chars` around the first query-term hit (so the excerpt shows WHY it matched), with
     * ellipses when trimmed. `$chars <= 0` returns the full text (the agent path reasons over content directly). Pure.
     */
    public function windowExcerpt(string $text, string $query, int $chars): string
    {
        $text = trim($text);
        if ($chars <= 0 || mb_strlen($text) <= $chars) {
            return $text;
        }
        $matchPos = $this->firstQueryTermPosition($text, $query);
        if ($matchPos === null) {
            return rtrim(mb_substr($text, 0, $chars)) . '…';
        }
        $start = max(0, $matchPos - (int)($chars / 2));
        $excerpt = mb_substr($text, $start, $chars);
        return ($start > 0 ? '…' : '') . trim($excerpt) . ($start + $chars < mb_strlen($text) ? '…' : '');
    }

    /** Lowest case-insensitive position of any ≥3-char query word in the text, or null when none occur. */
    protected function firstQueryTermPosition(string $text, string $query): ?int
    {
        $haystack = mb_strtolower($text);
        $best = null;
        foreach (preg_split('/\s+/', mb_strtolower(trim($query))) ?: [] as $term) {
            if (mb_strlen($term) < 3) {
                continue;
            }
            $pos = mb_strpos($haystack, $term);
            if ($pos !== false && ($best === null || $pos < $best)) {
                $best = $pos;
            }
        }
        return $best;
    }

    /**
     * For each compaction node whose summary matches, pull its best in-range messages (node→messages resolution). The
     * node summary is the recall accelerator (matches a region's THEME even when no single message says it verbatim);
     * the messages of its `[coveredFrom, coveredTo]` range are the response units.
     *
     * @return AIConversationMessage[]
     */
    protected function expandNodeRegionsToMessages(TextEmbedding $queryEmbedding, int $conversationId, int $overFetch): array
    {
        $nodes = $this->getCompactionNodesRepoClassInstance()->findSimilarByEmbedding($queryEmbedding, $conversationId, $overFetch)
            ?? AIConversationCompactionNodes::newInstance();
        // the nodes of this query are the conversation's: its id is the node's conversation
        return $this->findBestMessagesOfCompactionNodes($queryEmbedding, $nodes, []);
    }

    /**
     * The node→messages resolution of a node leg, batched: for each node of `$compactionNodes` (in their order, the
     * nearest first) its best {@see MESSAGES_PER_NODE} messages inside its covered range of its own conversation, nearest
     * to the query first — the messages one vector query per node gave
     * ({@see DBAIConversationMessages::findSimilarByEmbedding()} with the node's range), from one range query per
     * {@see COMPACTION_NODES_PER_RANGE_QUERY} nodes
     * ({@see DBAIConversationMessages::iterateMessageSearchPositionsInCompactionNodeRanges()}) and one query that loads
     * the kept messages ({@see DBAIConversationMessages::findWithSearchHitColumnsByIds()}). A node of a conversation in
     * `$conversationIdsOfDialogueOnly` (another account's) keeps only dialogue, picked among the nearest
     * {@see MESSAGES_PER_NODE} × {@see OVERFETCH_FACTOR} rows of its range. A message two nodes keep is listed for each.
     * Nodes without a conversation or a range are skipped. The read rights (or their lifting) of the caller apply.
     * The number of queries it ran is {@see $messageQueryCountOfLastNodeResolution} afterwards.
     *
     * @param int[] $conversationIdsOfDialogueOnly
     * @return AIConversationMessage[]
     */
    protected function findBestMessagesOfCompactionNodes(TextEmbedding $queryEmbedding, AIConversationCompactionNodes $compactionNodes, array $conversationIdsOfDialogueOnly): array
    {
        $messageQueryCount = 0;
        $dialogueOnlyConversationIds = array_flip(DBAIConversations::normalizePositiveIds($conversationIdsOfDialogueOnly));
        /** @var AIConversationCompactionNode[] $servedNodes method-local: the nodes with a conversation and a range */
        $servedNodes = [];
        foreach ($compactionNodes->getElements() as $compactionNode) {
            if (($compactionNode->aiConversationId ?? null) === null
                || ($compactionNode->coveredFromMessageIndex ?? null) === null
                || ($compactionNode->coveredToMessageIndex ?? null) === null
            ) {
                continue;
            }
            $servedNodes[] = $compactionNode;
        }
        $messagesRepository = $this->getMessagesRepoClassInstance();
        /** @var array<int, int[]> $keptMessageIdsByNodeNumber method-local: the ids each node keeps, nearest first */
        $keptMessageIdsByNodeNumber = [];
        foreach (array_chunk(array_keys($servedNodes), max(1, static::COMPACTION_NODES_PER_RANGE_QUERY)) as $nodeNumbersOfRangeQuery) {
            $rangeQueryNodes = AIConversationCompactionNodes::newInstance();
            /** @var array<int, int[]> $nodeNumbersByConversationId method-local */
            $nodeNumbersByConversationId = [];
            /** @var int[] $rowsLeftInWindowByNodeNumber method-local: rows of its range a node still looks at */
            $rowsLeftInWindowByNodeNumber = [];
            $dialogueOnlyByNodeNumber = [];
            foreach ($nodeNumbersOfRangeQuery as $nodeNumber) {
                $compactionNode = $servedNodes[$nodeNumber];
                $rangeQueryNodes->add($compactionNode);
                $conversationId = (int)($compactionNode->aiConversationId ?? 0);
                $nodeNumbersByConversationId[$conversationId][] = $nodeNumber;
                $dialogueOnlyByNodeNumber[$nodeNumber] = isset($dialogueOnlyConversationIds[$conversationId]);
                // of another account's conversation only the dialogue counts: look at more of the range, so its tool
                // and platform rows do not take the places of the dialogue
                $rowsLeftInWindowByNodeNumber[$nodeNumber] = $dialogueOnlyByNodeNumber[$nodeNumber]
                    ? self::MESSAGES_PER_NODE * self::OVERFETCH_FACTOR
                    : self::MESSAGES_PER_NODE;
                $keptMessageIdsByNodeNumber[$nodeNumber] = [];
            }
            $nodesStillLooking = count($nodeNumbersOfRangeQuery);
            $messageQueryCount++;
            foreach ($messagesRepository->iterateMessageSearchPositionsInCompactionNodeRanges($queryEmbedding, $rangeQueryNodes) as $messageSearchPosition) {
                foreach ($nodeNumbersByConversationId[$messageSearchPosition->aiConversationId] ?? [] as $nodeNumber) {
                    $compactionNode = $servedNodes[$nodeNumber];
                    if ($rowsLeftInWindowByNodeNumber[$nodeNumber] < 1
                        || $messageSearchPosition->indexInConversation < (int)$compactionNode->coveredFromMessageIndex
                        || $messageSearchPosition->indexInConversation > (int)$compactionNode->coveredToMessageIndex
                    ) {
                        continue;
                    }
                    $rowsLeftInWindowByNodeNumber[$nodeNumber]--;
                    if (!$dialogueOnlyByNodeNumber[$nodeNumber] || $messageSearchPosition->isDialogueText()) {
                        $keptMessageIdsByNodeNumber[$nodeNumber][] = $messageSearchPosition->messageId;
                    }
                    if (count($keptMessageIdsByNodeNumber[$nodeNumber]) >= self::MESSAGES_PER_NODE) {
                        $rowsLeftInWindowByNodeNumber[$nodeNumber] = 0;
                    }
                    if ($rowsLeftInWindowByNodeNumber[$nodeNumber] < 1) {
                        $nodesStillLooking--;
                    }
                }
                if ($nodesStillLooking < 1) {
                    break; // every node has its messages: the rest of the ranges is not read
                }
            }
        }
        $keptMessageIds = [];
        foreach ($keptMessageIdsByNodeNumber as $keptMessageIdsOfNode) {
            foreach ($keptMessageIdsOfNode as $keptMessageId) {
                $keptMessageIds[$keptMessageId] = $keptMessageId;
            }
        }
        /** @var array<int, AIConversationMessage> $keptMessagesById method-local */
        $keptMessagesById = [];
        if ($keptMessageIds !== []) {
            $messageQueryCount++;
            foreach ($messagesRepository->findWithSearchHitColumnsByIds(array_values($keptMessageIds))->getElements() as $keptMessage) {
                $keptMessagesById[(int)$keptMessage->id] = $keptMessage;
            }
        }
        $expanded = [];
        foreach ($keptMessageIdsByNodeNumber as $keptMessageIdsOfNode) {
            foreach ($keptMessageIdsOfNode as $keptMessageId) {
                if (isset($keptMessagesById[$keptMessageId])) {
                    $expanded[] = $keptMessagesById[$keptMessageId];
                }
            }
        }
        $this->messageQueryCountOfLastNodeResolution = $messageQueryCount;
        return $expanded;
    }

    /**
     * CROSS-conversation twin of {@see self::expandNodeRegionsToMessages()}: rank the compaction-node summaries of
     * the account's conversations by the query, then expand each matched node to its best in-range messages within
     * THAT node's OWN conversation ({@see AIConversationCompactionNode::$aiConversationId} + its covered index range).
     * The node summaries cover the COMPACTED bulk of the whole history, so this is the DB-efficient way to reach old
     * content: search a small summary index instead of every leaf. Skips nodes missing a conversation or range.
     *
     * @param int[] $searchableAgentSpaceIds
     * @return AIConversationMessage[]
     */
    protected function expandNodeRegionsToMessagesAcrossConversations(Account $account, TextEmbedding $queryEmbedding, int $overFetch, array $searchableAgentSpaceIds = []): array
    {
        $rowRightsLifted = $this->liftRowRightsForScope($searchableAgentSpaceIds);
        try {
            return $this->expandNodeRegionsToMessagesAcrossConversationsInScope($account, $queryEmbedding, $overFetch, $searchableAgentSpaceIds);
        } finally {
            $this->restoreRowRightsAfterScope($rowRightsLifted);
        }
    }

    /**
     * The node leg of {@see expandNodeRegionsToMessagesAcrossConversations()}: the nodes come from the scope, each
     * node's messages from that node's own conversation; of another account's conversation only the dialogue (owner
     * and assistant text), as the message legs.
     *
     * @param int[] $searchableAgentSpaceIds
     * @return AIConversationMessage[]
     */
    protected function expandNodeRegionsToMessagesAcrossConversationsInScope(Account $account, TextEmbedding $queryEmbedding, int $overFetch, array $searchableAgentSpaceIds): array
    {
        return $this->expandNodeRegionsToMessagesAcrossConversationsInScopeWithHistoryFilter($account, $queryEmbedding, $overFetch, $searchableAgentSpaceIds, null);
    }

    /**
     * {@see expandNodeRegionsToMessagesAcrossConversations()} with the history filter; null = exactly that method.
     *
     * @param int[] $searchableAgentSpaceIds
     * @return AIConversationMessage[]
     */
    protected function expandNodeRegionsToMessagesAcrossConversationsWithHistoryFilter(
        Account $account,
        TextEmbedding $queryEmbedding,
        int $overFetch,
        array $searchableAgentSpaceIds,
        ?AgentSpaceConversationsFilter $agentSpaceConversationsFilter
    ): array {
        if ($agentSpaceConversationsFilter === null) {
            return $this->expandNodeRegionsToMessagesAcrossConversations($account, $queryEmbedding, $overFetch, $searchableAgentSpaceIds);
        }
        $rowRightsLifted = $this->liftRowRightsForScope($searchableAgentSpaceIds);
        try {
            return $this->expandNodeRegionsToMessagesAcrossConversationsInScopeWithHistoryFilter(
                $account,
                $queryEmbedding,
                $overFetch,
                $searchableAgentSpaceIds,
                $agentSpaceConversationsFilter
            );
        } finally {
            $this->restoreRowRightsAfterScope($rowRightsLifted);
        }
    }

    /**
     * {@see expandNodeRegionsToMessagesAcrossConversationsInScope()} with the history filter on the nodes' query.
     *
     * @param int[] $searchableAgentSpaceIds
     * @return AIConversationMessage[]
     */
    protected function expandNodeRegionsToMessagesAcrossConversationsInScopeWithHistoryFilter(
        Account $account,
        TextEmbedding $queryEmbedding,
        int $overFetch,
        array $searchableAgentSpaceIds,
        ?AgentSpaceConversationsFilter $agentSpaceConversationsFilter
    ): array {
        $nodeQueryStartedAt = hrtime(true);
        $nodes = $this->getCompactionNodesRepoClassInstance()
            ->findSimilarAcrossConversationsByEmbeddingWithHistoryFilter($account, $queryEmbedding, $overFetch, $searchableAgentSpaceIds, $agentSpaceConversationsFilter)
            ?? AIConversationCompactionNodes::newInstance();
        // details inside the node leg of the search's timings: the nodes' vector query, then the batched message queries
        $this->timingsOfLastSearchAcrossConversations?->addStage('nodeLeg-vectorQuery', $nodeQueryStartedAt, $nodes->count());
        $conversationIdsOfOtherAccounts = [];
        if ($searchableAgentSpaceIds !== []) {
            $conversationIdsOfAccount = array_flip($this->findIdsOfConversationsOfAccountAmongNodes(array_values($nodes->getElements()), $account));
            foreach ($nodes->getElements() as $node) {
                $nodeConversationId = (int)($node->aiConversationId ?? 0);
                if ($nodeConversationId > 0 && !isset($conversationIdsOfAccount[$nodeConversationId])) {
                    $conversationIdsOfOtherAccounts[] = $nodeConversationId;
                }
            }
        }
        $messageQueriesStartedAt = hrtime(true);
        $expanded = $this->findBestMessagesOfCompactionNodes($queryEmbedding, $nodes, $conversationIdsOfOtherAccounts);
        $this->timingsOfLastSearchAcrossConversations?->addStage('nodeLeg-messageQueries', $messageQueriesStartedAt, $this->messageQueryCountOfLastNodeResolution);
        return $expanded;
    }

    /**
     * Of the conversations of `$nodes`, those of `$account`.
     *
     * @param AIConversationCompactionNode[] $nodes
     * @return int[]
     */
    protected function findIdsOfConversationsOfAccountAmongNodes(array $nodes, Account $account): array
    {
        $conversationIds = [];
        foreach ($nodes as $node) {
            if ($node->aiConversationId !== null) {
                $conversationIds[] = (int)$node->aiConversationId;
            }
        }
        /** @var DBAIConversations $conversationsRepository */
        $conversationsRepository = AIConversations::getRepoClassInstance();
        return $conversationsRepository->findIdsOfConversationsOfAccountAmong($conversationIds, (int)$account->id);
    }

    /**
     * The candidates in their order, except that each conversation keeps at most `$maxCandidatesPerConversation` of
     * them in front; its further candidates follow behind all those, in their order. So the head the rerank sees
     * ({@see MAX_RERANK_CANDIDATES}) holds as many conversations as there are, not the many messages of one long
     * chat. Nothing is dropped. Pure.
     *
     * @param AIConversationMessage[] $candidateMessages
     * @return AIConversationMessage[]
     */
    protected function spreadCandidatesOverConversations(array $candidateMessages, int $maxCandidatesPerConversation): array
    {
        $frontMessages = [];
        $deferredMessages = [];
        $frontCountByConversationId = [];
        foreach ($candidateMessages as $candidateMessage) {
            $conversationId = (int)($candidateMessage->aiConversationId ?? 0);
            if (($frontCountByConversationId[$conversationId] ?? 0) >= $maxCandidatesPerConversation) {
                $deferredMessages[] = $candidateMessage;
                continue;
            }
            $frontCountByConversationId[$conversationId] = ($frontCountByConversationId[$conversationId] ?? 0) + 1;
            $frontMessages[] = $candidateMessage;
        }
        return array_merge($frontMessages, $deferredMessages);
    }

    /**
     * `$rankedMessages` (the rerank's verdict), then every candidate it does not hold whose text holds EVERY word of
     * the query (case ignored; words as the keyword search counts them, {@see DBAIConversationMessages::KEYWORD_QUERY_MINIMUM_WORD_LENGTH}),
     * in candidate order. Such a message matches literally: the rerank's pruning of loose matches and its window of
     * {@see MAX_RERANK_CANDIDATES} never hide it, so a search for a word finds every conversation holding it, up to the
     * limit. A query without such a word appends nothing.
     *
     * @param AIConversationMessage[] $rankedMessages
     * @param AIConversationMessage[] $candidateMessages
     * @return AIConversationMessage[]
     */
    protected function withMessagesHoldingEveryQueryWordAppended(array $rankedMessages, array $candidateMessages, string $query): array
    {
        $queryWords = [];
        foreach (preg_split('/[^\p{L}\p{N}_]+/u', mb_strtolower($query), -1, PREG_SPLIT_NO_EMPTY) ?: [] as $queryWord) {
            if (mb_strlen($queryWord) >= DBAIConversationMessages::KEYWORD_QUERY_MINIMUM_WORD_LENGTH) {
                $queryWords[$queryWord] = $queryWord;
            }
        }
        if ($queryWords === []) {
            return $rankedMessages;
        }
        $isRankedByObjectId = [];
        foreach ($rankedMessages as $rankedMessage) {
            $isRankedByObjectId[spl_object_id($rankedMessage)] = true;
        }
        foreach ($candidateMessages as $candidateMessage) {
            if (isset($isRankedByObjectId[spl_object_id($candidateMessage)])) {
                continue;
            }
            $searchableText = mb_strtolower(AIConversationMessage::toSearchableText((string)($candidateMessage->message ?? '')));
            foreach ($queryWords as $queryWord) {
                if (!str_contains($searchableText, $queryWord)) {
                    continue 2;
                }
            }
            $rankedMessages[] = $candidateMessage;
        }
        return $rankedMessages;
    }

    /**
     * The ordered list of the messages' ids (the input to RRF). Skips rows without an id (unpersisted).
     *
     * @param AIConversationMessage[] $messages
     * @return int[]
     */
    protected function rankingIds(array $messages): array
    {
        $ids = [];
        foreach ($messages as $message) {
            if (!isset($message->id)) {
                continue;
            }
            $ids[] = (int)$message->id;
        }
        return $ids;
    }

    /**
     * The id→message map over every candidate source, in source order (a message a later source returns again keeps
     * its first position and takes the later object). Skips rows without an id (unpersisted).
     *
     * @param AIConversationMessage[] ...$candidateMessageLists
     * @return AIConversationMessage[]
     */
    protected function indexMessagesById(array ...$candidateMessageLists): array
    {
        $messagesById = [];
        foreach ($candidateMessageLists as $candidateMessages) {
            foreach ($candidateMessages as $message) {
                if (isset($message->id)) {
                    $messagesById[(int)$message->id] = $message;
                }
            }
        }
        return $messagesById;
    }

    /**
     * A RECENCY ranking over the ALREADY-retrieved candidate union (newest-first) — one more RRF signal so a fresher
     * message rises among the relevant ones ("what did we discuss recently about X"). It only REORDERS what dense /
     * keyword / node already found — it never injects un-retrieved messages, so recency nudges relevance, never floods
     * it. RRF's rank-decay keeps its influence modest.
     *
     * @param AIConversationMessage[] $messagesById
     * @return int[] message ids, newest-first
     */
    protected function recencyRanking(array $messagesById): array
    {
        uasort($messagesById, static function (AIConversationMessage $a, AIConversationMessage $b): int {
            // The created time lives on the changeHistory (there is NO `createdAt` property — reading it returns null,
            // which silently flattened this recency leg to a no-op). getCreatedTime() is the canonical null-safe accessor.
            // equal times (one second): the higher id first, so the ranking does not depend on the order the legs returned
            return [($b->getCreatedTime()?->getTimestamp() ?? 0), (int)($b->id ?? 0)] <=> [($a->getCreatedTime()?->getTimestamp() ?? 0), (int)($a->id ?? 0)];
        });
        return array_keys($messagesById);
    }

    /**
     * Reciprocal Rank Fusion (k=60) over the ranked id-lists (vector, node region, keyword, recency): a message
     * ranked high in ANY of the lists rises, one ranked high in several rises most. Returns ids best-first.
     *
     * @param int[][] $rankedLists
     * @return int[]
     */
    protected function reciprocalRankFusion(array $rankedLists, int $k = 60): array
    {
        $scoreById = [];
        foreach ($rankedLists as $list) {
            foreach (array_values($list) as $rank => $id) {
                $scoreById[$id] = ($scoreById[$id] ?? 0.0) + 1.0 / ($k + $rank + 1);
            }
        }
        // equal scores: the higher id first — the order never depends on which list named an id first
        uksort($scoreById, static fn (int $leftId, int $rightId): int => [$scoreById[$rightId], $rightId] <=> [$scoreById[$leftId], $leftId]);
        return array_keys($scoreById);
    }

    /**
     * @throws TextEmbeddingNotGeneratedException
     */
    protected function embedQuery(string $query): TextEmbedding
    {
        /** @var AITextEmbeddingsService $embeddingsService */
        $embeddingsService = DDDService::instance()->getService(AITextEmbeddingsService::class);
        return $embeddingsService->generateEmbeddingForText(trim($query));
    }

    /**
     * The query's embedding, or an EMPTY one when the embedding call yields no vector (logged): the vector legs then
     * return nothing and the keyword leg answers alone. The embedding of the same query text in the same database scope
     * is reused for {@see QUERY_EMBEDDING_REUSE_SECONDS} (at most {@see MAX_REUSED_QUERY_EMBEDDINGS} texts, the oldest
     * dropped first; {@see forgetReusableQueryEmbeddings()}): a vector of the query text alone, no row of any
     * conversation. A failed embedding is never kept.
     */
    protected function embedQueryOrEmptyEmbedding(string $query): TextEmbedding
    {
        $reuseKey = (EntityManagerFactory::getActiveScopeKey() ?? '') . "\n" . trim($query);
        $now = time();
        foreach ($this->reusableQueryEmbeddingStoredAtByKey as $storedKey => $storedAt) {
            if ($now - $storedAt >= static::QUERY_EMBEDDING_REUSE_SECONDS) {
                unset($this->reusableQueryEmbeddingStoredAtByKey[$storedKey], $this->reusableQueryEmbeddingsByKey[$storedKey]);
            }
        }
        if (isset($this->reusableQueryEmbeddingsByKey[$reuseKey])) {
            return $this->reusableQueryEmbeddingsByKey[$reuseKey];
        }
        try {
            $queryEmbedding = $this->embedQuery($query);
            if (!$queryEmbedding->isEmpty()) {
                while (count($this->reusableQueryEmbeddingsByKey) >= max(1, static::MAX_REUSED_QUERY_EMBEDDINGS)) {
                    $oldestKey = array_key_first($this->reusableQueryEmbeddingsByKey);
                    unset($this->reusableQueryEmbeddingsByKey[$oldestKey], $this->reusableQueryEmbeddingStoredAtByKey[$oldestKey]);
                }
                $this->reusableQueryEmbeddingsByKey[$reuseKey] = $queryEmbedding;
                $this->reusableQueryEmbeddingStoredAtByKey[$reuseKey] = $now;
            }
            return $queryEmbedding;
        } catch (TextEmbeddingNotGeneratedException $embeddingNotGenerated) {
            $this->logVectorSearchFailure($embeddingNotGenerated, 'search runs on keywords only (no query embedding)');
            return TextEmbedding::newInstance();
        }
    }

    /** Log a vector leg the search degrades from (a WARNING on the issues channel), with what the search does instead. */
    protected function logVectorSearchFailure(Throwable $throwable, string $consequence): void
    {
        /** @var AITextEmbeddingsService $embeddingsService */
        $embeddingsService = DDDService::instance()->getService(AITextEmbeddingsService::class);
        $embeddingsService->logEmbeddingFailure($throwable, $consequence);
    }

    /** Format a changeHistory timestamp (createdTime / modifiedTime) to the host's `Y-m-d H:i:s`; null stays null. */
    protected function formatChangeTime(?DateTime $dateTime): ?string
    {
        return $dateTime?->format('Y-m-d H:i:s');
    }

    /**
     * The repository of the message set: the application's class when it subclasses the repository at the same path.
     *
     * @return DBAIConversationMessages
     */
    protected function getMessagesRepoClassInstance(): DBAIConversationMessages
    {
        /** @var DBAIConversationMessages $messagesRepo */
        $messagesRepo = AIConversationMessages::getRepoClassInstance();
        return $messagesRepo;
    }

    /**
     * The repository of the compaction node set: the application's class when it subclasses the repository at the
     * same path.
     *
     * @return DBConversationCompactionNodes
     */
    protected function getCompactionNodesRepoClassInstance(): DBConversationCompactionNodes
    {
        /** @var DBConversationCompactionNodes $compactionNodesRepo */
        $compactionNodesRepo = AIConversationCompactionNodes::getRepoClassInstance();
        return $compactionNodesRepo;
    }
}
