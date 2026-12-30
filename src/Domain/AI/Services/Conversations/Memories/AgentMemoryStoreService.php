<?php

declare(strict_types=1);

namespace DDD\Domain\AI\Services\Conversations\Memories;

use DDD\Domain\AI\Services\Conversations\Privacy\AIConversationContentCodecService;
use DDD\Domain\AI\Entities\Conversations\AIConversation;
use DDD\Domain\AI\Entities\Conversations\Memories\AgentEmbeddingRepairTarget;
use DDD\Domain\AI\Entities\Conversations\Memories\AgentEmbeddingRepairTargets;
use DDD\Domain\AI\Entities\Conversations\Memories\AgentMemories;
use DDD\Domain\AI\Entities\Conversations\Memories\AgentMemoriesTruncationUndoResult;
use DDD\Domain\AI\Entities\Conversations\Memories\AgentMemory;
use DDD\Domain\AI\Entities\Texts\Embeddings\TextEmbedding;
use DDD\Domain\AI\Exceptions\Texts\Embeddings\TextEmbeddingNotGeneratedException;
use DDD\Domain\AI\MessageHandlers\AgentMemoryCurateMessage;
use DDD\Domain\AI\Repo\DB\Conversations\Memories\DBAgentMemories;
use DDD\Domain\AI\Repo\DB\Conversations\Memories\DBAgentMemory;
use DDD\Domain\AI\Repo\DB\Conversations\Memories\DBAgentMemoryModel;
use DDD\Domain\AI\Services\Texts\Embeddings\AITextEmbeddingsService;
use DDD\Domain\Base\Repo\DB\Doctrine\DoctrineEntityRegistry;
use DDD\Domain\Base\Repo\DB\Doctrine\EntityManagerFactory;
use DDD\Domain\Base\Services\EntitiesService;
use DDD\Domain\Common\Entities\MathEntities\Vector;
use DDD\Infrastructure\Base\DateTime\DateTime;
use DDD\Infrastructure\Exceptions\BadRequestException;
use DDD\Infrastructure\Exceptions\InternalErrorException;
use DDD\Infrastructure\Services\DDDService;
use DDD\Domain\AI\Exceptions\Conversations\AIConversationContentLockedException;
use DDD\Domain\AI\Services\Conversations\AIConversationMessagesService;
use DDD\Domain\AI\Services\Conversations\AIConversationTransactionsService;
use Doctrine\DBAL\ArrayParameterType;
use Doctrine\DBAL\Connection;
use Doctrine\DBAL\Exception\UniqueConstraintViolationException;
use Psr\Cache\InvalidArgumentException;
use ReflectionException;
use Throwable;

/**
 * THE memory port of the agent: every read and write of the durable memory (the owner's standing directives, curated
 * facts and solutions) goes through this store — the core's questions ({@see AgentMemoriesService}, while
 * `AI.agentMemory.enabled` is on), the memory tools ({@see \DDD\Presentation\Mcp\Client\Agents\AgentMemoryMCPPackage}),
 * the curation after a turn ({@see AgentMemoryCurationService}), the embedding repair and the evaluation purge. Nothing
 * outside the store, its repositories and its entities names the package's memory table or one of its columns.
 *
 * The default answers from the package's table (`AgentMemories`, or the name the application maps it to in
 * `Base.Repo.database.tableNames`: every raw statement takes the name from the model): reads by scope (an account
 * plus an optional space; a space's memories are shared by everyone who may use the space, the row's `accountId` only
 * says who stated it and may be empty), the similarity search, the write (cut, hash, embed, store) and the bitemporal
 * closing of a row.
 *
 * A host that keeps memories in rows of its own puts a same-path subclass of this service under its root namespace
 * and answers the port's methods from its rows; {@see AgentMemory} is the carrier it fills (its `id` is the host row's
 * id, `accountId` / `agentSpaceId` the scope, `memoryType`, `content`, `validFrom` / `validTo` the validity), and the
 * scope arguments stay `(int $accountId, ?int $agentSpaceId)`, an empty space meaning account level. The port:
 * {@see findCurrentMemoriesForScope()}, {@see findCurrentDirectivesForScope()}, {@see findSimilarMemories()},
 * {@see findCurrentDuplicateOfContent()}, {@see persistMemory()}, {@see embedMemory()}, {@see closeValidityWindow()},
 * {@see invalidateMemory()}, {@see undoMemoriesOfTruncatedMessages()}, `find()`, {@see getEmbeddingRepairTargets()} and {@see getColumnsNotPurgedByEvalPurge()};
 * {@see curateConversationAfterTurn()} and {@see isConversationCuratable()} decide the curation and stay as they are
 * unless the host curates differently. The host switches memory on (`AI.agentMemory.enabled`) without creating the
 * package's table.
 *
 * @method AgentMemory|null find(int|string|null $entityId, bool $useEntityRegistrCache = true)
 * @method AgentMemories findAll(?int $offset = null, $limit = null, bool $useEntityRegistrCache = true)
 * @method DBAgentMemory getEntityRepoClassInstance()
 * @method DBAgentMemories getEntitySetRepoClassInstance()
 */
class AgentMemoryStoreService extends EntitiesService
{
    public const string DEFAULT_ENTITY_CLASS = AgentMemory::class;

    /** @var int The newest current rows a search without an embedding reads (per kind: open, of private conversations) */
    public const int PRIVATE_SEARCH_CANDIDATE_ROWS = 500;

    /** @var int How many ids one statement of {@see undoMemoriesOfTruncatedMessages()} names at most */
    protected const int TRUNCATION_UNDO_IDS_PER_STATEMENT = 1000;

    /** @var string The savepoint a reopened memory is written under */
    protected const string TRUNCATION_UNDO_SAVEPOINT = 'ddd_agents_memory_reopen';

    /** @var int The shortest word the search without an embedding compares */
    public const int MIN_SEARCH_WORD_CHARS = 3;

    /**
     * The current memories of the scope, newest first: every memory of the scope (also those stated in a private
     * conversation, decoded under the rights; the application's own read). What a conversation reads:
     * {@see findCurrentMemoriesReadByConversation()}.
     *
     * @param int $accountId
     * @param int|null $agentSpaceId Empty = the account-level memories only
     * @param string|null $memoryType
     * @param int|null $limit
     * @return AgentMemories
     * @throws BadRequestException
     * @throws InternalErrorException
     * @throws InvalidArgumentException
     * @throws ReflectionException
     */
    public function findCurrentMemoriesForScope(
        int $accountId,
        ?int $agentSpaceId = null,
        ?string $memoryType = null,
        ?int $limit = null
    ): AgentMemories {
        return $this->getEntitySetRepoClassInstance()->findCurrentMemoriesForScope($accountId, $agentSpaceId, $memoryType, $limit)
            ?? AgentMemories::newInstance();
    }

