<?php

declare(strict_types=1);

namespace DDD\Domain\AI\Repo\DB\Conversations\Messages;

use DDD\Domain\AI\Entities\AgentSpaces\Anchors\AgentSpaceConversationsFilter;
use Doctrine\ORM\AbstractQuery;
use DDD\Domain\AI\Repo\DB\Conversations\DBAIConversations;
use DDD\Domain\AI\Entities\Conversations\SignalSources\ConversationSignalSources;
use DDD\Domain\AI\Entities\Conversations\Messages\AIConversationMessage;
use DDD\Domain\AI\Entities\Conversations\Messages\AIConversationMessagePosition;
use DDD\Domain\AI\Entities\Conversations\Messages\AIConversationMessageSearchPosition;
use DDD\Domain\AI\Entities\Conversations\Compaction\AIConversationCompactionNodes;
use DDD\Domain\AI\Entities\Conversations\Messages\AIConversationMessages;
use DDD\Domain\AI\Entities\Texts\Embeddings\TextEmbedding;
use DDD\Domain\Common\Entities\Accounts\Account;
use DDD\Domain\Base\Entities\QueryOptions\SelectOptions;
use DDD\Domain\Base\Repo\DB\Attributes\EntityCache;
use DDD\Domain\Base\Repo\DB\DBEntitySet;
use DDD\Domain\Base\Repo\DB\Doctrine\DoctrineQueryBuilder;
use DDD\Domain\Base\Repo\DB\Doctrine\EntityManagerFactory;
use DDD\Infrastructure\Libs\Config;
use DDD\Infrastructure\Services\DDDService;
use DDD\Domain\AI\Services\Conversations\Privacy\AIConversationContentCodecService;
use Doctrine\Common\Collections\ArrayCollection;
use Throwable;

/**
 * @method AIConversationMessages find(DoctrineQueryBuilder $queryBuilder = null, $useEntityRegistrCache = true)
 */
#[EntityCache(useExtendedRegistryCache: false, ttl: 0)]
class DBAIConversationMessages extends DBEntitySet
{
    public const string BASE_REPO_CLASS = DBAIConversationMessage::class;
    public const string BASE_ENTITY_SET_CLASS = AIConversationMessages::class;

    /**
     * The shortest word a keyword search looks for on PostgreSQL — the default minimum word length of MariaDB's
     * full-text index (`innodb_ft_min_token_size`), so the two engines leave out the same short words.
     */
    public const int KEYWORD_QUERY_MINIMUM_WORD_LENGTH = 3;

    /**
     * On MariaDB, the most messages a keyword search reads through its scope (the conversation, the conversations of
     * the account) before it reads through the full-text index instead
     * ({@see switchKeywordSearchToFulltextIndexWhenScopeIsLarge()}). The setting
     * {@see KEYWORD_SEARCH_SCOPE_SCAN_MAX_MESSAGES_SETTING} replaces it.
     */
    public const int KEYWORD_SEARCH_SCOPE_SCAN_MAX_MESSAGES = 50000;

    /** The setting that replaces {@see KEYWORD_SEARCH_SCOPE_SCAN_MAX_MESSAGES}: a positive whole number */
    public const string KEYWORD_SEARCH_SCOPE_SCAN_MAX_MESSAGES_SETTING = 'AI.conversationRecall.keywordSearchScopeScanMaxMessages';

    /**
     * On MariaDB, the alias of the full-text score of a keyword search: selected as a hidden column, the search keeps
     * the rows whose score is above zero in its HAVING part and orders by it.
     */
    public const string KEYWORD_SCORE_ALIAS = 'keywordScore';

    /** The alias every vector search of this repo joins the embedding row under. */
    protected const string MESSAGE_EMBEDDING_JOIN_ALIAS = 'messageEmbedding';

    /**
     * The ORDER BY expression of every vector search in this repo: the cosine distance of the joined embedding row
     * to the search vector, computed EXACTLY over the rows the scope filter (one conversation, one account) selects.
     * The `+ 0` keeps MariaDB from answering the ORDER BY with the vector index `vx_embedding`: that index returns
     * the nearest rows of the WHOLE table, the scope filter runs on those afterwards, and a scope that holds few of
     * the nearest rows gets too few hits or none. A vector index cannot carry the scope column.
     */
    protected const string EXACT_DISTANCE_TO_SEARCH_VECTOR = 'COSINE_DISTANCE(' . self::MESSAGE_EMBEDDING_JOIN_ALIAS . '.embedding, VEC_FROM_TEXT(:searchVector)) + 0';

    /**
     * Nearest messages to a query embedding WITHIN one conversation, by cosine distance (the
     * within-conversation recall key). Ranks over the message's separate embedding row ({@see \DDD\Domain\AI\Entities\Conversations\Messages\Embeddings\AIConversationMessageEmbedding},
     * the redesign that replaced the per-message vector column): an `INNER JOIN m.messageEmbedding e` makes "is embedded"
     * structural — a message with no embedding row (SIGNAL / tool-call / empty) simply can't match; a legacy row holding
     * the zero vector is filtered out ({@see buildVectorSearchQueryBuilder()}). Embedding generation lives in the SERVICE — this only ranks. Excludes truncated /
     * branched-away messages (`m.truncatedAt IS NULL`). The scope is the conversation id of the query; the read
     * rights of the single-entity repo apply on top.
     *
     * @return AIConversationMessages|null
     */
    public function findSimilarByEmbedding(
        TextEmbedding $queryEmbedding,
        int $conversationId,
        int $limit = 5,
        ?int $fromIndexInConversation = null,
        ?int $toIndexInConversation = null
    ): ?AIConversationMessages {
        // a private conversation is never searched: its messages carry no embedding and their texts are stored encoded
        if ($queryEmbedding->isEmpty() || static::isConversationContentPrivate($conversationId)) {
            return AIConversationMessages::newInstance();
        }
        $alias = self::getBaseModelAlias();
        $queryBuilder = $this->buildVectorSearchQueryBuilder($queryEmbedding, $limit);
        $queryBuilder
            ->andWhere("$alias.aiConversationId = :conversationId")
            ->setParameter('conversationId', $conversationId);
        // Optional index-range scope — the node→messages expansion: a matched compaction node
        // resolves to the best messages WITHIN its [coveredFrom, coveredTo] range (the node summary is never returned).
        if ($fromIndexInConversation !== null) {
            $queryBuilder->andWhere("$alias.indexInConversation >= :fromIndex")
                ->setParameter('fromIndex', $fromIndexInConversation);
        }
        if ($toIndexInConversation !== null) {
            $queryBuilder->andWhere("$alias.indexInConversation <= :toIndex")
                ->setParameter('toIndex', $toIndexInConversation);
        }
        return $this->findWithSearchHitColumns($queryBuilder);
    }

