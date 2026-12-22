<?php

declare(strict_types=1);

namespace DDD\Domain\AI\Services\Conversations;

use DDD\Domain\AI\Entities\Conversations\AIConversation;
use DDD\Domain\AI\Entities\Conversations\AIConversations;
use DDD\Domain\AI\Entities\Conversations\Purposes\AIConversationPurpose;
use DDD\Domain\AI\Entities\Conversations\Messages\AIConversationMessage;
use DDD\Domain\AI\Entities\Conversations\Messages\AIConversationMessages;
use DDD\Domain\AI\Entities\Conversations\Recall\AgentConversationRecallMessage;
use DDD\Domain\AI\Entities\Conversations\Recall\AgentConversationRecallResult;
use DDD\Domain\AI\Entities\Conversations\Recall\AgentConversationRecallRow;
use DDD\Domain\AI\Entities\Conversations\Recall\AgentConversationRecallTranscript;
use DDD\Domain\AI\Entities\Conversations\Recall\ConversationSearchTimings;
use DDD\Domain\AI\Entities\Conversations\Recall\SemanticSearchHit;
use DDD\Domain\AI\Entities\Conversations\Recall\SemanticSearchHits;
use DDD\Domain\AI\Services\Connections\AgentConnectionsService;
use DDD\Domain\AI\Entities\Conversations\Messages\AIConversationMessagePosition;
use DDD\Domain\AI\Repo\DB\AgentSpaces\DBAgentSpace;
use DDD\Domain\AI\Repo\DB\Conversations\DBAIConversations;
use DDD\Domain\AI\Repo\DB\Conversations\Messages\DBAIConversationMessages;
use DDD\Domain\AI\Services\AgentSpaces\AgentSpaceAnchorsService;
use DDD\Domain\AI\Services\AgentSpaces\AgentSpacesService;
use DDD\Domain\Base\Repo\DB\DBEntity;
use DDD\Infrastructure\Services\AuthService;
use DDD\Infrastructure\Services\Service;
use DDD\Domain\Common\Entities\Accounts\Account;
use DDD\Infrastructure\Base\DateTime\DateTime;
use DDD\Infrastructure\Exceptions\ForbiddenException;
use DDD\Infrastructure\Exceptions\NotFoundException;
use DDD\Infrastructure\Services\DDDService;
use ReflectionMethod;

/**
 * The agent's recall of what was said: in the owner's earlier conversations (tools `searchConversations` and
 * `readConversation`) and earlier in the conversation the call runs in (`searchThisConversation`, which the model needs
 * once compaction or eviction took a detail out of its context), all of
 * {@see \DDD\Presentation\Mcp\Client\Agents\AgentConversationsMCPPackage}.
 *
 * An application customises it through a same-path subclass: the audience of its conversations
 * ({@see isConversationReadByOthers()}), the space label ({@see describeAgentSpace()}), the candidates of a search
 * ({@see findRecallCandidates()}), the readable conversation ({@see findReadableConversation()}) and the result rows
 * ({@see buildRow()}, {@see buildRecallMessage()}); the retrieval itself through {@see SemanticSearchService}.
 *
 * Visibility: the conversations of the acting account in EVERY space, read under the read rights of the conversation
 * table, customer-visible, the owner's dialogue only
 * ({@see DBAIConversations::restrictToConversationsTheSearchAcrossConversationsAnswersFrom()}); the message search is
 * {@see SemanticSearchService::searchAcrossConversations()}, the search box of the chat. A host widens the scope to the
 * conversations of other accounts in the spaces the acting account may read ({@see findSearchableAgentSpaceIds()},
 * default none; {@see findAgentSpaceIdsReadableUnderTheRights()} answers it from the AgentSpace read rights). Such a
 * conversation is found and read through the scope condition (account OR space) with the row rights of the
 * conversation tables lifted for that query, and every filter of the search applies to it; a row names its owner
 * ({@see describeOwnerOfConversation()}). Whether the space alone authorizes that read is the host's choice
 * ({@see SemanticSearchService::isAgentSpaceAuthorizingConversationReads()}, setting
 * `AI.conversationRecall.agentSpaceAuthorizesReading`, default yes); where it does not, a conversation of another
 * account is found and read only when the acting account may read it under its conversation read rights: that rule
 * is part of the queries of the search, the candidates and the read ({@see SemanticSearchService::openReaderRuleOfSearchScope()}),
 * and checked once more on their results ({@see SemanticSearchService::findIdsOfConversationsReadableInSearchScope()}).
 *
 * Audience rule (as for connections): text of a conversation flows into the current conversation only when the
 * readers of the source are not narrower than the readers of the current one. A conversation only its owner reads
 * receives from every visible conversation; a conversation others read ({@see isConversationReadByOthers()}) receives
 * only from conversations of its own space. Without a current conversation (an MCP client) there is no audience to
 * protect.
 */
class AgentConversationRecallService extends Service
{
    public const int DEFAULT_SEARCH_LIMIT = 6;
    public const int MAX_SEARCH_LIMIT = 15;
    /** The most conversations a search without a query lists (a period: "what did we discuss last week") */
    public const int MAX_LIST_LIMIT = 25;
    public const int HITS_PER_CONVERSATION = 2;
    public const int EXCERPT_CHARS = 320;
    public const int DEFAULT_READ_LIMIT = 30;
    /** The messages a read around one message returns by default: the message and the dialogue before and after it */
    public const int DEFAULT_READ_AROUND_LIMIT = 10;
    public const int MAX_READ_LIMIT = 80;
    public const int MAX_READ_MESSAGE_CHARS = 1500;
    public const int DEFAULT_THIS_CONVERSATION_LIMIT = 5;
    public const int MAX_THIS_CONVERSATION_LIMIT = 10;
    /** Long excerpts: a hit of the conversation the model works in replaces a detail that left its context */
    public const int THIS_CONVERSATION_EXCERPT_CHARS = 1500;
    /** How many more candidates a search over searchable spaces reads than it answers: the conversations the reader
     *  may not see leave room for others ({@see findRecallCandidatesInScope()}) */
    public const int RECALL_CANDIDATES_OVERFETCH_FACTOR = 2;