    /**
     * The current memories of the scope that `$readingConversation` may read, newest first: an open conversation never
     * reads a memory stated in a private conversation; a private conversation reads, besides the open memories of the
     * scope, the memories of the private conversations of its own space (decoded; a row read empty while its
     * conversation is locked is left out; none while the reader itself is locked).
     *
     * Without an application codec and for an open reader this is {@see findCurrentMemoriesForScope()} (no memory can be
     * private; a host store that overrides that method keeps answering).
     *
     * @param AIConversation $readingConversation
     * @param int $accountId
     * @param int|null $agentSpaceId
     * @param string|null $memoryType
     * @param int|null $limit
     * @return AgentMemories
     * @throws BadRequestException
     * @throws InternalErrorException
     * @throws InvalidArgumentException
     * @throws ReflectionException
     */
    public function findCurrentMemoriesReadByConversation(
        AIConversation $readingConversation,
        int $accountId,
        ?int $agentSpaceId = null,
        ?string $memoryType = null,
        ?int $limit = null
    ): AgentMemories {
        $isReaderPrivate = $this->isConversationContentPrivate($readingConversation);
        if (!$isReaderPrivate && !$this->getAIConversationContentCodecService()->isPrivateContentInUse()) {
            return $this->findCurrentMemoriesForScope($accountId, $agentSpaceId, $memoryType, $limit);
        }
        $openMemories = $this->getEntitySetRepoClassInstance()->findCurrentMemoriesForScope($accountId, $agentSpaceId, $memoryType, $limit, true, false)
            ?? AgentMemories::newInstance();
        if (!$isReaderPrivate) {
            return $openMemories;
        }
        $privateMemories = $this->findReadableMemoriesOfPrivateConversationsForReader($readingConversation, $agentSpaceId, $memoryType);
        return $this->mergeMemoriesNewestFirst($openMemories, $privateMemories, $limit);
    }

    /**
     * The current directives of the scope, newest first, at most {@see AgentMemories::MAX_DIRECTIVES_IN_CONTEXT} (the
     * number the model input takes).
     *
     * @param int $accountId
     * @param int|null $agentSpaceId
     * @return AgentMemories
     * @throws BadRequestException
     * @throws InternalErrorException
     * @throws InvalidArgumentException
     * @throws ReflectionException
     */
    public function findCurrentDirectivesForScope(int $accountId, ?int $agentSpaceId = null): AgentMemories
    {
        return $this->findCurrentMemoriesForScope(
            $accountId,
            $agentSpaceId,
            AgentMemory::MEMORY_TYPE_DIRECTIVE,
            AgentMemories::MAX_DIRECTIVES_IN_CONTEXT
        );
    }

    /**
     * The current directives `$readingConversation` reads ({@see findCurrentMemoriesReadByConversation()}), at most
     * {@see AgentMemories::MAX_DIRECTIVES_IN_CONTEXT}; without an application codec and for an open reader
     * {@see findCurrentDirectivesForScope()}.
     *
     * @param AIConversation $readingConversation
     * @param int $accountId
     * @param int|null $agentSpaceId
     * @return AgentMemories
     * @throws BadRequestException
     * @throws InternalErrorException
     * @throws InvalidArgumentException
     * @throws ReflectionException
     */
    public function findCurrentDirectivesReadByConversation(AIConversation $readingConversation, int $accountId, ?int $agentSpaceId = null): AgentMemories
    {
        if (!$this->isConversationContentPrivate($readingConversation) && !$this->getAIConversationContentCodecService()->isPrivateContentInUse()) {
            return $this->findCurrentDirectivesForScope($accountId, $agentSpaceId);
        }
        return $this->findCurrentMemoriesReadByConversation(
            $readingConversation,
            $accountId,
            $agentSpaceId,
            AgentMemory::MEMORY_TYPE_DIRECTIVE,
            AgentMemories::MAX_DIRECTIVES_IN_CONTEXT
        );
    }

    /**
     * The current memories of the scope most similar to `$searchText`. With an embedding provider: the nearest by
     * cosine distance. Without one (the provider throws): the memories whose content contains the text, newest first.
     * Both leave out the memories stated in a private conversation.
     *
     * @param string $searchText
     * @param int $accountId
     * @param int|null $agentSpaceId
     * @param int $limit
     * @param string|null $memoryType
     * @return AgentMemories
     * @throws BadRequestException
     * @throws InternalErrorException
     * @throws InvalidArgumentException
     * @throws ReflectionException
     */
    public function findSimilarMemories(
        string $searchText,
        int $accountId,
        ?int $agentSpaceId = null,
        int $limit = 10,
        ?string $memoryType = null
    ): AgentMemories {
        $queryEmbedding = $this->generateQueryEmbedding($searchText, $accountId);
        if ($queryEmbedding === null) {
            return $this->getEntitySetRepoClassInstance()->findContainingText($searchText, $accountId, $agentSpaceId, $limit, $memoryType)
                ?? AgentMemories::newInstance();
        }
        return $this->getEntitySetRepoClassInstance()->findNearestByEmbedding($queryEmbedding, $accountId, $agentSpaceId, $limit, $memoryType)
            ?? AgentMemories::newInstance();
    }

    /**
     * The memories most similar to `$searchText` that `$readingConversation` may read. An open reader:
     * {@see findSimilarMemories()} (which leaves out the memories of private conversations). A private reader: the search
     * text is never embedded — the memories it reads ({@see findCurrentMemoriesReadByConversation()}, the newest
     * {@see PRIVATE_SEARCH_CANDIDATE_ROWS} of each kind) are ranked by their shared words
     * ({@see rankMemoriesBySharedWords()}).
     *
     * @param AIConversation $readingConversation
     * @param string $searchText
     * @param int $accountId
     * @param int|null $agentSpaceId
     * @param int $limit
     * @param string|null $memoryType
     * @return AgentMemories
     * @throws BadRequestException
     * @throws InternalErrorException
     * @throws InvalidArgumentException
     * @throws ReflectionException
     */
    public function findSimilarMemoriesReadByConversation(
        AIConversation $readingConversation,
        string $searchText,
        int $accountId,
        ?int $agentSpaceId = null,
        int $limit = 10,
        ?string $memoryType = null
    ): AgentMemories {
        if (!$this->isConversationContentPrivate($readingConversation)) {
            return $this->findSimilarMemories($searchText, $accountId, $agentSpaceId, $limit, $memoryType);
        }
        return $this->rankMemoriesBySharedWords(
            $searchText,
            $this->findCurrentMemoriesReadByConversation($readingConversation, $accountId, $agentSpaceId, $memoryType, static::PRIVATE_SEARCH_CANDIDATE_ROWS),
            $limit
        );
    }

    /**
     * The memories of the private conversations of space `$agentSpaceId` most similar to `$searchText`, without an
     * embedding: the newest {@see PRIVATE_SEARCH_CANDIDATE_ROWS} current rows (decoded; a row read empty while its
     * conversation is locked is left out), ranked by their shared words. The neighbours the curation of a private
     * conversation reconciles against: only the private memories of the same space.
     *
     * @param string $searchText
     * @param int $agentSpaceId
     * @param int $limit
     * @param string|null $memoryType
     * @return AgentMemories
     * @throws BadRequestException
     * @throws InternalErrorException
     * @throws InvalidArgumentException
     * @throws ReflectionException
     */
    public function findSimilarMemoriesOfPrivateConversationsOfAgentSpace(
        string $searchText,
        int $agentSpaceId,
        int $limit = 10,
        ?string $memoryType = null
    ): AgentMemories {
        return $this->rankMemoriesBySharedWords(
            $searchText,
            $this->findCurrentMemoriesOfPrivateConversationsOfAgentSpace($agentSpaceId, $memoryType),
            $limit
        );
    }