    /**
     * The messages inside the covered ranges of `$compactionNodes` (each node: its conversation, `coveredFromMessageIndex`
     * to `coveredToMessageIndex`), in ONE query, nearest to the query embedding first — exactly the rows and the order
     * {@see findSimilarByEmbedding()} gives for one node's range (embedded, not truncated, no zero vector, the read
     * rights of the single-entity repo applied, equal distances by the higher id), over all ranges at once. Yields
     * positions only (id, conversation, index, type, role; no text, no entity hydration), each message once, so the
     * caller picks the best messages per node in that order and stops once every node has its messages, then
     * loads the text of the kept ones ({@see findWithSearchHitColumnsByIds()}). Nodes without a conversation or a range
     * are skipped; no node, or an empty embedding, yields nothing.
     *
     * @return iterable<AIConversationMessageSearchPosition>
     */
    public function iterateMessageSearchPositionsInCompactionNodeRanges(TextEmbedding $queryEmbedding, AIConversationCompactionNodes $compactionNodes): iterable
    {
        if ($queryEmbedding->isEmpty()) {
            return;
        }
        $alias = self::getBaseModelAlias();
        $queryBuilder = $this->buildVectorSearchQueryBuilder($queryEmbedding, 1);
        $rangeConditions = [];
        foreach (array_values($compactionNodes->getElements()) as $nodeNumber => $compactionNode) {
            $conversationId = $compactionNode->aiConversationId ?? null;
            $coveredFromMessageIndex = $compactionNode->coveredFromMessageIndex ?? null;
            $coveredToMessageIndex = $compactionNode->coveredToMessageIndex ?? null;
            if ($conversationId === null || $coveredFromMessageIndex === null || $coveredToMessageIndex === null) {
                continue;
            }
            $rangeConditions[] = "($alias.aiConversationId = :nodeRangeConversationId$nodeNumber"
                . " AND $alias.indexInConversation >= :nodeRangeFromIndex$nodeNumber"
                . " AND $alias.indexInConversation <= :nodeRangeToIndex$nodeNumber)";
            $queryBuilder
                ->setParameter("nodeRangeConversationId$nodeNumber", (int)$conversationId)
                ->setParameter("nodeRangeFromIndex$nodeNumber", (int)$coveredFromMessageIndex)
                ->setParameter("nodeRangeToIndex$nodeNumber", (int)$coveredToMessageIndex);
        }
        if ($rangeConditions === []) {
            return;
        }
        $queryBuilder
            ->select(
                "$alias.id AS searchPositionMessageId",
                "$alias.aiConversationId AS searchPositionConversationId",
                "$alias.indexInConversation AS searchPositionIndexInConversation",
                "$alias.messageType AS searchPositionMessageType",
                "$alias.role AS searchPositionRole"
            )
            ->andWhere('(' . implode(' OR ', $rangeConditions) . ')')
            // every row of the ranges: the caller stops reading when its nodes are served
            ->setMaxResults(null);
        // the read rights find() applies to the per-node query of findSimilarByEmbedding()
        /** @var class-string<DBAIConversationMessage> $baseRepoClass */
        $baseRepoClass = static::BASE_REPO_CLASS;
        $baseRepoClass::applyReadRightsQuery($queryBuilder);

        $yieldedMessageIds = [];
        // scalar rows (no entity hydration); Doctrine refuses toIterable() over the to-many join of the embedding row
        foreach ($queryBuilder->getQuery()->getScalarResult() as $positionRow) {
            $messageId = (int)($positionRow['searchPositionMessageId'] ?? 0);
            // a join of the read rights may repeat a row
            if ($messageId < 1 || isset($yieldedMessageIds[$messageId])) {
                continue;
            }
            $yieldedMessageIds[$messageId] = true;
            yield AIConversationMessageSearchPosition::forMessage(
                $messageId,
                (int)$positionRow['searchPositionConversationId'],
                (int)$positionRow['searchPositionIndexInConversation'],
                isset($positionRow['searchPositionMessageType']) ? (string)$positionRow['searchPositionMessageType'] : null,
                isset($positionRow['searchPositionRole']) ? (string)$positionRow['searchPositionRole'] : null
            );
        }
    }

    /**
     * The messages `$messageIds` with the search-hit columns ({@see findWithSearchHitColumns()}), in the order of the
     * ids, under the read rights; an id that cannot be read is left out. One query.
     *
     * @param int[] $messageIds
     */
    public function findWithSearchHitColumnsByIds(array $messageIds): AIConversationMessages
    {
        $orderedMessageIds = [];
        foreach ($messageIds as $messageId) {
            if ((int)$messageId > 0) {
                $orderedMessageIds[(int)$messageId] = (int)$messageId;
            }
        }
        $messageIds = array_values($orderedMessageIds);
        if ($messageIds === []) {
            return AIConversationMessages::newInstance();
        }
        $alias = self::getBaseModelAlias();
        $messagesQueryBuilder = self::createQueryBuilder();
        $messagesQueryBuilder
            ->andWhere("$alias.id IN (:searchHitMessageIds)")
            ->setParameter('searchHitMessageIds', $messageIds)
            // every row: without an own limit the default page size of the query options cuts the set
            ->setMaxResults(count($messageIds));
        return $this->findWithSearchHitColumns($messagesQueryBuilder)?->buildMessagesInOrderOfIds($messageIds) ?? AIConversationMessages::newInstance();
    }