    /**
     * The conversation the owner talks in when a call runs in `$currentConversation`: the root of its delegation tree
     * (a delegated sub-task works for the root's dialogue), the conversation itself for a root or when the root cannot
     * be read.
     */
    public function findThisConversation(AIConversation $currentConversation): AIConversation
    {
        $treeRootConversationId = $currentConversation->getTreeRootConversationId();
        if ($treeRootConversationId < 1 || $treeRootConversationId === (int)($currentConversation->id ?? 0)) {
            return $currentConversation;
        }
        $treeRootConversation = $this->findOwnConversation($treeRootConversationId);
        return $treeRootConversation instanceof AIConversation ? $treeRootConversation : $currentConversation;
    }

    /** Whether `$conversationId` is the conversation the call runs in or the root of its delegation tree */
    public function isOwnConversation(?AIConversation $currentConversation, int $conversationId): bool
    {
        if ($currentConversation === null || $conversationId < 1) {
            return false;
        }
        return $conversationId === (int)($currentConversation->id ?? 0) || $conversationId === $currentConversation->getTreeRootConversationId();
    }

    /**
     * Searches the conversation `$conversation` ({@see findThisConversation()}) by meaning and by words: its messages
     * and the regions of its compaction nodes ({@see SemanticSearchService::searchWithinConversation()}), best hit
     * first. For a detail that left the model's context; the conversation's own text, so no audience rule and no recall
     * switch applies.
     */
    public function searchThisConversation(AIConversation $conversation, string $query, int $limit): SemanticSearchHits
    {
        $hits = new SemanticSearchHits();
        $query = trim($query);
        if ($query === '') {
            return $hits;
        }
        $limit = max(1, min($limit, static::MAX_THIS_CONVERSATION_LIMIT));
        /** @var SemanticSearchService $semanticSearchService */
        $semanticSearchService = DDDService::instance()->getService(SemanticSearchService::class);
        $foundHits = $semanticSearchService->searchWithinConversation($conversation, $query, $limit, static::THIS_CONVERSATION_EXCERPT_CHARS);
        if ($foundHits !== []) {
            $hits->add(...$foundHits);
        }
        return $hits;
    }