    /**
     * The current memories of the private conversations of space `$agentSpaceId`, newest first, at most
     * {@see PRIVATE_SEARCH_CANDIDATE_ROWS}, decoded; a row read empty (its conversation is locked) is left out.
     *
     * @param int $agentSpaceId
     * @param string|null $memoryType
     * @return AgentMemories
     * @throws BadRequestException
     * @throws InternalErrorException
     * @throws InvalidArgumentException
     * @throws ReflectionException
     */
    public function findCurrentMemoriesOfPrivateConversationsOfAgentSpace(int $agentSpaceId, ?string $memoryType = null): AgentMemories
    {
        $readableMemories = AgentMemories::newInstance();
        $storedMemories = $this->getEntitySetRepoClassInstance()->findCurrentMemoriesOfPrivateConversationsOfAgentSpace(
            $agentSpaceId,
            $memoryType,
            static::PRIVATE_SEARCH_CANDIDATE_ROWS
        );
        foreach (($storedMemories?->getElements() ?? []) as $storedMemory) {
            $storedContent = (string)($storedMemory->content ?? '');
            if (trim($storedContent) === '' || AIConversationContentCodecService::isEncodedText($storedContent)) {
                continue;
            }
            $readableMemories->add($storedMemory);
        }
        return $readableMemories;
    }

    /**
     * The current memory of exactly this scope that holds the same content (after normalization), or null. With a space
     * it is the space's memory whoever stated it; without one the account-level memory of `$accountId`.
     *
     * @param int $accountId
     * @param int|null $agentSpaceId
     * @param string $content
     * @return AgentMemory|null
     * @throws BadRequestException
     * @throws InternalErrorException
     * @throws InvalidArgumentException
     * @throws ReflectionException
     */
    public function findCurrentDuplicateOfContent(int $accountId, ?int $agentSpaceId, string $content): ?AgentMemory
    {
        return $this->getEntitySetRepoClassInstance()->findCurrentMemoryByContentHash(
            $accountId,
            $agentSpaceId,
            AgentMemory::hashForContent($content)
        );
    }

    /**
     * {@see findCurrentDuplicateOfContent()} for a memory stated in `$sourceConversation`. For a private conversation
     * the lookup is by the keyed hash of the space ({@see calculatePrivateMemoryContentHash()}): its memories belong to
     * its space, so another private conversation of the space finds the same fact. A private conversation without a
     * space keeps no memory: null.
     *
     * @param AIConversation $sourceConversation
     * @param int $accountId
     * @param int|null $agentSpaceId
     * @param string $content
     * @return AgentMemory|null
     * @throws BadRequestException
     * @throws InternalErrorException
     * @throws InvalidArgumentException
     * @throws ReflectionException
     */
    public function findCurrentDuplicateOfContentFromConversation(
        AIConversation $sourceConversation,
        int $accountId,
        ?int $agentSpaceId,
        string $content
    ): ?AgentMemory {
        if (!$this->isConversationContentPrivate($sourceConversation)) {
            return $this->findCurrentDuplicateOfContent($accountId, $agentSpaceId, $content);
        }
        if ($agentSpaceId === null) {
            return null;
        }
        return $this->getEntitySetRepoClassInstance()->findCurrentMemoryByContentHash(
            $accountId,
            $agentSpaceId,
            $this->calculatePrivateMemoryContentHash($agentSpaceId, $content)
        );
    }

    /**
     * Stores a memory: cuts the content, stamps the scope key and the content hash, embeds the content and writes the
     * row — a new memory with a strict insert, an edit (a memory with an id) as an update.
     *
     * A new memory whose scope already holds the same content as a current row (the unique dedup key: two members of a
     * space stating the same sentence at once, or a duplicate the caller's lookup could not see) is not stored a second
     * time: the current row is returned instead, so the caller confirms the memory that exists.
     *
     * A memory whose source message belongs to a private conversation (an edit of such a memory) is stored as
     * {@see persistMemoryFromConversation()} stores one.
     *
     * @param AgentMemory $agentMemory
     * @return AgentMemory
     * @throws AIConversationContentLockedException
     * @throws BadRequestException
     * @throws InternalErrorException
     * @throws InvalidArgumentException
     * @throws ReflectionException
     */
    public function persistMemory(AgentMemory $agentMemory): AgentMemory
    {
        return $this->persistMemoryOfSourceConversation($agentMemory, null);
    }

    /**
     * Stores a memory stated in `$sourceConversation` ({@see persistMemory()}). A memory of a private conversation is
     * never embedded (the zero vector: no text reaches an embedding provider), gets the keyed hash of its space
     * ({@see calculatePrivateMemoryContentHash()}) and must belong to that space; its content and subject are encoded
     * by the repository for the conversation of its source message. It is refused when its source message is no stored
     * message of that conversation (it could not be encoded), when it has no space, and while the conversation is
     * locked ({@see AIConversationContentLockedException}). An open conversation: {@see persistMemory()}.
     *
     * @param AgentMemory $agentMemory
     * @param AIConversation $sourceConversation
     * @return AgentMemory
     * @throws AIConversationContentLockedException
     * @throws BadRequestException
     * @throws InternalErrorException
     * @throws InvalidArgumentException
     * @throws ReflectionException
     */
    public function persistMemoryFromConversation(AgentMemory $agentMemory, AIConversation $sourceConversation): AgentMemory
    {
        if (!$this->isConversationContentPrivate($sourceConversation)) {
            return $this->persistMemory($agentMemory);
        }
        return $this->persistMemoryOfSourceConversation($agentMemory, $sourceConversation);
    }

    /**
     * The write of {@see persistMemory()} and {@see persistMemoryFromConversation()}.
     *
     * @throws AIConversationContentLockedException
     * @throws BadRequestException
     * @throws InternalErrorException
     * @throws InvalidArgumentException
     * @throws ReflectionException
     */
    protected function persistMemoryOfSourceConversation(AgentMemory $agentMemory, ?AIConversation $sourceConversation): AgentMemory
    {
        $agentMemory->prepareForPersistence();
        if (!isset($agentMemory->validFrom)) {
            $agentMemory->validFrom = new DateTime('now');
        }
        $privateSourceConversationId = $this->findPrivateSourceConversationIdOfMemory($agentMemory, $sourceConversation);
        if ($privateSourceConversationId !== null) {
            $this->prepareMemoryOfPrivateConversationForPersistence($agentMemory, $privateSourceConversationId);
        } else {
            $this->embedMemory($agentMemory);
        }
        if (!isset($agentMemory->id)) {
            // the stored duplicate under the key of the unique index, read before the insert: a lookup that missed it
            // (another hash, a read restricted by rights) never ends in a key violation, which leaves a surrounding
            // transaction only able to roll back
            $currentDuplicate = $this->findCurrentDuplicateOfScopeKeyIgnoringRights($agentMemory);
            if ($currentDuplicate !== null) {
                return $currentDuplicate;
            }
        }
        try {
            $storedMemory = isset($agentMemory->id) ? $this->update($agentMemory, 0) : $this->insert($agentMemory, 0);
            return $storedMemory instanceof AgentMemory ? $storedMemory : $agentMemory;
        } catch (UniqueConstraintViolationException $uniqueConstraintViolation) {
            if (isset($agentMemory->id)) {
                // an edit whose new content another current memory of the scope already holds
                throw $uniqueConstraintViolation;
            }
            $currentDuplicate = $this->findCurrentDuplicateOfScopeKeyIgnoringRights($agentMemory);
            if ($currentDuplicate === null) {
                throw $uniqueConstraintViolation;
            }
            return $currentDuplicate;
        }
    }