    /**
     * Nearest messages to a query embedding in the conversations of ONE account (the cross-conversation recall).
     * Identical to {@see findSimilarByEmbedding} but filtered on the conversation's `accountId` instead of one
     * `aiConversationId`. The account filter is part of the query itself and holds for every caller, an account with
     * the admin role included; {@see DBAIConversationMessage::applyReadRightsQuery} applies on top. The caller groups
     * the hits by their `aiConversationId`. The `INNER JOIN m.messageEmbedding` excludes un-embedded messages;
     * `m.truncatedAt IS NULL` excludes branched-away ones.
     *
     * @return AIConversationMessages|null
     */
    public function findSimilarAcrossConversationsByEmbedding(
        Account $account,
        TextEmbedding $queryEmbedding,
        int $limit = 20,
        array $searchableAgentSpaceIds = []
    ): ?AIConversationMessages {
        if ($queryEmbedding->isEmpty() || !isset($account->id)) {
            return AIConversationMessages::newInstance();
        }
        return $this->findWithSearchHitColumns(
            $this->buildVectorSearchQueryBuilderForConversationsOfAccount($account, $queryEmbedding, $limit, $searchableAgentSpaceIds)
        );
    }

    /**
     * The query of {@see findSimilarAcrossConversationsByEmbedding()}: the vector search of this repo, restricted to
     * the conversations of the account (and of `$searchableAgentSpaceIds`, see {@see restrictToConversationsOfAccount()}).
     *
     * @param int[] $searchableAgentSpaceIds
     */
    public function buildVectorSearchQueryBuilderForConversationsOfAccount(
        Account $account,
        TextEmbedding $queryEmbedding,
        int $limit,
        array $searchableAgentSpaceIds = []
    ): DoctrineQueryBuilder {
        $queryBuilder = $this->buildVectorSearchQueryBuilder($queryEmbedding, $limit);
        $this->restrictToConversationsOfAccount($queryBuilder, $account, $searchableAgentSpaceIds);
        return $queryBuilder;
    }

    /**
     * {@see findSimilarAcrossConversationsByEmbedding()} kept to the conversations of the history filter
     * `$agentSpaceConversationsFilter` (one space, one history kind; {@see AgentSpaceConversationsFilter}) inside the
     * query, so the limit is filled from the filtered conversations. Without a filter exactly the method above.
     *
     * @param int[] $searchableAgentSpaceIds
     * @return AIConversationMessages|null
     */
    public function findSimilarAcrossConversationsByEmbeddingWithHistoryFilter(
        Account $account,
        TextEmbedding $queryEmbedding,
        int $limit,
        array $searchableAgentSpaceIds,
        ?AgentSpaceConversationsFilter $agentSpaceConversationsFilter
    ): ?AIConversationMessages {
        if ($agentSpaceConversationsFilter === null) {
            return $this->findSimilarAcrossConversationsByEmbedding($account, $queryEmbedding, $limit, $searchableAgentSpaceIds);
        }
        if ($queryEmbedding->isEmpty() || !isset($account->id)) {
            return AIConversationMessages::newInstance();
        }
        if ($agentSpaceConversationsFilter->includeEvalRunConversations) {
            $queryBuilder = $this->buildVectorSearchQueryBuilder($queryEmbedding, $limit);
            $this->restrictToConversationsOfAccountIncludingEvalRuns($queryBuilder, $account, $searchableAgentSpaceIds);
        } else {
            $queryBuilder = $this->buildVectorSearchQueryBuilderForConversationsOfAccount($account, $queryEmbedding, $limit, $searchableAgentSpaceIds);
        }
        $this->restrictSearchedConversationsToHistoryFilter($queryBuilder, $agentSpaceConversationsFilter);
        return $this->findWithSearchHitColumns($queryBuilder);
    }

    /**
     * {@see findByKeywordAcrossConversations()} kept to the conversations of the history filter inside the query.
     * Without a filter exactly that method.
     *
     * @param int[] $searchableAgentSpaceIds
     * @return AIConversationMessages|null
     */
    public function findByKeywordAcrossConversationsWithHistoryFilter(
        Account $account,
        string $query,
        int $limit,
        array $searchableAgentSpaceIds,
        ?AgentSpaceConversationsFilter $agentSpaceConversationsFilter
    ): ?AIConversationMessages {
        if ($agentSpaceConversationsFilter === null) {
            return $this->findByKeywordAcrossConversations($account, $query, $limit, $searchableAgentSpaceIds);
        }
        if (trim($query) === '' || !isset($account->id)) {
            return AIConversationMessages::newInstance();
        }
        if ($agentSpaceConversationsFilter->includeEvalRunConversations) {
            $messageIdsQueryBuilder = $this->buildKeywordSearchMessageIdsQueryBuilder($query, $limit);
            $this->restrictToConversationsOfAccountIncludingEvalRuns($messageIdsQueryBuilder, $account, $searchableAgentSpaceIds);
        } else {
            $messageIdsQueryBuilder = $this->buildKeywordSearchMessageIdsQueryBuilderForConversationsOfAccount($account, $query, $limit, $searchableAgentSpaceIds);
        }
        $this->restrictSearchedConversationsToHistoryFilter($messageIdsQueryBuilder, $agentSpaceConversationsFilter);
        return $this->findMessagesRankedByMessageIdsQuery($messageIdsQueryBuilder);
    }

    /**
     * Keeps a query of {@see restrictToConversationsOfAccount()} (the conversation joined as
     * `<alias>_aiConversation_ofAccount`) to the history filter ({@see DBAIConversations::restrictConversationAliasToAgentSpaces()}).
     */
    protected function restrictSearchedConversationsToHistoryFilter(
        DoctrineQueryBuilder $queryBuilder,
        AgentSpaceConversationsFilter $agentSpaceConversationsFilter
    ): void {
        DBAIConversations::restrictConversationAliasToAgentSpaces(
            $queryBuilder,
            self::getBaseModelAlias() . '_aiConversation_ofAccount',
            $agentSpaceConversationsFilter
        );
    }