    /**
     * Searches the account's conversations: titles and summaries (any word) and messages (fulltext + semantic). An
     * empty query lists the most recent conversations (up to {@see MAX_LIST_LIMIT}). The current conversation is left
     * out.
     *
     * @throws ForbiddenException when cross-conversation recall is switched off for the current conversation
     */
    public function searchConversations(
        Account $account,
        ?AIConversation $currentConversation,
        string $query,
        ?int $agentSpaceId,
        ?DateTime $from,
        ?DateTime $to,
        int $limit
    ): AgentConversationRecallResult {
        $this->requireRecallEnabled($currentConversation);
        $query = trim($query);
        $limit = max(1, min($limit, $query === '' ? static::MAX_LIST_LIMIT : static::MAX_SEARCH_LIMIT));

        // where the time goes ({@see AgentConversationRecallResult::$searchTimings})
        $searchTimings = new ConversationSearchTimings();
        $stageStartedAt = hrtime(true);
        $searchableAgentSpaceIds = $this->findSearchableAgentSpaceIdsOfActingAccount($account);
        $stageStartedAt = $searchTimings->addStage('scope', $stageStartedAt, count($searchableAgentSpaceIds));

        /** @var array<int, SemanticSearchHit[]> $hitsByConversationId best conversation first */
        $hitsByConversationId = [];
        if ($query !== '') {
            /** @var SemanticSearchService $semanticSearchService */
            $semanticSearchService = DDDService::instance()->getService(SemanticSearchService::class);
            $semanticSearchService->forgetTimingsOfLastSearchAcrossConversations();
            $hits = $semanticSearchService->searchAcrossConversations($account, $query, $limit * 4, static::EXCERPT_CHARS, $searchableAgentSpaceIds);
            $stageStartedAt = $searchTimings->addStage('search', $stageStartedAt, count($hits));
            $searchTimings->addStagesWithPrefix('search-', $semanticSearchService->getTimingsOfLastSearchAcrossConversations()?->searchTimings);
            foreach ($hits as $hit) {
                if ($hit->conversationId === null || $this->isOwnConversation($currentConversation, $hit->conversationId)) {
                    continue;
                }
                if (!$this->isMomentInWindow($hit->created, $from, $to)) {
                    continue;
                }
                $hitsByConversationId[$hit->conversationId][] = $hit;
            }
        }

        $candidateConversations = $this->findRecallCandidatesInScope(
            $account,
            $this->splitIntoWords($query),
            $agentSpaceId,
            $from,
            $to,
            $limit * 2,
            $searchableAgentSpaceIds
        );
        $stageStartedAt = $searchTimings->addStage('candidates', $stageStartedAt, $candidateConversations?->count() ?? 0);
        /** @var array<int, AIConversation> $conversationsById */
        $conversationsById = [];
        foreach ($candidateConversations?->getElements() ?? [] as $conversation) {
            $conversationsById[(int)$conversation->id] = $conversation;
        }

        $orderedConversationIds = array_keys($hitsByConversationId);
        foreach (array_keys($conversationsById) as $conversationId) {
            if (!in_array($conversationId, $orderedConversationIds, true)) {
                $orderedConversationIds[] = $conversationId;
            }
        }

        $result = new AgentConversationRecallResult();
        $result->query = $query;
        $result->currentConversationIsShared = $currentConversation !== null && $this->isConversationSharedWithOthers($currentConversation);
        // the conversations of hits that are no candidate: read together, one read and one check for all of them
        $conversationReadStartedAt = hrtime(true);
        $hitConversationIdsToRead = [];
        foreach (array_keys($hitsByConversationId) as $conversationId) {
            if (!isset($conversationsById[$conversationId]) && !$this->isOwnConversation($currentConversation, $conversationId)) {
                $hitConversationIdsToRead[] = $conversationId;
            }
        }
        /** @var array<int, AIConversation> $hitConversationsById method-local */
        $hitConversationsById = [];
        if ($hitConversationIdsToRead !== []) {
            foreach ($this->findConversationsOfSearchAmong($hitConversationIdsToRead, $account, $searchableAgentSpaceIds)->getElements() as $hitConversation) {
                $hitConversationsById[(int)$hitConversation->id] = $hitConversation;
            }
        }
        $conversationReadsNanoseconds = hrtime(true) - $conversationReadStartedAt;
        $conversationReadCount = count($hitConversationIdsToRead);
        foreach ($orderedConversationIds as $conversationId) {
            if ($this->isOwnConversation($currentConversation, $conversationId) || $result->rows->count() >= $limit) {
                continue;
            }
            $conversation = $conversationsById[$conversationId] ?? $hitConversationsById[$conversationId] ?? null;
            if (!$conversation instanceof AIConversation) {
                continue; // not readable under the rights or hidden: as if it did not exist
            }
            if ($agentSpaceId !== null && (int)($conversation->agentSpaceId ?? 0) !== $agentSpaceId) {
                continue;
            }
            if (!$this->mayContentFlowInto($conversation, $currentConversation)) {
                $result->leftOutForAudienceCount++;
                continue;
            }
            $row = $this->buildRow($conversation, array_slice($hitsByConversationId[$conversationId] ?? [], 0, static::HITS_PER_CONVERSATION));
            $this->applyOwnerOfConversation($row, $conversation, $account);
            $result->rows->add($row);
        }
        $searchTimings->addStage('rows', $stageStartedAt, $result->rows->count());
        $searchTimings->addStageMilliseconds('rows-conversationReads', (int)round($conversationReadsNanoseconds / 1_000_000), $conversationReadCount);
        $result->searchTimings = $searchTimings->searchTimings;
        return $result;
    }

    /**
     * One page of the dialogue of a conversation the account may read: from `$fromIndex` on, or, with `$aroundIndex`
     * (the index of a search hit), the dialogue around that message — a few messages before it, the message, the rest
     * after it. The conversation the call runs in (and the root of its delegation tree, {@see isOwnConversation()}) is
     * read under the read rights alone, without the recall switch and the audience rule (its own text).
     *
     * @throws NotFoundException for an unknown, unreadable or hidden conversation
     * @throws ForbiddenException when the audience rule keeps its text out of the current conversation
     */
    public function readConversation(
        ?AIConversation $currentConversation,
        int $conversationId,
        int $fromIndex,
        int $limit,
        ?int $aroundIndex = null
    ): AgentConversationRecallTranscript {
        $isOwnConversation = $this->isOwnConversation($currentConversation, $conversationId);
        if (!$isOwnConversation) {
            $this->requireRecallEnabled($currentConversation);
        }
        $actingAccount = $isOwnConversation ? null : $this->findActingAccount($currentConversation);
        $searchableAgentSpaceIds = $actingAccount !== null ? $this->findSearchableAgentSpaceIdsOfActingAccount($actingAccount) : [];
        $conversation = $isOwnConversation ? $this->findOwnConversation($conversationId) : $this->findReadableConversation($conversationId);
        $isOfAnotherAccountInScope = false;
        if (
            !$isOwnConversation
            && $actingAccount !== null
            && $searchableAgentSpaceIds !== []
            && (!$conversation instanceof AIConversation || !$this->isConversationOfActingAccount($conversation, $currentConversation))
        ) {
            // another account's conversation: only through the scope of the search (one of the readable spaces)
            $conversation = $this->findConversationOfSearch($conversationId, $actingAccount, $searchableAgentSpaceIds);
            $isOfAnotherAccountInScope = $conversation instanceof AIConversation
                && !$this->isConversationOfActingAccount($conversation, $currentConversation);
        }
        if (
            !$conversation instanceof AIConversation
            || (!$isOwnConversation && !$isOfAnotherAccountInScope && !$this->isConversationOfActingAccount($conversation, $currentConversation))
        ) {
            throw new NotFoundException("Conversation #$conversationId was not found or may not be read. Find conversations with searchConversations.");
        }
        if (!$isOwnConversation && !$this->mayContentFlowInto($conversation, $currentConversation)) {
            throw new ForbiddenException(
                "Conversation #$conversationId lies in a space with fewer readers than this conversation; its text is not shown here. The owner can read it from that space."
            );
        }
        $limit = max(1, min($limit, static::MAX_READ_LIMIT));
        /** @var DBAIConversationMessages $messagesRepository */
        $messagesRepository = AIConversationMessages::getRepoClassInstance();
        // the messages of another account's conversation lie outside the row rights; the conversation passed the scope
        if ($isOfAnotherAccountInScope) {
            DDDService::instance()->deactivateEntityRightsRestrictions();
        }
        try {
            if ($aroundIndex !== null) {
                $fromIndex = $this->findFirstIndexOfReadAround($messagesRepository, $conversationId, max(0, $aroundIndex), $limit);
            }
            $messages = $messagesRepository->findContentMessagesFromIndex($conversationId, $fromIndex, $limit + 1)?->getElements() ?? [];
        } finally {
            if ($isOfAnotherAccountInScope) {
                DDDService::instance()->restoreEntityRightsRestrictionsStateSnapshot();
            }
        }

        $transcript = new AgentConversationRecallTranscript();
        $transcript->conversation = $this->buildRow($conversation, []);
        if ($actingAccount !== null) {
            $this->applyOwnerOfConversation($transcript->conversation, $conversation, $actingAccount);
        }
        $transcript->aroundIndex = $aroundIndex !== null ? max(0, $aroundIndex) : null;
        foreach (array_slice(array_values($messages), 0, $limit) as $message) {
            $recallMessage = $this->buildRecallMessage($message);
            $transcript->messages->add($recallMessage);
        }
        if (count($messages) > $limit) {
            $transcript->nextFromIndex = (int)$messages[$limit]->indexInConversation;
        }
        return $transcript;
    }

