<?php

declare(strict_types=1);

namespace DDD\Domain\AI\Repo\DB\Conversations\Memories;

use DDD\Domain\AI\Entities\Conversations\Memories\AgentMemories;
use DDD\Domain\AI\Entities\Conversations\Memories\AgentMemory;
use DDD\Domain\AI\Entities\Texts\Embeddings\TextEmbedding;
use DDD\Domain\AI\Repo\DB\Conversations\DBAIConversation;
use DDD\Domain\AI\Repo\DB\Conversations\DBAIConversations;
use DDD\Domain\AI\Repo\DB\Conversations\Messages\DBAIConversationMessage;
use DDD\Domain\Base\Repo\DB\Attributes\EntityCache;
use DDD\Domain\Base\Repo\DB\DBEntitySet;
use DDD\Domain\Base\Repo\DB\Doctrine\DoctrineQueryBuilder;
use DDD\Infrastructure\Exceptions\BadRequestException;
use DDD\Infrastructure\Exceptions\InternalErrorException;
use DDD\Infrastructure\Services\DDDService;
use Psr\Cache\InvalidArgumentException;
use ReflectionException;

/**
 * The set repository of {@see AgentMemory}. Every read takes the scope as an account id plus an optional space id:
 * with a space it reads the account-level memories of the account and ALL memories of that space — whoever stated them
 * (a space memory is shared by everyone who may use the space; its `accountId` is provenance only and may be empty) —,
 * without one the account-level memories of the account only (never those of a space). The read rights of the
 * memory repository apply on top ({@see DBAgentMemory::applyReadRightsQuery()}).
 *
 * @method AgentMemories|null find(DoctrineQueryBuilder $queryBuilder = null, $useEntityRegistrCache = true)
 */
#[EntityCache(useExtendedRegistryCache: false, ttl: 0)]
class DBAgentMemories extends DBEntitySet
{
    public const string BASE_REPO_CLASS = DBAgentMemory::class;
    public const string BASE_ENTITY_SET_CLASS = AgentMemories::class;

    /**
     * The current memories of the scope, newest first, optionally of one type and at most `$limit`.
     *
     * @param int $accountId
     * @param int|null $agentSpaceId
     * @param string|null $memoryType
     * @param int|null $limit
     * @param bool $useEntityRegistryCache
     * @param bool|null $fromPrivateConversation true: only memories stated in a private conversation, false: none of
     *        them, null: every memory of the scope (the application's read, as before)
     * @return AgentMemories|null
     * @throws BadRequestException
     * @throws InternalErrorException
     * @throws InvalidArgumentException
     * @throws ReflectionException
     */
    public function findCurrentMemoriesForScope(
        int $accountId,
        ?int $agentSpaceId = null,
        ?string $memoryType = null,
        ?int $limit = null,
        bool $useEntityRegistryCache = true,
        ?bool $fromPrivateConversation = null
    ): ?AgentMemories {
        $alias = static::getBaseModelAlias();
        $queryBuilder = static::createQueryBuilder();
        $this->applyScope($queryBuilder, $alias, $accountId, $agentSpaceId);
        $this->applyCurrentValidity($queryBuilder, $alias);
        if ($fromPrivateConversation !== null) {
            $this->applyFromPrivateConversation($queryBuilder, $alias, $fromPrivateConversation);
        }
        $queryBuilder->orderBy("$alias.id", 'DESC');
        if ($memoryType !== null) {
            $queryBuilder->andWhere("$alias.memoryType = :memoryType")->setParameter('memoryType', $memoryType);
        }
        if ($limit !== null) {
            $queryBuilder->setMaxResults($limit);
        }
        return $this->find($queryBuilder, $useEntityRegistryCache);
    }

    /**
     * The current memories of the scope nearest to `$queryEmbedding` (cosine distance), at most `$limit`; rows with the
     * zero vector (never embedded) are left out. An empty query embedding answers an empty set.
     *
     * @param TextEmbedding $queryEmbedding
     * @param int $accountId
     * @param int|null $agentSpaceId
     * @param int $limit
     * @param string|null $memoryType
     * @return AgentMemories|null
     * @throws BadRequestException
     * @throws InternalErrorException
     * @throws InvalidArgumentException
     * @throws ReflectionException
     */
    public function findNearestByEmbedding(
        TextEmbedding $queryEmbedding,
        int $accountId,
        ?int $agentSpaceId = null,
        int $limit = 10,
        ?string $memoryType = null
    ): ?AgentMemories {
        if ($queryEmbedding->isEmpty()) {
            return AgentMemories::newInstance();
        }
        $queryVectorValues = $queryEmbedding->vectorValues ?? [];
        $searchVector = '[' . implode(',', $queryVectorValues) . ']';
        $zeroVector = '[' . implode(',', array_fill(0, count($queryVectorValues), '0')) . ']';

        $alias = static::getBaseModelAlias();
        $queryBuilder = static::createQueryBuilder();
        $this->applyScope($queryBuilder, $alias, $accountId, $agentSpaceId);
        $this->applyCurrentValidity($queryBuilder, $alias);
        $this->applyNotFromPrivateConversation($queryBuilder, $alias);
        $queryBuilder
            ->andWhere("$alias.embedding != VEC_FROM_TEXT(:zeroVector)")
            ->addOrderBy("COSINE_DISTANCE($alias.embedding, VEC_FROM_TEXT(:searchVector))", 'ASC')
            ->setParameter('zeroVector', $zeroVector)
            ->setParameter('searchVector', $searchVector)
            ->setMaxResults($limit);
        if ($memoryType !== null) {
            $queryBuilder->andWhere("$alias.memoryType = :memoryType")->setParameter('memoryType', $memoryType);
        }
        return $this->find($queryBuilder);
    }