    /**
     * The part every vector search of this repo shares: the embedding row joined, truncated messages excluded, rows
     * holding the ZERO vector excluded, the rows ordered by their exact distance to the search vector. The caller
     * adds the scope (one conversation, the conversations of one account); a vector search without a scope is not
     * offered.
     *
     * The zero-vector filter is a guard, not a sentinel: the writer never persists a zero vector any more, but rows
     * written before it did (the column default when the embedding call answered an error). MariaDB's cosine distance
     * of a zero-norm vector raises `SQLSTATE[22003] 1690 DOUBLE value is out of range`, so ONE such row in the scope
     * failed the search of the whole account. The WHERE runs before the ORDER BY computes any distance.
     */
    protected function buildVectorSearchQueryBuilder(TextEmbedding $queryEmbedding, int $limit): DoctrineQueryBuilder
    {
        $alias = self::getBaseModelAlias();
        $vectorValues = $queryEmbedding->vectorValues ?? [];
        $queryBuilder = self::createQueryBuilder(true); // true: add SELECT+FROM so the root alias exists before the join (find() detects it + skips re-adding)
        $queryBuilder
            // INNER JOIN the embedding row → only embedded messages are candidates.
            // The relation is mapped to-MANY (inverse OneToMany = LAZY) so a plain message load never eager-hydrates it;
            // joined explicitly here for the cosine ranking. One row per message (UNIQUE aiConversationMessageId).
            ->innerJoin("$alias.messageEmbeddings", self::MESSAGE_EMBEDDING_JOIN_ALIAS)
            ->andWhere("$alias.truncatedAt IS NULL")
            ->andWhere(self::MESSAGE_EMBEDDING_JOIN_ALIAS . '.embedding != VEC_FROM_TEXT(:zeroVector)')
            ->addOrderBy(self::EXACT_DISTANCE_TO_SEARCH_VECTOR, 'ASC')
            // equal distances (the same text twice) cut at the limit in the same order on every call
            ->addOrderBy("$alias.id", 'DESC')
            ->setParameter('searchVector', '[' . implode(',', $vectorValues) . ']')
            ->setParameter('zeroVector', self::buildZeroVectorText(count($vectorValues)))
            ->setMaxResults($limit);
        return $queryBuilder;
    }

    /** Whether conversation `$conversationId` is private ({@see AIConversationContentCodecService::isConversationContentPrivate()}) */
    protected static function isConversationContentPrivate(int $conversationId): bool
    {
        /** @var AIConversationContentCodecService $aiConversationContentCodecService */
        $aiConversationContentCodecService = DDDService::instance()->getService(AIConversationContentCodecService::class);
        return $aiConversationContentCodecService->isConversationContentPrivate($conversationId);
    }

    /** The text form of the all-zero vector of `$dimensions` values (`[0,0,…,0]`), as `VEC_FROM_TEXT` reads it. Pure. */
    public static function buildZeroVectorText(int $dimensions): string
    {
        return '[' . implode(',', array_fill(0, max(1, $dimensions), '0')) . ']';
    }

    /**
     * Keyword hits WITHIN one conversation — a full-text search over the index of the `message` text
     * ({@see buildKeywordSearchMessageIdsQueryBuilder()} for the form per database engine).
     * The LEXICAL complement to the dense vector search (the proven hybrid-recall pattern): catches exact terms, names,
     * ids the embedding glosses over, and needs NO embedding (covers messages that were never embedded). Same projection
     * + rights path as {@see findSimilarByEmbedding}; scoped to one conversation (+ optional index range). A message
     * matches when it holds ANY word of the query; the best match comes first. Empty / stopword-only queries → empty set.
     *
     * @return AIConversationMessages|null
     */
    public function findByKeyword(
        string $query,
        int $conversationId,
        int $limit = 5,
        ?int $fromIndexInConversation = null,
        ?int $toIndexInConversation = null
    ): ?AIConversationMessages {
        // a private conversation is never searched: its texts are stored encoded, a keyword cannot match them
        if (trim($query) === '' || static::isConversationContentPrivate($conversationId)) {
            return AIConversationMessages::newInstance();
        }
        $alias = self::getBaseModelAlias();
        $messageIdsQueryBuilder = $this->buildKeywordSearchMessageIdsQueryBuilder($query, $limit);
        $messageIdsQueryBuilder
            ->andWhere("$alias.aiConversationId = :conversationId")
            ->setParameter('conversationId', $conversationId);
        if ($fromIndexInConversation !== null) {
            $messageIdsQueryBuilder->andWhere("$alias.indexInConversation >= :fromIndex")->setParameter('fromIndex', $fromIndexInConversation);
        }
        if ($toIndexInConversation !== null) {
            $messageIdsQueryBuilder->andWhere("$alias.indexInConversation <= :toIndex")->setParameter('toIndex', $toIndexInConversation);
        }
        return $this->findMessagesRankedByMessageIdsQuery($messageIdsQueryBuilder);
    }

    /**
     * Keyword hits in the conversations of ONE account — the full-text search of {@see findByKeyword()}, filtered on the
     * conversation's `accountId` (part of the query itself, for every caller), {@see DBAIConversationMessage::applyReadRightsQuery}
     * on top. The lexical leg of the cross-conversation hybrid search (fused with the dense + node-summary legs in
     * {@see \DDD\Domain\AI\Services\Conversations\SemanticSearchService}).
     *
     * @param int[] $searchableAgentSpaceIds see {@see restrictToConversationsOfAccount()}
     * @return AIConversationMessages|null
     */
    public function findByKeywordAcrossConversations(Account $account, string $query, int $limit = 20, array $searchableAgentSpaceIds = []): ?AIConversationMessages
    {
        if (trim($query) === '' || !isset($account->id)) {
            return AIConversationMessages::newInstance();
        }
        return $this->findMessagesRankedByMessageIdsQuery(
            $this->buildKeywordSearchMessageIdsQueryBuilderForConversationsOfAccount($account, $query, $limit, $searchableAgentSpaceIds)
        );
    }