    /**
     * One page of the dialogue around the message `$messageId` — a message a signal, a link or a widget names by its
     * id — read as {@see readConversation()} reads around a match: the message is found under the read rights
     * ({@see findMessageToReadAround()}), its conversation under every rule of a read.
     *
     * @throws NotFoundException for an unknown or unreadable message, and as {@see readConversation()}
     * @throws ForbiddenException as {@see readConversation()}
     */
    public function readConversationAroundMessage(?AIConversation $currentConversation, int $messageId, int $limit): AgentConversationRecallTranscript
    {
        $message = $this->findMessageToReadAround($messageId);
        if ($message instanceof AIConversationMessage && isset($message->aiConversationId, $message->indexInConversation)) {
            return $this->readConversation($currentConversation, (int)$message->aiConversationId, 0, $limit, (int)$message->indexInConversation);
        }
        // a message of another account: its two numbers alone, then the conversation only through the scope of the search
        $actingAccount = $this->findActingAccount($currentConversation);
        $searchableAgentSpaceIds = $actingAccount !== null ? $this->findSearchableAgentSpaceIdsOfActingAccount($actingAccount) : [];
        if ($actingAccount !== null && $searchableAgentSpaceIds !== []) {
            $messagePosition = $this->findPositionOfMessageIgnoringRights($messageId);
            if (
                $messagePosition !== null
                && $this->findConversationOfSearch($messagePosition->aiConversationId, $actingAccount, $searchableAgentSpaceIds) instanceof AIConversation
            ) {
                return $this->readConversation($currentConversation, $messagePosition->aiConversationId, 0, $limit, $messagePosition->indexInConversation);
            }
        }
        throw new NotFoundException("Message #$messageId was not found or may not be read. Find conversations with searchConversations.");
    }

    /**
     * Whether `$conversation` belongs to the account the call acts for: the account of the current conversation, or
     * the signed-in account of an MCP client. A search answers from the acting account's conversations only
     * ({@see findRecallCandidates()}, {@see SemanticSearchService::searchAcrossConversations()}); a read by id keeps
     * the same boundary, also for a role whose read rights cover every account's rows.
     */
    public function isConversationOfActingAccount(AIConversation $conversation, ?AIConversation $currentConversation): bool
    {
        $actingAccountId = $currentConversation !== null && isset($currentConversation->accountId)
            ? (int)$currentConversation->accountId
            : (int)(AuthService::instance()->getAccount()?->id ?? 0);
        return $actingAccountId > 0 && isset($conversation->accountId) && (int)$conversation->accountId === $actingAccountId;
    }

    /**
     * HOST HOOK: the agent spaces whose conversations of OTHER accounts `$account` searches and reads (its own
     * conversations are always in scope). Default: none — the search answers from the account's own conversations.
     * A host whose AgentSpace read rights say who reads a space returns {@see findAgentSpaceIdsReadableUnderTheRights()}.
     * Every space returned widens the audience of its conversations: answer {@see isConversationReadByOthers()} true
     * for a conversation of a space other accounts search.
     *
     * @return int[]
     */
    public function findSearchableAgentSpaceIds(Account $account): array
    {
        return [];
    }

    /**
     * The ids of every agent space the authenticated account reads under the AgentSpace read rights
     * ({@see \DDD\Domain\AI\Repo\DB\AgentSpaces\DBAgentSpace::applyReadRightsQuery()} or the host's same-path
     * repo). Fail closed: none when the authenticated account is not `$account` (a worker or a console run acting for
     * another account), so the rights of one account never widen the search of another, and none while the rights are
     * lifted (a console inspection that drives a turn would otherwise read every space).
     *
     * @return int[]
     */
    public function findAgentSpaceIdsReadableUnderTheRights(Account $account): array
    {
        if (!DBEntity::getApplyRightsRestrictions()) {
            return [];
        }
        $authenticatedAccountId = (int)(AuthService::instance()->getAccount()?->id ?? 0);
        if ($authenticatedAccountId < 1 || $authenticatedAccountId !== (int)($account->id ?? 0)) {
            return [];
        }
        /** @var AgentSpacesService $agentSpacesService */
        $agentSpacesService = DDDService::instance()->getService(AgentSpacesService::class);
        /** @var DBAgentSpace $agentSpaceRepository the host's same-path repo, with the host's read rights */
        $agentSpaceRepository = $agentSpacesService->getEntityRepoClassInstance();
        $alias = $agentSpaceRepository::getBaseModelAlias();
        $queryBuilder = $agentSpaceRepository::createQueryBuilder(true);
        $queryBuilder->select("$alias.id");
        // a scalar query applies no rights by itself
        $agentSpaceRepository::applyReadRightsQuery($queryBuilder);
        return DBAIConversations::normalizePositiveIds($queryBuilder->getQuery()->getSingleColumnResult());
    }