    /**
     * The private conversation a memory belongs to, or null for a memory of an open conversation (or of none). A private
     * `$sourceConversation` requires the memory's source message to be a message of it; otherwise the conversation of
     * the stored source message decides (an edit of a memory of a private conversation stays private). Without an
     * application codec nothing is read for an open conversation.
     *
     * @param AgentMemory $agentMemory
     * @param AIConversation|null $sourceConversation
     * @return int|null
     * @throws InternalErrorException a private conversation's memory without a source message of that conversation
     */
    protected function findPrivateSourceConversationIdOfMemory(AgentMemory $agentMemory, ?AIConversation $sourceConversation): ?int
    {
        $aiConversationContentCodecService = $this->getAIConversationContentCodecService();
        $isSourceConversationPrivate = $sourceConversation !== null && $this->isConversationContentPrivate($sourceConversation);
        if (!$isSourceConversationPrivate && !$aiConversationContentCodecService->isPrivateContentInUse()) {
            return null;
        }
        /** @var AIConversationMessagesService $aIConversationMessagesService */
        $aIConversationMessagesService = DDDService::instance()->getService(AIConversationMessagesService::class);
        $storedSourceConversationId = isset($agentMemory->sourceMessageId) && $agentMemory->sourceMessageId
            ? $aIConversationMessagesService->findConversationIdOfStoredRow((int)$agentMemory->sourceMessageId)
            : null;
        if ($isSourceConversationPrivate) {
            if ($storedSourceConversationId === null || $storedSourceConversationId !== (int)$sourceConversation->id) {
                throw new InternalErrorException(
                    'A memory of a private conversation names no stored message of that conversation as its source; it is not stored, '
                    . 'because its content could not be encoded for the conversation (stamp the source message of the conversation).'
                );
            }
            return $storedSourceConversationId;
        }
        if ($storedSourceConversationId !== null && $aiConversationContentCodecService->isConversationContentPrivate($storedSourceConversationId)) {
            return $storedSourceConversationId;
        }
        return null;
    }

    /**
     * A memory of a private conversation before its write: the conversation is unlocked, the memory belongs to a space,
     * the hash is the keyed hash of the space, the embedding the zero vector (nothing is sent to an embedding provider).
     *
     * @param AgentMemory $agentMemory
     * @param int $privateSourceConversationId
     * @return void
     * @throws AIConversationContentLockedException
     * @throws InternalErrorException a memory without a space
     */
    protected function prepareMemoryOfPrivateConversationForPersistence(AgentMemory $agentMemory, int $privateSourceConversationId): void
    {
        $this->getAIConversationContentCodecService()->assertConversationContentUnlocked($privateSourceConversationId);
        if (!$agentMemory->isAgentSpaceBound()) {
            throw new InternalErrorException(
                'A memory of a private conversation belongs to the space of the conversation; a memory without a space is not '
                . 'stored (a private conversation without a space keeps no memory).'
            );
        }
        $agentMemory->contentHash = $this->calculatePrivateMemoryContentHash((int)$agentMemory->agentSpaceId, $agentMemory->content);
        $agentMemory->embedding = TextEmbedding::zeroVectorOfDimension(Vector::DIMENSION_OPENAI_EMBEDDING_SMALL);
    }

    /**
     * The keyed hash of a memory text of a private conversation of space `$agentSpaceId`
     * ({@see AIConversationContentCodecService::calculateMemoryContentKeyHash()} of the normalized text).
     */
    public function calculatePrivateMemoryContentHash(int $agentSpaceId, string $content): string
    {
        $cutContent = mb_strlen($content) > AgentMemory::MAX_CONTENT_CHARS
            ? rtrim(mb_substr($content, 0, AgentMemory::MAX_CONTENT_CHARS)) . '…'
            : $content;
        return $this->getAIConversationContentCodecService()->calculateMemoryContentKeyHash(
            $agentSpaceId,
            AgentMemory::normalizeContentForHash($cutContent)
        );
    }

    /**
     * Whether `$agentMemory` may be handed to `$readingConversation` (a tool result, an edit, a forget): a memory of a
     * private conversation only to a private conversation of the same space; any other memory to every conversation.
     * Without a reading conversation (a call over HTTP): every memory the rights let through.
     *
     * @param AgentMemory $agentMemory
     * @param AIConversation|null $readingConversation
     * @return bool
     */
    public function isMemoryReadableByConversation(AgentMemory $agentMemory, ?AIConversation $readingConversation): bool
    {
        if ($readingConversation === null) {
            return true;
        }
        $aiConversationContentCodecService = $this->getAIConversationContentCodecService();
        $isReaderPrivate = $this->isConversationContentPrivate($readingConversation);
        if (!$isReaderPrivate && !$aiConversationContentCodecService->isPrivateContentInUse()) {
            return true;
        }
        if (!isset($agentMemory->sourceMessageId) || !$agentMemory->sourceMessageId) {
            return true;
        }
        /** @var AIConversationMessagesService $aIConversationMessagesService */
        $aIConversationMessagesService = DDDService::instance()->getService(AIConversationMessagesService::class);
        $sourceConversationId = $aIConversationMessagesService->findConversationIdOfStoredRow((int)$agentMemory->sourceMessageId);
        if ($sourceConversationId === null || !$aiConversationContentCodecService->isConversationContentPrivate($sourceConversationId)) {
            return true;
        }
        $readerAgentSpaceId = $this->findAgentSpaceIdOfConversation($readingConversation);
        return $isReaderPrivate && $readerAgentSpaceId !== null && (int)($agentMemory->agentSpaceId ?? 0) === $readerAgentSpaceId;
    }

    /**
     * The current row that holds the dedup key of `$agentMemory` (its scope key and content hash), read past the rights:
     * the row a new memory collided with. Null without a scope key or when none is current.
     *
     * @param AgentMemory $agentMemory a memory prepared for persistence ({@see AgentMemory::prepareForPersistence()})
     * @return AgentMemory|null
     * @throws BadRequestException
     * @throws InternalErrorException
     * @throws InvalidArgumentException
     * @throws ReflectionException
     */
    protected function findCurrentDuplicateOfScopeKeyIgnoringRights(AgentMemory $agentMemory): ?AgentMemory
    {
        if (!isset($agentMemory->scopeKey, $agentMemory->contentHash)) {
            return null;
        }
        return $this->getEntitySetRepoClassInstance()->findCurrentMemoryByScopeKeyAndContentHashIgnoringRights(
            $agentMemory->scopeKey,
            $agentMemory->contentHash
        );
    }