    /**
     * The first query of {@see findByKeywordAcrossConversations()}: the ranked message ids of the keyword search,
     * restricted to the conversations of the account (and of `$searchableAgentSpaceIds`).
     *
     * @param int[] $searchableAgentSpaceIds
     */
    public function buildKeywordSearchMessageIdsQueryBuilderForConversationsOfAccount(
        Account $account,
        string $query,
        int $limit,
        array $searchableAgentSpaceIds = []
    ): DoctrineQueryBuilder {
        $messageIdsQueryBuilder = $this->buildKeywordSearchMessageIdsQueryBuilder($query, $limit);
        $this->restrictToConversationsOfAccount($messageIdsQueryBuilder, $account, $searchableAgentSpaceIds);
        return $messageIdsQueryBuilder;
    }

    /**
     * The part every keyword search of this repo shares: a query that returns message IDS alone, best match first.
     * A fulltext query with many matches sorts every matching row; with the `message` text in the sorted row the
     * sort carries megabytes, with the id alone it carries integers. The read rights are part of the query. The
     * caller adds the scope and loads the rows with {@see findMessagesRankedByMessageIdsQuery()}.
     *
     * The two database engines search differently, and DQL has no function both know:
     * - MariaDB: `MATCH(message) AGAINST(:keywordQuery)` in natural-language mode — a message matches when it holds
     *   any word of the query, words shorter than the server's minimum word length and its stopwords are not indexed.
     *   The score is a hidden select column ({@see KEYWORD_SCORE_ALIAS}) kept above zero in the HAVING part, NOT a
     *   WHERE condition: a `MATCH … AGAINST` in the WHERE part makes MariaDB read through the full-text index always,
     *   every row of the WHOLE table that holds a word of the query (a frequent word: most of the table), each looked
     *   up, joined to its conversation and sorted, before the scope drops all but the account's rows. Without it the
     *   query reads through the scope (the conversations of the account, their messages) and scores each of those rows
     *   — the same score, the same order. A scope too large for that gets the WHERE condition back before the query
     *   runs ({@see switchKeywordSearchToFulltextIndexWhenScopeIsLarge()}).
     * - PostgreSQL: `FULLTEXT_MATCH` / `FULLTEXT_SCORE` of the framework over the word index of the text. Its query
     *   language requires EVERY word unless the words are joined with `or`, so the query is rewritten to its words
     *   joined with `or` ({@see buildKeywordQueryTextForPostgres()}) — the same "any word" search. Its planner
     *   chooses between the word index and the scope by its statistics.
     * The scores of the two engines are not comparable; the order "best match first" is.
     */
    protected function buildKeywordSearchMessageIdsQueryBuilder(string $query, int $limit): DoctrineQueryBuilder
    {
        $alias = self::getBaseModelAlias();
        $messageIdsQueryBuilder = self::createQueryBuilder(true); // true: a scalar select and the joins need the root alias
        if (EntityManagerFactory::getDialect()->capabilities()->isPostgres()) {
            $messageIdsQueryBuilder
                ->select("$alias.id")
                ->andWhere("FULLTEXT_MATCH($alias.message, :keywordQuery, 'DOCUMENT') = true")
                ->addOrderBy("FULLTEXT_SCORE($alias.message, :keywordQuery, 'DOCUMENT')", 'DESC')
                ->setParameter('keywordQuery', static::buildKeywordQueryTextForPostgres($query));
        } else {
            $keywordScoreAlias = static::KEYWORD_SCORE_ALIAS;
            $messageIdsQueryBuilder
                ->select("$alias.id")
                ->addSelect("MATCH($alias.message) AGAINST(:keywordQuery) AS HIDDEN $keywordScoreAlias")
                ->having("$keywordScoreAlias > 0")
                ->addOrderBy($keywordScoreAlias, 'DESC')
                ->setParameter('keywordQuery', $query);
        }
        // equal scores (common for one searched word) cut at the limit in the same order on every call: newest id first
        $messageIdsQueryBuilder->addOrderBy("$alias.id", 'DESC');
        $messageIdsQueryBuilder->setMaxResults($limit);
        // find() applies the read rights by itself; a scalar query does not — they are added here (they also exclude
        // truncated messages)
        DBAIConversationMessage::applyReadRightsQuery($messageIdsQueryBuilder);
        return $messageIdsQueryBuilder;
    }

    /**
     * The keyword query as PostgreSQL's web-search query language reads it with the meaning "any of these words":
     * the words of the query (letters, digits and underscores; everything else separates words), each once, joined
     * with `or`. Words shorter than {@see KEYWORD_QUERY_MINIMUM_WORD_LENGTH} characters are left out, as MariaDB's
     * full-text index leaves them out — a search for "is" or "a" would match nearly every message. The word `or`
     * itself is the operator of that language and is left out too. A query without a word left gives the empty
     * text, which matches no message. Pure.
     */
    public static function buildKeywordQueryTextForPostgres(string $query): string
    {
        $queryWords = preg_split('/[^\p{L}\p{N}_]+/u', mb_strtolower($query), -1, PREG_SPLIT_NO_EMPTY) ?: [];
        $searchedWords = [];
        foreach ($queryWords as $queryWord) {
            if (mb_strlen($queryWord) < self::KEYWORD_QUERY_MINIMUM_WORD_LENGTH || $queryWord === 'or') {
                continue;
            }
            $searchedWords[$queryWord] = $queryWord;
        }
        return implode(' or ', $searchedWords);
    }

    /**
     * Run a query that returns ranked message ids and load the search-hit columns of exactly those rows, in the
     * order of the ranking. Two queries: ids, then rows.
     */
    protected function findMessagesRankedByMessageIdsQuery(DoctrineQueryBuilder $messageIdsQueryBuilder): ?AIConversationMessages
    {
        $this->switchKeywordSearchToFulltextIndexWhenScopeIsLarge($messageIdsQueryBuilder);
        $rankedMessageIds = array_map('intval', $messageIdsQueryBuilder->getQuery()->getSingleColumnResult());
        if ($rankedMessageIds === []) {
            return AIConversationMessages::newInstance();
        }
        $alias = self::getBaseModelAlias();
        $messagesQueryBuilder = self::createQueryBuilder();
        $messagesQueryBuilder
            ->andWhere("$alias.id IN (:rankedMessageIds)")
            ->setParameter('rankedMessageIds', $rankedMessageIds)
            // every ranked row: without an own limit the default page size of the query options cuts the set
            ->setMaxResults(count($rankedMessageIds));
        return $this->findWithSearchHitColumns($messagesQueryBuilder)?->buildMessagesInOrderOfIds($rankedMessageIds);
    }