    /**
     * The current memories of the scope whose content contains `$searchText` (case-insensitive), newest first: the
     * search without an embedding provider.
     *
     * @param string $searchText
     * @param int $accountId
     * @param int|null $agentSpaceId
     * @param int $limit
     * @param string|null $memoryType
     * @return AgentMemories|null
     * @throws BadRequestException
     * @throws InternalErrorException
     * @throws InvalidArgumentException
     * @throws ReflectionException
     */
    public function findContainingText(
        string $searchText,
        int $accountId,
        ?int $agentSpaceId = null,
        int $limit = 10,
        ?string $memoryType = null
    ): ?AgentMemories {
        $alias = static::getBaseModelAlias();
        $queryBuilder = static::createQueryBuilder();
        $this->applyScope($queryBuilder, $alias, $accountId, $agentSpaceId);
        $this->applyCurrentValidity($queryBuilder, $alias);
        $this->applyNotFromPrivateConversation($queryBuilder, $alias);
        $queryBuilder
            ->andWhere("LOWER($alias.content) LIKE :searchPattern")
            ->setParameter('searchPattern', '%' . addcslashes(mb_strtolower(trim($searchText)), '%_\\') . '%')
            ->orderBy("$alias.id", 'DESC')
            ->setMaxResults($limit);
        if ($memoryType !== null) {
            $queryBuilder->andWhere("$alias.memoryType = :memoryType")->setParameter('memoryType', $memoryType);
        }
        return $this->find($queryBuilder);
    }

    /**
     * The current memory of exactly this scope with this content hash, or null: with a space the space's current memory
     * whoever stated it (`$accountId` is not compared — two members stating the same sentence find one row), without
     * one the account-level memory of `$accountId`.
     *
     * @param int $accountId
     * @param int|null $agentSpaceId
     * @param string $contentHash
     * @return AgentMemory|null
     * @throws BadRequestException
     * @throws InternalErrorException
     * @throws InvalidArgumentException
     * @throws ReflectionException
     */
    public function findCurrentMemoryByContentHash(int $accountId, ?int $agentSpaceId, string $contentHash): ?AgentMemory
    {
        $alias = static::getBaseModelAlias();
        $queryBuilder = static::createQueryBuilder();
        if ($agentSpaceId !== null) {
            $queryBuilder->andWhere("$alias.agentSpaceId = :agentSpaceId")->setParameter('agentSpaceId', $agentSpaceId);
        } else {
            $queryBuilder->andWhere("$alias.accountId = :accountId")->setParameter('accountId', $accountId);
            $queryBuilder->andWhere("$alias.agentSpaceId IS NULL");
        }
        $this->applyCurrentValidity($queryBuilder, $alias);
        $queryBuilder
            ->andWhere("$alias.contentHash = :contentHash")
            ->setParameter('contentHash', $contentHash)
            ->orderBy("$alias.id", 'DESC');
        return $this->find($queryBuilder)?->first();
    }

    /**
     * The current memories stated in a PRIVATE conversation (their `sourceMessageId` is a message of a conversation
     * with {@see \DDD\Domain\AI\Entities\Conversations\AIConversation::isContentPrivate()}) of one space, newest first,
     * at most `$limit`: what a private conversation of that space reads and searches beside the open memories
     * (searched in PHP, never by an embedding). The inverse of the filter every other read of the package applies.
     *
     * @param int $agentSpaceId
     * @param string|null $memoryType
     * @param int $limit
     * @return AgentMemories|null
     * @throws BadRequestException
     * @throws InternalErrorException
     * @throws InvalidArgumentException
     * @throws ReflectionException
     */
    public function findCurrentMemoriesOfPrivateConversationsOfAgentSpace(int $agentSpaceId, ?string $memoryType = null, int $limit = 500): ?AgentMemories
    {
        $alias = static::getBaseModelAlias();
        $queryBuilder = static::createQueryBuilder();
        $queryBuilder->andWhere("$alias.agentSpaceId = :privateAgentSpaceId")->setParameter('privateAgentSpaceId', $agentSpaceId);
        $this->applyCurrentValidity($queryBuilder, $alias);
        $this->applyFromPrivateConversation($queryBuilder, $alias, true);
        $queryBuilder->orderBy("$alias.id", 'DESC')->setMaxResults($limit);
        if ($memoryType !== null) {
            $queryBuilder->andWhere("$alias.memoryType = :memoryType")->setParameter('memoryType', $memoryType);
        }
        return $this->find($queryBuilder, false);
    }