    /**
     * Sets {@see AgentMemory::$embedding} from the content. Without an embedding the row is stored with the zero vector
     * (the column default for a new row) and stays out of the similarity search until the embedding repair covers it;
     * one warning is logged.
     *
     * @param AgentMemory $agentMemory
     * @return void
     */
    public function embedMemory(AgentMemory $agentMemory): void
    {
        /** @var AITextEmbeddingsService $aITextEmbeddingsService */
        $aITextEmbeddingsService = DDDService::instance()->getService(AITextEmbeddingsService::class);
        try {
            $agentMemory->embedding = $aITextEmbeddingsService->generateEmbeddingForText($agentMemory->content);
        } catch (TextEmbeddingNotGeneratedException $embeddingNotGenerated) {
            if (isset($agentMemory->id)) {
                // an edit of a stored row: the update skips an unset column, so the old content's vector is replaced here
                $agentMemory->embedding = TextEmbedding::zeroVectorOfDimension(Vector::DIMENSION_OPENAI_EMBEDDING_SMALL);
            } else {
                unset($agentMemory->embedding);
            }
            $aITextEmbeddingsService->logEmbeddingFailure(
                $embeddingNotGenerated,
                'memory stored without an embedding (left out of the similarity search until repaired)',
                ['accountId' => $agentMemory->accountId ?? null, 'memoryId' => $agentMemory->id ?? null]
            );
        }
    }

    /**
     * Closes the current row `$targetId` because `$successorId` replaces it: one guarded UPDATE, so a row another
     * writer closed first stays as it is.
     *
     * @param int $targetId
     * @param int $successorId
     * @param DateTime $validTo
     * @param DateTime|null $invalidatedAt
     * @return int The number of rows closed (0 or 1)
     */
    public function closeValidityWindow(int $targetId, int $successorId, DateTime $validTo, ?DateTime $invalidatedAt = null): int
    {
        $tableName = DBAgentMemoryModel::getTableName();
        return (int)EntityManagerFactory::getInstance()->getConnection()->executeStatement(
            "UPDATE `{$tableName}` SET `validTo` = :validTo, `invalidatedAt` = :invalidatedAt, `supersededByMemoryId` = :successorId"
            . ' WHERE `id` = :targetId AND `validTo` IS NULL AND `invalidatedAt` IS NULL',
            [
                'validTo' => $validTo->format('Y-m-d H:i:s'),
                'invalidatedAt' => ($invalidatedAt ?? new DateTime('now'))->format('Y-m-d H:i:s'),
                'successorId' => $successorId,
                'targetId' => $targetId,
            ]
        );
    }

    /**
     * Forgets a memory: closes it now, it stays as history. The row is loaded with read rights first, so only a memory
     * the authenticated account may read can be forgotten.
     *
     * @param int $memoryId
     * @return AgentMemory|null The closed memory, or null when none was found or it was closed already
     * @throws BadRequestException
     * @throws InternalErrorException
     * @throws InvalidArgumentException
     * @throws ReflectionException
     */
    public function invalidateMemory(int $memoryId): ?AgentMemory
    {
        $agentMemory = $this->find($memoryId);
        if (!$agentMemory instanceof AgentMemory || !isset($agentMemory->id) || !$agentMemory->isCurrentlyValid()) {
            return null;
        }
        $now = (new DateTime('now'))->format('Y-m-d H:i:s');
        $tableName = DBAgentMemoryModel::getTableName();
        EntityManagerFactory::getInstance()->getConnection()->executeStatement(
            "UPDATE `{$tableName}` SET `validTo` = :closedAt, `invalidatedAt` = :closedAt"
            . ' WHERE `id` = :id AND `validTo` IS NULL AND `invalidatedAt` IS NULL',
            ['closedAt' => $now, 'id' => (int)$agentMemory->id]
        );
        return $this->find($memoryId, useEntityRegistrCache: false);
    }

    /**
     * Undoes what the memory learned from messages that are truncated now: every current memory whose source message
     * is a truncated message of `$conversation` or of a sub-agent below it is closed (no successor), and the memories
     * it had superseded are current again. NOT part of the truncation
     * ({@see AIConversationMessagesService::truncateFrom()}): a memory of a space is shared by everyone who may use the
     * space, so the host decides, checks the rights of the acting account itself and calls this after the truncation.
     *
     * Along a chain (A superseded by B, B by C) the end decides: B and C from truncated messages → A is current again;
     * only C → B is current again, A stays closed; only B → C is still true, A and B stay closed. A memory closed for
     * another reason stays closed: forgotten, or superseded by a memory that is still current. A memory edited by hand
     * ({@see AgentMemory::SOURCE_USER_MANUAL}) counts as kept, whatever message it was first said in.
     *
     * One current memory per scope and content: when a current one holds the key of a memory to reopen, that one stays
     * and the closed one points at it ({@see AgentMemoriesTruncationUndoResult::$duplicateMemoryIds}). No key violation
     * reaches the caller, whose own transaction (when one is open) stays usable; without one this method runs its own.
     *
     * A second call changes nothing. Works on ids and hashes, never on a text: the memories of a private conversation
     * are undone while it is locked too. Memory switched off, or the package's table absent (a host with a store of
     * its own overrides this method): an empty result.
     *
     * Not undone, because the store does not record it: a memory a truncated message made the agent forget
     * ({@see invalidateMemory()} stores no message), the text before an edit in place, and a memory superseded by one
     * that existed already and was said in a kept message.
     *
     * @param AIConversation $conversation the truncated conversation
     * @return AgentMemoriesTruncationUndoResult
     * @throws \Doctrine\DBAL\Exception
     * @throws Throwable
     */
    public function undoMemoriesOfTruncatedMessages(AIConversation $conversation): AgentMemoriesTruncationUndoResult
    {
        $truncationUndoResult = new AgentMemoriesTruncationUndoResult();
        if (!isset($conversation->id) || !AgentMemoriesService::isMemoryStoreEnabled() || !$this->doesMemoryTableExist()) {
            return $truncationUndoResult;
        }
        /** @var AIConversationMessagesService $aIConversationMessagesService */
        $aIConversationMessagesService = DDDService::instance()->getService(AIConversationMessagesService::class);
        $truncatedMessageIds = $aIConversationMessagesService->findTruncatedMessageIdsOfDelegationTree($conversation);
        if ($truncatedMessageIds === []) {
            return $truncationUndoResult;
        }
        /** @var AIConversationTransactionsService $aIConversationTransactionsService */
        $aIConversationTransactionsService = DDDService::instance()->getService(AIConversationTransactionsService::class);
        $connection = EntityManagerFactory::getInstance()->getConnection();
        $aIConversationTransactionsService->beginReadCommittedTransactionOrNestInOpenTransaction($connection);
        try {
            $this->retireMemoriesAndReopenSuperseded($connection, $truncatedMessageIds, $truncationUndoResult);
            $connection->commit();
        } catch (Throwable $undoError) {
            if ($connection->isTransactionActive()) {
                $connection->rollBack();
            } else {
                $connection->close();
            }
            throw $undoError;
        }
        foreach ([...$truncationUndoResult->retiredMemoryIds, ...$truncationUndoResult->reopenedMemoryIds, ...$truncationUndoResult->duplicateMemoryIds] as $changedMemoryId) {
            DoctrineEntityRegistry::getInstance()->forgetEntity(DBAgentMemory::class, $changedMemoryId);
        }
        return $truncationUndoResult;
    }