    /**
     * MariaDB: a keyword search of {@see buildKeywordSearchMessageIdsQueryBuilder()} reads through its scope and
     * scores each message of it. When the scope holds more than {@see getKeywordSearchScopeScanMaxMessages()}
     * messages, the full-text condition is added to the WHERE part, so the query reads through the full-text index
     * as before (every row of the table that holds a word of the query, then the scope): for a very large scope and
     * a rare word that reads less. Same hits, same order either way. The size is probed with one query that reads at
     * most that many rows of the scope (ids only, no score). Changes nothing on PostgreSQL and for a query that
     * already has the condition in its WHERE part (no hidden score in the HAVING part).
     *
     * @return bool whether the full-text condition was added
     */
    public function switchKeywordSearchToFulltextIndexWhenScopeIsLarge(DoctrineQueryBuilder $messageIdsQueryBuilder): bool
    {
        $havingPart = $messageIdsQueryBuilder->getDQLPart('having');
        if ($havingPart === null || !str_contains((string)$havingPart, static::KEYWORD_SCORE_ALIAS)) {
            return false;
        }
        if (!$this->isKeywordSearchScopeLargerThan($messageIdsQueryBuilder, $this->getKeywordSearchScopeScanMaxMessages())) {
            return false;
        }
        $alias = self::getBaseModelAlias();
        $messageIdsQueryBuilder->andWhere("MATCH($alias.message) AGAINST(:keywordQuery) > 0");
        return true;
    }

    /**
     * Whether the scope of the keyword search `$messageIdsQueryBuilder` (its joins and WHERE part, the read rights
     * included, without the score) holds more than `$maxMessages` messages. Reads at most `$maxMessages + 1` rows of
     * the scope and returns at most one id.
     */
    public function isKeywordSearchScopeLargerThan(DoctrineQueryBuilder $messageIdsQueryBuilder, int $maxMessages): bool
    {
        $alias = self::getBaseModelAlias();
        $scopeProbeQueryBuilder = clone $messageIdsQueryBuilder;
        $scopeProbeQueryBuilder
            ->select("$alias.id")
            ->resetDQLPart('having')
            ->resetDQLPart('orderBy')
            ->setFirstResult(max(0, $maxMessages))
            ->setMaxResults(1);
        // the score is gone from the probe: its search text would be a parameter the query does not use
        $parametersOfScope = [];
        foreach ($scopeProbeQueryBuilder->getParameters() as $parameter) {
            if ($parameter->getName() !== 'keywordQuery') {
                $parametersOfScope[] = $parameter;
            }
        }
        $scopeProbeQueryBuilder->setParameters(new ArrayCollection($parametersOfScope));
        return $scopeProbeQueryBuilder->getQuery()->getSingleColumnResult() !== [];
    }

    /**
     * The most messages a keyword search on MariaDB reads through its scope: the setting
     * {@see KEYWORD_SEARCH_SCOPE_SCAN_MAX_MESSAGES_SETTING} when it is a positive whole number, else
     * {@see KEYWORD_SEARCH_SCOPE_SCAN_MAX_MESSAGES}.
     */
    public function getKeywordSearchScopeScanMaxMessages(): int
    {
        try {
            $configuredMaxMessages = Config::getSetting(static::KEYWORD_SEARCH_SCOPE_SCAN_MAX_MESSAGES_SETTING);
            if (is_numeric($configuredMaxMessages) && (int)$configuredMaxMessages > 0) {
                return (int)$configuredMaxMessages;
            }
        } catch (Throwable) {
        }
        return static::KEYWORD_SEARCH_SCOPE_SCAN_MAX_MESSAGES;
    }

    /**
     * The position (conversation id and index) of message `$messageId` (not truncated), WITHOUT the read rights: two
     * numbers, no text. For the read around a message named by its id whose conversation the caller then checks
     * against the scope of the search ({@see DBAIConversations::findConversationInSearchScope()}) before it reads
     * anything.
     */
    public function findPositionOfMessageIgnoringRights(int $messageId): ?AIConversationMessagePosition
    {
        $alias = self::getBaseModelAlias();
        $queryBuilder = self::createQueryBuilder(true);
        $queryBuilder
            ->select("$alias.aiConversationId AS aiConversationId", "$alias.indexInConversation AS indexInConversation")
            ->andWhere("$alias.id = :lookupMessageId")
            ->andWhere("$alias.truncatedAt IS NULL")
            ->setParameter('lookupMessageId', $messageId)
            ->setMaxResults(1);
        $positionRow = $queryBuilder->getQuery()->getOneOrNullResult(AbstractQuery::HYDRATE_ARRAY);
        if (!is_array($positionRow) || ($positionRow['aiConversationId'] ?? null) === null || ($positionRow['indexInConversation'] ?? null) === null) {
            return null;
        }
        return AIConversationMessagePosition::forConversationAndIndex((int)$positionRow['aiConversationId'], (int)$positionRow['indexInConversation']);
    }

    /**
     * Restrict a message query to the conversations whose `accountId` is the account's and that the search answers
     * from ({@see DBAIConversations::restrictToConversationsTheSearchAcrossConversationsAnswersFrom()}: no eval run, no
     * left-out purpose, no scheduled run). This is a filter of the search, not a right: it also holds where the read rights are wider — an account with the admin role (no
     * condition at all), or an account the application lets read the conversations of other accounts (the accounts
     * below it, the accounts it provisioned).
     *
     * With `$searchableAgentSpaceIds` the conversations of those spaces (any account) are in scope too
     * ({@see DBAIConversations::restrictToConversationsOfAccountOrAgentSpaces()}); the caller lifts the row rights for
     * such a search, the scope is then the authorization.
     *
     * @param int[] $searchableAgentSpaceIds
     */
    protected function restrictToConversationsOfAccount(DoctrineQueryBuilder $queryBuilder, Account $account, array $searchableAgentSpaceIds = []): void
    {
        $this->restrictToConversationsOfAccountIncludingEvalRuns($queryBuilder, $account, $searchableAgentSpaceIds);
        DBAIConversations::restrictToConversationsThatAreNoEvalRunExceptSeededHistory($queryBuilder, self::getBaseModelAlias() . '_aiConversation_ofAccount');
    }