    /**
     * HOST HOOK: how the owner of a conversation of another account is named beside a result (`of: …`), so the model
     * never tells another person's words as the owner's. Default: `account #<id>`. Runs outside the lifted rights: a
     * host that reads a name loads it itself (with the rights it needs). The results mark the label as third-party
     * text (a name a person wrote is screened like the dialogue).
     */
    public function describeOwnerOfConversation(AIConversation $conversation): string
    {
        return 'account #' . (int)($conversation->accountId ?? 0);
    }

    /**
     * HOST HOOK (audience rule): whether people other than its owner read `$conversation` (a shared space). Default:
     * true (fail closed): such a conversation receives text only from conversations of its own space — except for a
     * conversation of a personal anchored space ({@see AgentSpaceAnchorsService::isAnchoredAgentSpaceReadByOthers()}),
     * which its owner alone reads (false).
     */
    public function isConversationReadByOthers(AIConversation $conversation): bool
    {
        $agentSpaceId = $conversation->agentSpaceId ?? null;
        if ($agentSpaceId === null) {
            return true;
        }
        /** @var AgentSpaceAnchorsService $agentSpaceAnchorsService */
        $agentSpaceAnchorsService = DDDService::instance()->getService(AgentSpaceAnchorsService::class);
        return $agentSpaceAnchorsService->isAnchoredAgentSpaceReadByOthers((int)$agentSpaceId) ?? true;
    }

    /**
     * Whether others read `$conversation`: a thread of a shared chat channel (AgentConnections, while enabled) or the
     * host's answer ({@see isConversationReadByOthers()}).
     */
    public function isConversationSharedWithOthers(AIConversation $conversation): bool
    {
        if (isset($conversation->id)) {
            /** @var AgentConnectionsService $agentConnectionsService */
            $agentConnectionsService = DDDService::instance()->getService(AgentConnectionsService::class);
            if ($agentConnectionsService->isSharedChatThread((int)$conversation->id)) {
                return true;
            }
        }
        return $this->isConversationReadByOthers($conversation);
    }

    /**
     * HOST HOOK: how a space is named to the model beside a result. Default: the label of
     * {@see AgentSpacesService::buildAgentSpaceLabelForTheModel()}, `account level` without a space. The label stands
     * outside the marked passages and is never screened: it names the space by id or by a word of the platform, never
     * by a name a person wrote.
     */
    public function describeAgentSpace(?int $agentSpaceId): string
    {
        if ($agentSpaceId === null) {
            return 'account level';
        }
        /** @var AgentSpacesService $agentSpacesService */
        $agentSpacesService = DDDService::instance()->getService(AgentSpacesService::class);
        return $agentSpacesService->buildAgentSpaceLabelForTheModel($agentSpaceId);
    }

    /** Whether text of `$sourceConversation` may be shown in `$targetConversation` (see the class comment) */
    public function mayContentFlowInto(AIConversation $sourceConversation, ?AIConversation $targetConversation): bool
    {
        if ($targetConversation === null || !$this->isConversationSharedWithOthers($targetConversation)) {
            return true;
        }
        $sourceSpaceId = $sourceConversation->agentSpaceId ?? null;
        $targetSpaceId = $targetConversation->agentSpaceId ?? null;
        return $sourceSpaceId !== null && $targetSpaceId !== null && (int)$sourceSpaceId === (int)$targetSpaceId;
    }

    /**
     * Where a read around the message at `$aroundIndex` starts: the earliest of the dialogue messages right before it
     * that the page holds (about a third of the page), the message itself when none is before it.
     */
    protected function findFirstIndexOfReadAround(DBAIConversationMessages $messagesRepository, int $conversationId, int $aroundIndex, int $limit): int
    {
        $messagesBeforeCount = intdiv($limit - 1, 3);
        $messagesBefore = $messagesBeforeCount > 0
            ? ($messagesRepository->findContentMessagesBeforeIndex($conversationId, $aroundIndex, $messagesBeforeCount)?->getElements() ?? [])
            : [];
        $earliestMessageBefore = $messagesBefore !== [] ? end($messagesBefore) : null;
        return $earliestMessageBefore instanceof AIConversationMessage && isset($earliestMessageBefore->indexInConversation)
            ? (int)$earliestMessageBefore->indexInConversation
            : $aroundIndex;
    }

    /** @throws ForbiddenException */
    protected function requireRecallEnabled(?AIConversation $currentConversation): void
    {
        if ($currentConversation !== null && !$currentConversation->isCrossConversationRecallEnabled()) {
            throw new ForbiddenException('Recalling other conversations is switched off for this conversation.');
        }
    }