    /**
     * The body of {@see undoMemoriesOfTruncatedMessages()} in its transaction. The memories of the truncated messages
     * are locked first and read again, so a curation that supersedes one meanwhile is seen or waits.
     *
     * @param int[] $truncatedMessageIds
     * @throws \Doctrine\DBAL\Exception
     */
    protected function retireMemoriesAndReopenSuperseded(Connection $connection, array $truncatedMessageIds, AgentMemoriesTruncationUndoResult $truncationUndoResult): void
    {
        $memoryRowsOfTruncatedMessages = $this->findMemoryRowsForUpdate($connection, 'sourceMessageId', $truncatedMessageIds, false);
        $now = (new DateTime('now'))->format('Y-m-d H:i:s');
        foreach ($memoryRowsOfTruncatedMessages as $memoryId => $memoryRow) {
            if ($memoryRow['validTo'] !== null || $memoryRow['invalidatedAt'] !== null) {
                continue;
            }
            $connection->executeStatement(
                'UPDATE `' . DBAgentMemoryModel::getTableName() . '` SET `validTo` = :closedAt, `invalidatedAt` = :closedAt, `updated` = '
                . EntityManagerFactory::getDialect()->now() . ' WHERE `id` = :id AND `validTo` IS NULL AND `invalidatedAt` IS NULL',
                ['closedAt' => $now, 'id' => $memoryId]
            );
            $truncationUndoResult->retiredMemoryIds[] = $memoryId;
        }
        // the memories whose replacement chain ends without a memory that still holds
        $undoneMemoryIds = [];
        foreach (array_keys($memoryRowsOfTruncatedMessages) as $memoryId) {
            if (!$this->isSupersededByKeptMemory($connection, $memoryId, $memoryRowsOfTruncatedMessages)) {
                $undoneMemoryIds[] = $memoryId;
            }
        }
        $supersededMemoryRows = [];
        $visitedMemoryIds = array_fill_keys($undoneMemoryIds, true);
        while ($undoneMemoryIds !== []) {
            $memoryRowsOfLevel = $this->findMemoryRowsForUpdate($connection, 'supersededByMemoryId', $undoneMemoryIds);
            $undoneMemoryIds = [];
            foreach ($memoryRowsOfLevel as $memoryId => $memoryRow) {
                if (isset($visitedMemoryIds[$memoryId])) {
                    continue;
                }
                $visitedMemoryIds[$memoryId] = true;
                if ($memoryRow['isSourceTruncated']) {
                    // said in a truncated message itself (of another conversation): not opened, what it replaced is
                    $undoneMemoryIds[] = $memoryId;
                } else {
                    $supersededMemoryRows[$memoryId] = $memoryRow;
                }
            }
        }
        // newest first: of two memories with the same content the later one is current again
        krsort($supersededMemoryRows);
        foreach ($supersededMemoryRows as $memoryRow) {
            $this->reopenMemoryUnlessDuplicate($connection, $memoryRow, $truncationUndoResult);
        }
    }

    /**
     * Whether the memories that replaced `$memoryId`, followed to the end, reach one that still counts: a current one,
     * or one from a kept message that was forgotten since. A chain that ends in a closed memory of a truncated message
     * does not.
     *
     * @param int $memoryId
     * @param array $memoryRowsOfTruncatedMessages memory id => row, read before the current ones were closed
     * @throws \Doctrine\DBAL\Exception
     */
    protected function isSupersededByKeptMemory(Connection $connection, int $memoryId, array $memoryRowsOfTruncatedMessages): bool
    {
        $visitedMemoryIds = [];
        while (!isset($visitedMemoryIds[$memoryId])) {
            $visitedMemoryIds[$memoryId] = true;
            $isOfThisTruncation = isset($memoryRowsOfTruncatedMessages[$memoryId]);
            $memoryRow = $memoryRowsOfTruncatedMessages[$memoryId]
                ?? $this->findMemoryRowsForUpdate($connection, 'id', [$memoryId])[$memoryId]
                ?? null;
            if ($memoryRow === null) {
                return false; // the successor was deleted
            }
            if (!$isOfThisTruncation && $memoryRow['validTo'] === null && $memoryRow['invalidatedAt'] === null) {
                return true;
            }
            if ($memoryRow['supersededByMemoryId'] === null) {
                return !$memoryRow['isSourceTruncated'];
            }
            $memoryId = (int)$memoryRow['supersededByMemoryId'];
        }
        return false;
    }

    /**
     * Opens a superseded memory again, or points it at the current memory that holds its scope and content. The update
     * runs under a savepoint: a writer that stores the same content in between ends in a duplicate here, never in a
     * failed transaction.
     *
     * @param array $memoryRow one row of {@see findMemoryRowsForUpdate()}
     * @throws \Doctrine\DBAL\Exception
     */
    protected function reopenMemoryUnlessDuplicate(Connection $connection, array $memoryRow, AgentMemoriesTruncationUndoResult $truncationUndoResult): void
    {
        $memoryId = (int)$memoryRow['id'];
        $holderMemoryId = $this->findCurrentHolderOfDedupKey($connection, $memoryRow);
        if ($holderMemoryId === null) {
            $connection->createSavepoint(static::TRUNCATION_UNDO_SAVEPOINT);
            try {
                $connection->executeStatement(
                    'UPDATE `' . DBAgentMemoryModel::getTableName() . '` SET `validTo` = NULL, `invalidatedAt` = NULL, `supersededByMemoryId` = NULL, `updated` = '
                    . EntityManagerFactory::getDialect()->now() . ' WHERE `id` = :id',
                    ['id' => $memoryId]
                );
                $connection->releaseSavepoint(static::TRUNCATION_UNDO_SAVEPOINT);
                $truncationUndoResult->reopenedMemoryIds[] = $memoryId;
                return;
            } catch (UniqueConstraintViolationException) {
                $connection->rollbackSavepoint(static::TRUNCATION_UNDO_SAVEPOINT);
                $holderMemoryId = $this->findCurrentHolderOfDedupKey($connection, $memoryRow);
            }
        }
        $truncationUndoResult->duplicateMemoryIds[] = $memoryId;
        if ($holderMemoryId !== null) {
            $connection->executeStatement(
                'UPDATE `' . DBAgentMemoryModel::getTableName() . '` SET `supersededByMemoryId` = :holderId, `updated` = '
                . EntityManagerFactory::getDialect()->now() . ' WHERE `id` = :id',
                ['holderId' => $holderMemoryId, 'id' => $memoryId]
            );
        }
    }