    /**
     * {@see restrictToConversationsOfAccount()} with the eval-run conversations: the search of a history filter that
     * asks for them (`includeEvalRunConversations`).
     *
     * @param int[] $searchableAgentSpaceIds
     */
    protected function restrictToConversationsOfAccountIncludingEvalRuns(DoctrineQueryBuilder $queryBuilder, Account $account, array $searchableAgentSpaceIds = []): void
    {
        $alias = self::getBaseModelAlias();
        $conversationAlias = $alias . '_aiConversation_ofAccount';
        $queryBuilder->innerJoin($alias . '.aiConversation', $conversationAlias);
        $dialogueCondition = null;
        if (DBAIConversations::normalizePositiveIds($searchableAgentSpaceIds) !== []) {
            // of another account's conversation only the dialogue (owner and assistant text), as readConversation shows it
            $dialogueCondition = "$alias.messageType = :scopeDialogueMessageType AND $alias.role IN (:scopeDialogueRoles)";
            $queryBuilder
                ->setParameter('scopeDialogueMessageType', AIConversationMessage::MESSAGE_TEXT)
                ->setParameter('scopeDialogueRoles', [AIConversationMessage::ROLE_USER, AIConversationMessage::ROLE_ASSISTANT]);
        }
        DBAIConversations::restrictToConversationsOfAccountOrAgentSpaces(
            $queryBuilder,
            $conversationAlias,
            (int)$account->id,
            $searchableAgentSpaceIds,
            'conversation',
            $dialogueCondition
        );
        DBAIConversations::restrictToConversationsTheSearchAcrossConversationsAnswersFromIncludingEvalRuns($queryBuilder, $conversationAlias);
    }

    /**
     * Content messages immediately BEFORE an anchor index (NEAREST-anchor first) — the before-half of the
     * `loadMessageContext` window. ONLY user input + assistant prose (`messageType=TEXT`, role∈{USER,ASSISTANT},
     * non-empty, not truncated) — tool-call / signal / empty turns are skipped so the window is clean dialogue.
     * Reduced-column projection ({@see findWithSearchHitColumns}); restricted by the read rights alone; `LIMIT` keeps it
     * cheap (load only what the cap needs). Returns nearest-first (DESC) so the assembler fills outward from the anchor.
     *
     * @return AIConversationMessages|null
     */
    public function findContentMessagesBeforeIndex(int $conversationId, int $anchorIndex, int $limit): ?AIConversationMessages
    {
        return $this->findContentMessagesOnSide($conversationId, $anchorIndex, $limit, true);
    }

    /**
     * Content messages immediately AFTER an anchor index (NEAREST-anchor first) — the after-half of the window. Same
     * content filter + reduced projection + rights as {@see findContentMessagesBeforeIndex}.
     *
     * @return AIConversationMessages|null
     */
    public function findContentMessagesAfterIndex(int $conversationId, int $anchorIndex, int $limit): ?AIConversationMessages
    {
        return $this->findContentMessagesOnSide($conversationId, $anchorIndex, $limit, false);
    }

    /**
     * The highest `supervisorTurnMessageId` of any SUPERVISOR_STEERING signal already materialized on this
     * conversation — the MONOTONIC consumed marker for the single-writer steer materialization: the
     * drive worker appends only supervisor verdicts NEWER than this, so it never re-appends one (idempotent under
     * redelivery) and stays correct even after compaction evicts the older steers from the loaded tail. 0 = none yet.
     */
    public function findLastConsumedSupervisorTurnMessageId(int $conversationId): int
    {
        // A raw scalar aggregate (mirrors {@see DBEntitySet::count()}), NOT a hydrated find(): the consumed marker is
        // an INTERNAL loop read keyed by the trusted conversationId (the one being driven under its run-claim), so it
        // deliberately bypasses applyReadRightsQuery — the rights JOIN's account gate returned 0 rows in the worker's
        // auth context and made every drive re-materialize the same verdicts (steer duplication). No hydration + no
        // entity-registry cache also removes any stale-empty result across the turn's repeated calls.
        $alias = self::getBaseModelAlias();
        $queryBuilder = self::createQueryBuilder(true);
        $queryBuilder
            ->select("MAX($alias.supervisorTurnMessageId)")
            ->andWhere("$alias.aiConversationId = :conversationId")
            ->andWhere("$alias.signalSource IN (:supervisorSources)")
            ->setParameter('conversationId', $conversationId)
            ->setParameter('supervisorSources', ConversationSignalSources::getValuesOfSupervisorSignals());
        return (int)($queryBuilder->getQuery()->getSingleScalarResult() ?? 0);
    }

    /** Load ONE message by id with the reduced search-hit projection (id/locus/role/text) + rights — the anchor of a
     *  {@see \DDD\Domain\AI\Services\Conversations\AIConversationMessagesService::loadMessageContext} window. */
    public function findContentMessageById(int $id): ?AIConversationMessage
    {
        $alias = self::getBaseModelAlias();
        $queryBuilder = self::createQueryBuilder();
        $queryBuilder->andWhere("$alias.id = :id")->setParameter('id', $id)->setMaxResults(1);
        return $this->findWithSearchHitColumns($queryBuilder)?->first();
    }

    /** Shared builder for the two sides — only the index comparison + order direction differ. NEAREST-anchor first. */
    protected function findContentMessagesOnSide(int $conversationId, int $anchorIndex, int $limit, bool $before): ?AIConversationMessages
    {
        if ($limit < 1) {
            return AIConversationMessages::newInstance();
        }
        $alias = self::getBaseModelAlias();
        $queryBuilder = self::createQueryBuilder();
        $queryBuilder
            ->andWhere("$alias.aiConversationId = :conversationId")
            ->andWhere("$alias.messageType = :textType")
            ->andWhere("$alias.role IN (:roles)")
            ->andWhere("$alias.message IS NOT NULL")
            ->andWhere("TRIM($alias.message) != ''")
            ->andWhere("$alias.truncatedAt IS NULL")
            ->andWhere($before ? "$alias.indexInConversation < :anchorIndex" : "$alias.indexInConversation > :anchorIndex")
            ->addOrderBy("$alias.indexInConversation", $before ? 'DESC' : 'ASC')
            ->setParameter('conversationId', $conversationId)
            ->setParameter('textType', AIConversationMessage::MESSAGE_TEXT)
            ->setParameter('roles', [AIConversationMessage::ROLE_USER, AIConversationMessage::ROLE_ASSISTANT])
            ->setParameter('anchorIndex', $anchorIndex)
            ->setMaxResults($limit);
        return $this->findWithSearchHitColumns($queryBuilder);
    }