    /** {@see findSearchableAgentSpaceIds()}, normalised (positive, distinct) */
    protected function findSearchableAgentSpaceIdsOfActingAccount(Account $account): array
    {
        return DBAIConversations::normalizePositiveIds($this->findSearchableAgentSpaceIds($account));
    }

    /**
     * The account the call acts for: the owner of the current conversation, else the signed-in account (an MCP
     * client), as the tool package resolves it.
     */
    protected function findActingAccount(?AIConversation $currentConversation): ?Account
    {
        $actingAccount = ($currentConversation !== null ? ($currentConversation->account ?? null) : null) ?? AuthService::instance()->getAccount();
        return $actingAccount instanceof Account && isset($actingAccount->id) ? $actingAccount : null;
    }

    /**
     * The conversation `$conversationId` of a search: without searchable spaces the readable conversation as before
     * ({@see findReadableConversation()}), with them the conversation in the scope of the search
     * ({@see DBAIConversations::findConversationInSearchScope()}), read with the row rights lifted and, where a space
     * does not authorize the read, with the reader's rights in the query ({@see SemanticSearchService::openReaderRuleOfSearchScope()})
     * — and kept only when `$account` (the acting account, the reader) may see it ({@see SemanticSearchService::findIdsOfConversationsReadableInSearchScope()}:
     * its own, one of a space that authorizes the read, or one its conversation read rights admit).
     *
     * @param int[] $searchableAgentSpaceIds
     */
    protected function findConversationOfSearch(int $conversationId, Account $account, array $searchableAgentSpaceIds): ?AIConversation
    {
        if ($searchableAgentSpaceIds === []) {
            return $this->findReadableConversation($conversationId);
        }
        /** @var DBAIConversations $conversationsRepository */
        $conversationsRepository = AIConversations::getRepoClassInstance();
        /** @var SemanticSearchService $semanticSearchService */
        $semanticSearchService = DDDService::instance()->getService(SemanticSearchService::class);
        $readerRuleOpened = $semanticSearchService->openReaderRuleOfSearchScope($account, $searchableAgentSpaceIds);
        DDDService::instance()->deactivateEntityRightsRestrictions();
        try {
            $conversation = $conversationsRepository->findConversationInSearchScope($conversationId, (int)$account->id, $searchableAgentSpaceIds);
        } finally {
            $semanticSearchService->closeReaderRuleOfSearchScope($readerRuleOpened);
            DDDService::instance()->restoreEntityRightsRestrictionsStateSnapshot();
        }
        if (!$conversation instanceof AIConversation) {
            return null;
        }
        return $this->findIdsOfConversationsTheReaderMaySee([(int)$conversation->id], $account) === [] ? null : $conversation;
    }

    /**
     * {@see findConversationOfSearch()} for several conversations at once: of `$conversationIds` (conversations of
     * hits), those the account may read through the scope of the search — without searchable spaces under the read
     * rights and visible to a customer ({@see findReadableConversation()}), with them in the scope of the search
     * (row rights lifted, the reader's rule open, {@see DBAIConversations::findConversationsInSearchScope()}) and checked
     * by {@see findIdsOfConversationsTheReaderMaySee()} — in one read and one check instead of one each per
     * conversation. A host that overrides {@see findConversationOfSearch()} or {@see findReadableConversation()} keeps
     * its override: the conversations are then read through it, one by one. Unordered.
     *
     * @param int[] $conversationIds
     * @param int[] $searchableAgentSpaceIds
     */
    protected function findConversationsOfSearchAmong(array $conversationIds, Account $account, array $searchableAgentSpaceIds): AIConversations
    {
        $conversations = AIConversations::newInstance();
        $conversationIds = DBAIConversations::normalizePositiveIds($conversationIds);
        if ($conversationIds === []) {
            return $conversations;
        }
        if ($this->isOverriddenByASubclass('findConversationOfSearch') || $this->isOverriddenByASubclass('findReadableConversation')) {
            foreach ($conversationIds as $conversationId) {
                $conversation = $this->findConversationOfSearch($conversationId, $account, $searchableAgentSpaceIds);
                if ($conversation instanceof AIConversation) {
                    $conversations->add($conversation);
                }
            }
            return $conversations;
        }
        /** @var DBAIConversations $conversationsRepository */
        $conversationsRepository = AIConversations::getRepoClassInstance();
        if ($searchableAgentSpaceIds === []) {
            return $this->withoutConversationsHiddenFromCustomer($conversationsRepository->findConversationsByIds($conversationIds));
        }
        /** @var SemanticSearchService $semanticSearchService */
        $semanticSearchService = DDDService::instance()->getService(SemanticSearchService::class);
        $readerRuleOpened = $semanticSearchService->openReaderRuleOfSearchScope($account, $searchableAgentSpaceIds);
        DDDService::instance()->deactivateEntityRightsRestrictions();
        try {
            $conversationsInScope = $conversationsRepository->findConversationsInSearchScope($conversationIds, (int)$account->id, $searchableAgentSpaceIds);
        } finally {
            $semanticSearchService->closeReaderRuleOfSearchScope($readerRuleOpened);
            DDDService::instance()->restoreEntityRightsRestrictionsStateSnapshot();
        }
        $conversationIdsInScope = [];
        foreach ($conversationsInScope->getElements() as $conversationInScope) {
            $conversationIdsInScope[] = (int)$conversationInScope->id;
        }
        $readableConversationIds = array_flip($this->findIdsOfConversationsTheReaderMaySee($conversationIdsInScope, $account));
        foreach ($conversationsInScope->getElements() as $conversationInScope) {
            if (isset($readableConversationIds[(int)$conversationInScope->id])) {
                $conversations->add($conversationInScope);
            }
        }
        return $conversations;
    }