    /**
     * The id of the current memory with the scope key and the content hash of `$memoryRow` (what the unique index
     * `virtualCurrentDedupKey` is built from), or null.
     *
     * @param array $memoryRow one row of {@see findMemoryRowsForUpdate()}
     * @throws \Doctrine\DBAL\Exception
     */
    protected function findCurrentHolderOfDedupKey(Connection $connection, array $memoryRow): ?int
    {
        $conditions = ['`validTo` IS NULL', '`invalidatedAt` IS NULL', '`id` <> :id'];
        $parameters = ['id' => (int)$memoryRow['id']];
        foreach (['scopeKey', 'contentHash'] as $columnName) {
            if ($memoryRow[$columnName] === null) {
                $conditions[] = "`{$columnName}` IS NULL";
                continue;
            }
            $conditions[] = "`{$columnName}` = :{$columnName}";
            $parameters[$columnName] = $memoryRow[$columnName];
        }
        $holderMemoryId = $connection->fetchOne(
            'SELECT `id` FROM `' . DBAgentMemoryModel::getTableName() . '` WHERE ' . implode(' AND ', $conditions) . ' ORDER BY `id` LIMIT 1',
            $parameters
        );
        return $holderMemoryId === false ? null : (int)$holderMemoryId;
    }

    /**
     * The memories whose column `$columnName` holds one of `$ids`, locked until the transaction ends, by id: the
     * columns the undo needs, never a text. `isSourceTruncated` says whether the source message is truncated now; a
     * memory edited by hand never counts as said in a truncated message.
     *
     * @param string $columnName `id`, `sourceMessageId` or `supersededByMemoryId`
     * @param int[] $ids
     * @param bool $areManualMemoriesIncluded false = without the memories edited by hand
     * @return array memory id => row (`id`, `source`, `sourceMessageId`, `scopeKey`, `contentHash`, `validTo`, `invalidatedAt`, `supersededByMemoryId`, `isSourceTruncated`)
     * @throws \Doctrine\DBAL\Exception
     */
    protected function findMemoryRowsForUpdate(Connection $connection, string $columnName, array $ids, bool $areManualMemoriesIncluded = true): array
    {
        /** @var AIConversationMessagesService $aIConversationMessagesService */
        $aIConversationMessagesService = DDDService::instance()->getService(AIConversationMessagesService::class);
        $memoryRows = [];
        foreach (array_chunk($ids, static::TRUNCATION_UNDO_IDS_PER_STATEMENT) as $idsOfStatement) {
            $rowsOfStatement = $connection->fetchAllAssociative(
                'SELECT `id`, `source`, `sourceMessageId`, `scopeKey`, `contentHash`, `validTo`, `invalidatedAt`, `supersededByMemoryId` FROM `'
                . DBAgentMemoryModel::getTableName() . "` WHERE `{$columnName}` IN (:ids) ORDER BY `id` FOR UPDATE",
                ['ids' => $idsOfStatement],
                ['ids' => ArrayParameterType::INTEGER]
            );
            $truncatedSourceMessageIds = array_flip($aIConversationMessagesService->filterTruncatedMessageIds(
                array_map('intval', array_filter(array_column($rowsOfStatement, 'sourceMessageId')))
            ));
            foreach ($rowsOfStatement as $memoryRow) {
                $isEditedByHand = $memoryRow['source'] === AgentMemory::SOURCE_USER_MANUAL;
                if ($isEditedByHand && !$areManualMemoriesIncluded) {
                    continue;
                }
                $memoryRow['isSourceTruncated'] = !$isEditedByHand && isset($truncatedSourceMessageIds[(int)$memoryRow['sourceMessageId']]);
                $memoryRows[(int)$memoryRow['id']] = $memoryRow;
            }
        }
        ksort($memoryRows);
        return $memoryRows;
    }

    /**
     * Whether the package's memory table exists here. Asked of the catalog: a statement on a missing table would fail
     * the caller's transaction on PostgreSQL.
     *
     * @throws \Doctrine\DBAL\Exception
     */
    protected function doesMemoryTableExist(): bool
    {
        $memoryTableName = strtolower(DBAgentMemoryModel::getTableName());
        foreach (EntityManagerFactory::getInstance()->getConnection()->createSchemaManager()->listTableNames() as $existingTableName) {
            // PostgreSQL returns a mixed-case name quoted
            if (strtolower(trim((string)$existingTableName, '"`')) === $memoryTableName) {
                return true;
            }
        }
        return false;
    }

    /**
     * The memory tables whose zero vectors the embedding repair re-embeds (`app:agent:repair-zero-embeddings`). The
     * default: the package's table (content `content`, vector `embedding`). A host store names its own table, or none.
     *
     * @return AgentEmbeddingRepairTargets
     */
    public function getEmbeddingRepairTargets(): AgentEmbeddingRepairTargets
    {
        $agentEmbeddingRepairTargets = new AgentEmbeddingRepairTargets();
        $memoryEmbeddingRepairTarget = AgentEmbeddingRepairTarget::forModel(DBAgentMemoryModel::class, 'content', 'embedding');
        $agentEmbeddingRepairTargets->add($memoryEmbeddingRepairTarget);
        return $agentEmbeddingRepairTargets;
    }

    /**
     * The memory columns that point at a conversation or its rows and are deliberately NOT a step of the evaluation
     * purge, `table.column` => why ({@see \DDD\Domain\AI\Services\Eval\AIConversationEvalPurgeService::getColumnsNotPurged()}).
     * The default: the package's table, whatever the switch says (its model exists in every installation). A host
     * store backed by its own rows names its columns, or returns [].
     *
     * @return string[] `table.column` => reason
     */
    public function getColumnsNotPurgedByEvalPurge(): array
    {
        return [
            DBAgentMemoryModel::getTableName() . '.sourceMessageId' => 'a plain number recording where a memory was said; an evaluation run is never curated into memories, and a memory outlives its message',
        ];
    }

    /**
     * The curation after an owner turn: only a root conversation with an id and an account, where the owner was
     * present (a scheduled or background run holds no owner statement, a supervisor checkpoint no owner content), and
     * never an evaluation run (its owner is simulated). A private conversation only with an application codec, a space
     * (its memories stay in it) and its content unlocked. `$async` dispatches {@see AgentMemoryCurateMessage}; otherwise
     * the curation runs inline.
     *
     * @param AIConversation $conversation
     * @param bool $async
     * @return void
     */
    public function curateConversationAfterTurn(AIConversation $conversation, bool $async = true): void
    {
        if (!$this->isConversationCuratable($conversation)) {
            return;
        }
        if ($async) {
            (new AgentMemoryCurateMessage((int)$conversation->id))->dispatch();
            return;
        }
        /** @var AgentMemoryCurationService $agentMemoryCurationService */
        $agentMemoryCurationService = DDDService::instance()->getService(AgentMemoryCurationService::class);
        $agentMemoryCurationService->curateConversation($conversation);
    }