    /**
     * One page of persisted TEXT messages still missing their embedding ROW (the backfill) — the async
     * dispatch covers new messages, this catches the pre-existing corpus + any dispatch misses. "Un-embedded" is now a
     * clean `LEFT JOIN m.messageEmbedding e ... WHERE e.id IS NULL` (no embedding row exists), NOT a zero-vector
     * comparison — the redesign's whole point. Only non-empty TEXT rows are recall units. Ordered by id so paging is
     * stable. `$afterId` is a keyset cursor: the SYNC backfill omits it (each embedded message gains a row → leaves the
     * no-row set, so a re-query advances), but the ASYNC backfill (dispatch-only) MUST pass it — a dispatched message
     * has no row until the worker runs, so without the `id > $afterId` cursor the next page would re-return (and
     * re-dispatch) the same messages. Pass the highest id of the previous page.
     *
     * @return AIConversationMessages|null
     */
    public function findUnembedded(int $limit = 100, ?int $afterId = null): ?AIConversationMessages
    {
        $alias = self::getBaseModelAlias();
        $queryBuilder = self::createQueryBuilder(true); // true: add SELECT+FROM so the root alias exists before the join (find() detects it + skips re-adding)
        if ($afterId !== null) {
            $queryBuilder->andWhere("$alias.id > :afterId")->setParameter('afterId', $afterId);
        }
        $queryBuilder
            // UN-EMBEDDED = no embedding row (LEFT JOIN the to-many relation → the joined row is NULL). Absence of a row
            // is the indexable "not embedded" marker (the redesign replaced the old zero-vector sentinel).
            ->leftJoin("$alias.messageEmbeddings", 'messageEmbedding')
            ->andWhere('messageEmbedding.id IS NULL')
            ->andWhere("$alias.messageType = :textType")
            // EXCLUDE empty-text rows: {@see AIConversationMessageEmbeddingsService::isEmbeddable} SKIPS a message with
            // empty text (nothing to embed), so an empty-text TEXT row never gains a row — without this filter it is
            // returned by every `findUnembedded` page and the backfill LOOPS on it, never reaching real content rows.
            ->andWhere("$alias.message IS NOT NULL")
            ->andWhere("TRIM($alias.message) != ''")
            ->andWhere("$alias.truncatedAt IS NULL")
            // a message of a private conversation is never embedded
            ->andWhere(DBAIConversations::buildConversationIdIsNotContentPrivateDqlCondition("$alias.aiConversationId"))
            ->addOrderBy("$alias.id", 'ASC')
            ->setParameter('textType', AIConversationMessage::MESSAGE_TEXT)
            ->setMaxResults($limit);
        return $this->find($queryBuilder);
    }

    /**
     * Load search hits through the {@see AIConversationMessage::SEARCH_HIT_LOAD_COLUMNS} partial SELECT:
     * a hit renders only its text + locus, so the heavy columns are never hydrated. The ranked vector lives in the
     * joined embedding row (the COSINE_DISTANCE ORDER BY references `messageEmbedding.embedding` in SQL; it is never
     * selected/hydrated). Cache-bypassed (a partial-hydrated entity must not enter the process-static registry) +
     * snapshot/restore so the projection never leaks into another query in this request.
     */
    protected function findWithSearchHitColumns(DoctrineQueryBuilder $queryBuilder): ?AIConversationMessages
    {
        AIConversationMessages::setDefaultQueryOptionsSnapshot();
        try {
            // setSelect() takes the SelectOptions BY REFERENCE — assign to a variable first.
            $select = SelectOptions::fromString(implode(',', AIConversationMessage::SEARCH_HIT_LOAD_COLUMNS));
            AIConversationMessages::getDefaultQueryOptions()->setSelect($select, false);
            return $this->find($queryBuilder, false);
        } finally {
            AIConversationMessages::restoreDefaultQueryOptionsSnapshot();
        }
    }

    /**
     * One page of the dialogue of a conversation for the agent's `readConversation`: user input and assistant prose
     * (TEXT, role USER or ASSISTANT, not empty, not truncated) from index `$fromIndex` on, oldest first, at most
     * `$limit`. Reduced columns ({@see findWithSearchHitColumns()}), under the read rights.
     *
     * @return AIConversationMessages|null
     */
    public function findContentMessagesFromIndex(int $conversationId, int $fromIndex, int $limit): ?AIConversationMessages
    {
        if ($limit < 1) {
            return AIConversationMessages::newInstance();
        }
        $alias = self::getBaseModelAlias();
        $queryBuilder = self::createQueryBuilder();
        $queryBuilder
            ->andWhere("$alias.aiConversationId = :conversationId")
            ->andWhere("$alias.messageType = :textType")
            ->andWhere("$alias.role IN (:roles)")
            ->andWhere("$alias.message IS NOT NULL")
            ->andWhere("TRIM($alias.message) != ''")
            ->andWhere("$alias.truncatedAt IS NULL")
            ->andWhere("$alias.indexInConversation >= :fromIndex")
            ->addOrderBy("$alias.indexInConversation", 'ASC')
            ->setParameter('conversationId', $conversationId)
            ->setParameter('textType', AIConversationMessage::MESSAGE_TEXT)
            ->setParameter('roles', [AIConversationMessage::ROLE_USER, AIConversationMessage::ROLE_ASSISTANT])
            ->setParameter('fromIndex', max(0, $fromIndex))
            ->setMaxResults($limit);
        return $this->findWithSearchHitColumns($queryBuilder);
    }
}