    /**
     * The package's own memory search leaves out a memory stated in a PRIVATE conversation: it never answers a search
     * of another conversation ({@see applyFromPrivateConversation()} with false).
     */
    protected function applyNotFromPrivateConversation(DoctrineQueryBuilder $queryBuilder, string $alias): void
    {
        $this->applyFromPrivateConversation($queryBuilder, $alias, false);
    }

    /**
     * Whether a memory was stated in a PRIVATE conversation (its `sourceMessageId` is a message of a conversation with
     * {@see \DDD\Domain\AI\Entities\Conversations\AIConversation::isContentPrivate()}): `$fromPrivateConversation`
     * true keeps only those, false leaves them out (a memory without a source message counts as open).
     */
    protected function applyFromPrivateConversation(DoctrineQueryBuilder $queryBuilder, string $alias, bool $fromPrivateConversation): void
    {
        $messageModelClass = DBAIConversationMessage::BASE_ORM_MODEL;
        $conversationModelClass = DBAIConversation::BASE_ORM_MODEL;
        $privateSourceMessagesDql = "(SELECT privateSourceMessage.id FROM {$messageModelClass} privateSourceMessage"
            . " WHERE privateSourceMessage.aiConversationId IN (SELECT privateSourceConversation.id FROM {$conversationModelClass} privateSourceConversation WHERE "
            . DBAIConversations::buildIsContentPrivateDqlCondition('privateSourceConversation') . '))';
        $queryBuilder->andWhere(
            $fromPrivateConversation
                ? "($alias.sourceMessageId IS NOT NULL AND $alias.sourceMessageId IN {$privateSourceMessagesDql})"
                : "($alias.sourceMessageId IS NULL OR $alias.sourceMessageId NOT IN {$privateSourceMessagesDql})"
        );
    }

    /**
     * The scope condition: the account's account-level rows, plus every row of `$agentSpaceId` when one is given (the
     * space's memories are shared; their `accountId` is not compared and may be empty).
     *
     * @param DoctrineQueryBuilder $queryBuilder
     * @param string $alias
     * @param int $accountId
     * @param int|null $agentSpaceId
     * @return void
     */
    protected function applyScope(DoctrineQueryBuilder $queryBuilder, string $alias, int $accountId, ?int $agentSpaceId): void
    {
        $queryBuilder->setParameter('scopeAccountId', $accountId);
        if ($agentSpaceId === null) {
            $queryBuilder->andWhere("$alias.accountId = :scopeAccountId AND $alias.agentSpaceId IS NULL");
            return;
        }
        $queryBuilder
            ->andWhere("(($alias.accountId = :scopeAccountId AND $alias.agentSpaceId IS NULL) OR $alias.agentSpaceId = :scopeAgentSpaceId)")
            ->setParameter('scopeAgentSpaceId', $agentSpaceId);
    }

    /**
     * The current row of the dedup key `$scopeKey` + `$contentHash` (the generated unique column), read past the
     * rights: the row a write that collided on that key ran into. Null when none is current.
     *
     * @param string $scopeKey
     * @param string $contentHash
     * @return AgentMemory|null
     * @throws BadRequestException
     * @throws InternalErrorException
     * @throws InvalidArgumentException
     * @throws ReflectionException
     */
    public function findCurrentMemoryByScopeKeyAndContentHashIgnoringRights(string $scopeKey, string $contentHash): ?AgentMemory
    {
        $alias = static::getBaseModelAlias();
        $queryBuilder = static::createQueryBuilder();
        $queryBuilder
            ->andWhere("$alias.scopeKey = :dedupScopeKey")
            ->andWhere("$alias.contentHash = :dedupContentHash")
            ->setParameter('dedupScopeKey', $scopeKey)
            ->setParameter('dedupContentHash', $contentHash)
            ->orderBy("$alias.id", 'DESC');
        $this->applyCurrentValidity($queryBuilder, $alias);
        DDDService::instance()->deactivateEntityRightsRestrictions();
        try {
            return $this->find($queryBuilder, false)?->first();
        } finally {
            DDDService::instance()->restoreEntityRightsRestrictionsStateSnapshot();
        }
    }

    /**
     * Only current rows: neither closed nor invalidated.
     *
     * @param DoctrineQueryBuilder $queryBuilder
     * @param string $alias
     * @return void
     */
    protected function applyCurrentValidity(DoctrineQueryBuilder $queryBuilder, string $alias): void
    {
        $queryBuilder->andWhere("$alias.validTo IS NULL")->andWhere("$alias.invalidatedAt IS NULL");
    }
}