    /**
     * Of `$conversations`, those a customer sees, as {@see AIConversationsService::findVisibleToCustomer()} decides per
     * conversation: not deleted by the owner, no customer-hidden purpose, no root of a customer-hidden purpose (one
     * lookup for all roots).
     */
    protected function withoutConversationsHiddenFromCustomer(AIConversations $conversations): AIConversations
    {
        $visibleConversations = AIConversations::newInstance();
        $rootConversationIds = [];
        foreach ($conversations->getElements() as $conversation) {
            $rootConversationId = (int)($conversation->rootConversationId ?? 0);
            if ($rootConversationId > 0 && $rootConversationId !== (int)($conversation->id ?? 0)) {
                $rootConversationIds[] = $rootConversationId;
            }
        }
        /** @var AIConversationsService $aIConversationsService */
        $aIConversationsService = DDDService::instance()->getService(AIConversationsService::class);
        $hiddenRootConversationIds = array_flip($rootConversationIds === [] ? [] : $aIConversationsService->findCustomerHiddenConversationIds($rootConversationIds));
        foreach ($conversations->getElements() as $conversation) {
            if ($conversation->isDeletedByOwner()) {
                continue;
            }
            // an application's conversation class that decides hiding itself is asked, as the read per conversation did
            if ((new ReflectionMethod($conversation, 'isHiddenFromCustomer'))->getDeclaringClass()->getName() !== AIConversation::class) {
                if ($conversation->isHiddenFromCustomer()) {
                    continue;
                }
                $visibleConversations->add($conversation);
                continue;
            }
            $rootConversationId = (int)($conversation->rootConversationId ?? 0);
            if (AIConversationPurpose::isCustomerHiddenPurposeName($conversation->purposeName ?? null)
                || ($rootConversationId > 0 && $rootConversationId !== (int)($conversation->id ?? 0) && isset($hiddenRootConversationIds[$rootConversationId]))
            ) {
                continue;
            }
            $visibleConversations->add($conversation);
        }
        return $visibleConversations;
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
     * Of `$conversationIds` found in the scope of a search, those `$readerAccount` may see
     * ({@see SemanticSearchService::findIdsOfConversationsReadableInSearchScope()}).
     *
     * @param int[] $conversationIds
     * @return int[]
     */
    protected function findIdsOfConversationsTheReaderMaySee(array $conversationIds, ?Account $readerAccount): array
    {
        /** @var SemanticSearchService $semanticSearchService */
        $semanticSearchService = DDDService::instance()->getService(SemanticSearchService::class);
        return $semanticSearchService->findIdsOfConversationsReadableInSearchScope($conversationIds, $readerAccount);
    }

    /**
     * The candidates of a search ({@see findRecallCandidates()}); with searchable spaces the account's conversations
     * and those of the spaces, read with the row rights lifted (the scope condition is part of the query). Where a
     * space does not authorize the read, the reader's rights are part of that query too
     * ({@see SemanticSearchService::openReaderRuleOfSearchScope()}), so a conversation `$account` (the acting account,
     * the reader) may not see never takes a candidate slot. The candidates are then checked once more
     * ({@see SemanticSearchService::findIdsOfConversationsReadableInSearchScope()}). The query reads
     * {@see RECALL_CANDIDATES_OVERFETCH_FACTOR} times `$limit` (kept for a host's override of the candidate query that
     * does not apply the scope condition of the module: what the second check drops leaves room for others); the
     * answer keeps at most `$limit`, newest activity first.
     *
     * @param string[] $words
     * @param int[] $searchableAgentSpaceIds
     */
    protected function findRecallCandidatesInScope(
        Account $account,
        array $words,
        ?int $agentSpaceId,
        ?DateTime $from,
        ?DateTime $to,
        int $limit,
        array $searchableAgentSpaceIds
    ): ?AIConversations {
        if ($searchableAgentSpaceIds === []) {
            return $this->findRecallCandidates($account, $words, $agentSpaceId, $from, $to, $limit);
        }
        /** @var DBAIConversations $conversationsRepository */
        $conversationsRepository = AIConversations::getRepoClassInstance();
        /** @var SemanticSearchService $semanticSearchService */
        $semanticSearchService = DDDService::instance()->getService(SemanticSearchService::class);
        $readerRuleOpened = $semanticSearchService->openReaderRuleOfSearchScope($account, $searchableAgentSpaceIds);
        DDDService::instance()->deactivateEntityRightsRestrictions();
        try {
            $candidateConversations = $conversationsRepository->findRecallCandidatesOfAccount(
                (int)$account->id,
                $words,
                $agentSpaceId,
                $from,
                $to,
                $limit * static::RECALL_CANDIDATES_OVERFETCH_FACTOR,
                $searchableAgentSpaceIds
            );
        } finally {
            $semanticSearchService->closeReaderRuleOfSearchScope($readerRuleOpened);
            DDDService::instance()->restoreEntityRightsRestrictionsStateSnapshot();
        }
        if ($candidateConversations === null) {
            return null;
        }
        $conversationIds = [];
        foreach ($candidateConversations->getElements() as $candidateConversation) {
            $conversationIds[] = (int)$candidateConversation->id;
        }
        $readableConversationIds = array_flip($this->findIdsOfConversationsTheReaderMaySee($conversationIds, $account));
        $readableCandidateConversations = AIConversations::newInstance();
        foreach ($candidateConversations->getElements() as $candidateConversation) {
            if ($readableCandidateConversations->count() >= $limit) {
                break;
            }
            if (isset($readableConversationIds[(int)$candidateConversation->id])) {
                $readableCandidateConversations->add($candidateConversation);
            }
        }
        return $readableCandidateConversations;
    }

    /** Names the owner on `$row` when `$conversation` is not `$actingAccount`'s ({@see describeOwnerOfConversation()}) */
    protected function applyOwnerOfConversation(AgentConversationRecallRow $row, AIConversation $conversation, Account $actingAccount): void
    {
        $ownerAccountId = (int)($conversation->accountId ?? 0);
        if ($ownerAccountId > 0 && $ownerAccountId !== (int)$actingAccount->id) {
            $row->owner = $this->describeOwnerOfConversation($conversation);
        }
    }

    /**
     * The position of message `$messageId` without the read rights (two numbers, no text); the caller checks the
     * conversation against the scope of the search before it reads anything.
     */
    protected function findPositionOfMessageIgnoringRights(int $messageId): ?AIConversationMessagePosition
    {
        /** @var DBAIConversationMessages $messagesRepository */
        $messagesRepository = AIConversationMessages::getRepoClassInstance();
        return $messagesRepository->findPositionOfMessageIgnoringRights($messageId);
    }

    /** The conversation under the read rights and customer visibility, else null */
    protected function findReadableConversation(int $conversationId): ?AIConversation
    {
        /** @var AIConversationsService $aIConversationsService */
        $aIConversationsService = DDDService::instance()->getService(AIConversationsService::class);
        try {
            return $aIConversationsService->findVisibleToCustomer($conversationId);
        } catch (NotFoundException) {
            return null;
        }
    }

    /** The message `$messageId` under the read rights of the message table; null when it cannot be read */
    protected function findMessageToReadAround(int $messageId): ?AIConversationMessage
    {
        /** @var AIConversationMessagesService $aIConversationMessagesService */
        $aIConversationMessagesService = DDDService::instance()->getService(AIConversationMessagesService::class);
        try {
            $message = $aIConversationMessagesService->find($messageId);
        } catch (NotFoundException) {
            return null;
        }
        return $message instanceof AIConversationMessage ? $message : null;
    }

    /**
     * The conversation the call runs in or the root of its tree, under the read rights alone: also a conversation the
     * customer does not see (an eval run, a system conversation) reads its own dialogue. Null when it cannot be read.
     */
    protected function findOwnConversation(int $conversationId): ?AIConversation
    {
        /** @var AIConversationsService $aIConversationsService */
        $aIConversationsService = DDDService::instance()->getService(AIConversationsService::class);
        try {
            $conversation = $aIConversationsService->find($conversationId);
        } catch (NotFoundException) {
            return null;
        }
        return $conversation instanceof AIConversation ? $conversation : null;
    }

    /**
     * @param string[] $words
     */
    protected function findRecallCandidates(Account $account, array $words, ?int $agentSpaceId, ?DateTime $from, ?DateTime $to, int $limit): ?AIConversations
    {
        /** @var DBAIConversations $conversationsRepository */
        $conversationsRepository = AIConversations::getRepoClassInstance();
        return $conversationsRepository->findRecallCandidatesOfAccount((int)$account->id, $words, $agentSpaceId, $from, $to, $limit);
    }

    /**
     * The lower-case words of a query worth a title match (at least 2 characters), at most 8.
     *
     * @return string[]
     */
    protected function splitIntoWords(string $query): array
    {
        $words = [];
        foreach (preg_split('/[^\p{L}\p{N}]+/u', mb_strtolower($query)) ?: [] as $word) {
            if (mb_strlen($word) >= 2 && !in_array($word, $words, true)) {
                $words[] = $word;
            }
        }
        return array_slice($words, 0, 8);
    }

    protected function isMomentInWindow(?DateTime $moment, ?DateTime $from, ?DateTime $to): bool
    {
        if ($moment === null) {
            return $from === null && $to === null;
        }
        return ($from === null || $moment >= $from) && ($to === null || $moment <= $to);
    }

    /**
     * @param SemanticSearchHit[] $hits
     */
    protected function buildRow(AIConversation $conversation, array $hits): AgentConversationRecallRow
    {
        $row = new AgentConversationRecallRow();
        $row->conversationId = (int)$conversation->id;
        $summary = $conversation->getSummaryWithoutGenerating();
        $row->title = isset($summary->title) ? $summary->title : null;
        $row->summary = isset($summary->text) ? $summary->text : null;
        $row->agentSpaceId = isset($conversation->agentSpaceId) ? (int)$conversation->agentSpaceId : null;
        $row->agentSpace = $this->describeAgentSpace($row->agentSpaceId);
        $row->created = $conversation->getCreatedTime();
        $row->updated = $conversation->getModifiedTime();
        $row->hits->add(...$hits);
        return $row;
    }

    protected function buildRecallMessage(AIConversationMessage $message): AgentConversationRecallMessage
    {
        $recallMessage = new AgentConversationRecallMessage();
        $recallMessage->indexInConversation = (int)($message->indexInConversation ?? 0);
        $recallMessage->role = (string)($message->role ?? '');
        $recallMessage->created = $message->getCreatedTime();
        $text = AIConversationMessage::toSearchableText((string)($message->message ?? ''));
        if (mb_strlen($text) > static::MAX_READ_MESSAGE_CHARS) {
            $text = mb_substr($text, 0, static::MAX_READ_MESSAGE_CHARS) . ' …';
        }
        $recallMessage->text = $text;
        return $recallMessage;
    }
}