    /**
     * Whether the curation harvests `$conversation` (see {@see curateConversationAfterTurn()}).
     *
     * @param AIConversation $conversation
     * @return bool
     */
    public function isConversationCuratable(AIConversation $conversation): bool
    {
        if (!isset($conversation->id) || !isset($conversation->accountId) || !$conversation->accountId || $conversation->isDelegation()) {
            return false;
        }
        if ($conversation->isSupervisorTandem() || !$conversation->isUserPresentRun()) {
            return false;
        }
        // a private conversation is harvested only into its own space (encoded, never embedded): with an application
        // codec, a space and its content unlocked
        $aiConversationContentCodecService = $this->getAIConversationContentCodecService();
        if ($this->isConversationContentPrivate($conversation)) {
            if (!$aiConversationContentCodecService->isPrivateContentInUse() || $this->findAgentSpaceIdOfConversation($conversation) === null) {
                return false;
            }
            try {
                if (!$aiConversationContentCodecService->isConversationContentUnlocked($conversation)) {
                    return false;
                }
            } catch (Throwable) {
                return false;
            }
        }
        return (isset($conversation->runSettings) ? ($conversation->runSettings->evalRun ?? null) : null) !== true;
    }

    /**
     * The embedding of a search text, or null when the provider gives none (one warning is logged).
     *
     * @param string $searchText
     * @param int $accountId
     * @return TextEmbedding|null
     */
    protected function generateQueryEmbedding(string $searchText, int $accountId): ?TextEmbedding
    {
        /** @var AITextEmbeddingsService $aITextEmbeddingsService */
        $aITextEmbeddingsService = DDDService::instance()->getService(AITextEmbeddingsService::class);
        try {
            return $aITextEmbeddingsService->generateEmbeddingForText($searchText);
        } catch (TextEmbeddingNotGeneratedException $embeddingNotGenerated) {
            $aITextEmbeddingsService->logEmbeddingFailure(
                $embeddingNotGenerated,
                'memory search fell back to a text match (no query embedding)',
                ['accountId' => $accountId]
            );
            return null;
        }
    }

    /**
     * Ranks `$candidates` by the words they share with `$searchText` (the search without an embedding): the shared
     * distinct words of at least {@see MIN_SEARCH_WORD_CHARS} characters, divided by the square root of both word
     * counts; a memory without a shared word is left out; equal scores newest first. At most `$limit`.
     *
     * @param string $searchText
     * @param AgentMemories $candidates
     * @param int $limit
     * @return AgentMemories
     */
    public function rankMemoriesBySharedWords(string $searchText, AgentMemories $candidates, int $limit): AgentMemories
    {
        $searchWords = $this->collectSearchWords($searchText);
        $rankedMemories = AgentMemories::newInstance();
        if ($searchWords === [] || $limit < 1) {
            return $rankedMemories;
        }
        $rankedEntries = [];
        foreach ($candidates->getElements() as $candidateMemory) {
            $memoryWords = $this->collectSearchWords((string)($candidateMemory->content ?? ''));
            if ($memoryWords === []) {
                continue;
            }
            $sharedWordCount = count(array_intersect_key($searchWords, $memoryWords));
            if ($sharedWordCount === 0) {
                continue;
            }
            // [score, id, memory]: the higher score first, then the newer
            $rankedEntries[] = [$sharedWordCount / sqrt(count($searchWords) * count($memoryWords)), (int)($candidateMemory->id ?? 0), $candidateMemory];
        }
        usort($rankedEntries, static fn (array $entry, array $otherEntry): int => [$otherEntry[0], $otherEntry[1]] <=> [$entry[0], $entry[1]]);
        foreach (array_slice($rankedEntries, 0, $limit) as $rankedEntry) {
            $rankedMemory = $rankedEntry[2];
            $rankedMemories->add($rankedMemory);
        }
        return $rankedMemories;
    }

    /**
     * The distinct words of a text as the ranking reads them: lower case, split at every character that is no letter
     * or digit, at least {@see MIN_SEARCH_WORD_CHARS} characters.
     *
     * @param string $text
     * @return array<string, true>
     */
    protected function collectSearchWords(string $text): array
    {
        $searchWords = [];
        foreach (preg_split('/[^\p{L}\p{N}]+/u', mb_strtolower($text), -1, PREG_SPLIT_NO_EMPTY) ?: [] as $word) {
            if (mb_strlen($word) >= static::MIN_SEARCH_WORD_CHARS) {
                $searchWords[$word] = true;
            }
        }
        return $searchWords;
    }

    /**
     * The memories of the private conversations of the reader's space a private reader gets beside the open ones: none
     * when the reader is locked, has no space, or the read is for another space.
     */
    protected function findReadableMemoriesOfPrivateConversationsForReader(AIConversation $readingConversation, ?int $agentSpaceId, ?string $memoryType): AgentMemories
    {
        $readerAgentSpaceId = $this->findAgentSpaceIdOfConversation($readingConversation);
        if ($readerAgentSpaceId === null || $agentSpaceId !== $readerAgentSpaceId) {
            return AgentMemories::newInstance();
        }
        try {
            if (!$this->getAIConversationContentCodecService()->isConversationContentUnlocked($readingConversation)) {
                return AgentMemories::newInstance();
            }
        } catch (Throwable) {
            return AgentMemories::newInstance();
        }
        return $this->findCurrentMemoriesOfPrivateConversationsOfAgentSpace($readerAgentSpaceId, $memoryType);
    }

    /** Both sets, each memory once, newest first (by id), at most `$limit` (null = all) */
    protected function mergeMemoriesNewestFirst(AgentMemories $memories, AgentMemories $otherMemories, ?int $limit): AgentMemories
    {
        $memoriesById = [];
        foreach ([$memories, $otherMemories] as $memorySet) {
            foreach ($memorySet->getElements() as $agentMemory) {
                $memoriesById[(int)($agentMemory->id ?? 0)] ??= $agentMemory;
            }
        }
        krsort($memoriesById);
        $mergedMemories = AgentMemories::newInstance();
        foreach (array_slice($memoriesById, 0, $limit, true) as $agentMemory) {
            $mergedMemories->add($agentMemory);
        }
        return $mergedMemories;
    }

    /** Whether the conversation's content is private; a failed read of the mark counts as private (fail closed) */
    protected function isConversationContentPrivate(AIConversation $conversation): bool
    {
        try {
            return $this->getAIConversationContentCodecService()->isConversationContentPrivate($conversation);
        } catch (Throwable) {
            return true;
        }
    }

    protected function findAgentSpaceIdOfConversation(AIConversation $conversation): ?int
    {
        return isset($conversation->agentSpaceId) && $conversation->agentSpaceId ? (int)$conversation->agentSpaceId : null;
    }

    protected function getAIConversationContentCodecService(): AIConversationContentCodecService
    {
        /** @var AIConversationContentCodecService $aiConversationContentCodecService */
        $aiConversationContentCodecService = DDDService::instance()->getService(AIConversationContentCodecService::class);
        return $aiConversationContentCodecService;
    }
}
