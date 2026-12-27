<?php

declare(strict_types=1);

namespace DDD\Domain\AI\Services\Conversations\Memories;

use DDD\Domain\AI\Services\AgentSpaces\AgentSpaceAnchorsService;
use DDD\Domain\AI\Entities\AgentSpaces\AgentSpace;
use DDD\Domain\AI\Entities\Conversations\AIConversation;
use DDD\Domain\AI\Entities\Conversations\Memories\AgentEmbeddingRepairTargets;
use DDD\Domain\AI\Entities\Conversations\Memories\AgentMemories;
use DDD\Domain\AI\Entities\Conversations\Memories\AgentMemory;
use DDD\Domain\AI\Entities\Conversations\Memories\AgentMemoryHit;
use DDD\Domain\AI\Entities\Conversations\Memories\AgentMemoryHits;
use DDD\Domain\AI\Entities\Conversations\Memories\AgentStandingDirectives;
use DDD\Domain\AI\Services\Conversations\Privacy\AIConversationContentCodecService;
use DDD\Infrastructure\Exceptions\BadRequestException;
use DDD\Infrastructure\Exceptions\InternalErrorException;
use DDD\Infrastructure\Libs\Config;
use DDD\Infrastructure\Services\DDDService;
use DDD\Infrastructure\Services\Service;
use Psr\Cache\InvalidArgumentException;
use ReflectionException;

/**
 * What the agent core asks of the durable memory (the owner's standing directives, curated facts and solutions): the
 * directives of a scope, the curation after a turn, a similarity search, and the memory tables the embedding repair
 * covers. The core resolves this service only through `DDDService::instance()->getService(AgentMemoriesService::class)`.
 *
 * `AI.agentMemory.enabled` (`config/app/AI/agentMemory.php`, default off) means "memory on": while it is off every
 * method answers "no memory" and nothing reads or writes a memory row; while it is on every answer comes from the
 * memory store {@see AgentMemoryStoreService}, the host port. Where the rows live is the store's business:
 * - the package's own table (the default store);
 * - the host's own rows: a same-path subclass of {@see AgentMemoryStoreService} under the host's root namespace, with
 *   memory switched on — the memory tools, the curation, the repair and the purge reach it the same way.
 * A host that replaces this service wholesale (a same-path subclass overriding its methods, switch left off) keeps
 * working as before.
 */
class AgentMemoriesService extends Service
{
    /** @var string The config key of the switch of the package's memory store */
    public const string CONFIG_MEMORY_STORE_ENABLED = 'AI.agentMemory.enabled';

    /**
     * Whether the package's memory store is switched on (`AI.agentMemory.enabled`).
     *
     * @return bool
     */
    public static function isMemoryStoreEnabled(): bool
    {
        return Config::get(self::CONFIG_MEMORY_STORE_ENABLED) === true;
    }

    /**
     * The currently valid standing directives of account `$accountId` that apply to `$agentSpace` (null = the
     * account-wide ones only). Without the memory store: null (no directives).
     *
     * @param int $accountId
     * @param AgentSpace|null $agentSpace
     * @return AgentStandingDirectives|null
     * @throws BadRequestException
     * @throws InternalErrorException
     * @throws InvalidArgumentException
     * @throws ReflectionException
     */
    public function findStandingDirectivesForAgentSpace(int $accountId, ?AgentSpace $agentSpace): ?AgentStandingDirectives
    {
        if (!static::isMemoryStoreEnabled()) {
            return null;
        }
        return $this->buildStandingDirectives($this->keepOnlyMemoriesFitForAgentSpace(
            $this->getAgentMemoryStoreService()->findCurrentDirectivesForScope($accountId, $this->findAgentSpaceId($agentSpace)),
            $agentSpace
        ));
    }

    /**
     * The standing directives `$readingConversation` reads (the model input, the reply language, a voice call): as
     * {@see findStandingDirectivesForAgentSpace()}, but an open conversation never reads a memory stated in a private
     * conversation, and a private one also reads those of its own space
     * ({@see AgentMemoryStoreService::findCurrentDirectivesReadByConversation()}). Without the memory store, and while no
     * application codec is in use for an open conversation, this is {@see findStandingDirectivesForAgentSpace()} (a
     * host override of that method keeps answering).
     *
     * @param int $accountId
     * @param AgentSpace|null $agentSpace
     * @param AIConversation $readingConversation
     * @return AgentStandingDirectives|null
     * @throws BadRequestException
     * @throws InternalErrorException
     * @throws InvalidArgumentException
     * @throws ReflectionException
     */
    public function findStandingDirectivesReadByConversation(int $accountId, ?AgentSpace $agentSpace, AIConversation $readingConversation): ?AgentStandingDirectives
    {
        if (!static::isMemoryStoreEnabled() || !$this->isPrivateContentRelevantForConversation($readingConversation)) {
            return $this->findStandingDirectivesForAgentSpace($accountId, $agentSpace);
        }
        return $this->buildStandingDirectives($this->keepOnlyMemoriesFitForAgentSpace(
            $this->getAgentMemoryStoreService()->findCurrentDirectivesReadByConversation($readingConversation, $accountId, $this->findAgentSpaceId($agentSpace)),
            $agentSpace
        ));
    }

    /**
     * The standing directives of a set of current directives (null when the block is empty).
     */
    protected function buildStandingDirectives(AgentMemories $currentDirectives): ?AgentStandingDirectives
    {
        $directivesBlock = $currentDirectives->toDirectivesBlockUnderHeader($this->getDirectivesBlockHeader());
        if ($directivesBlock === '') {
            return null;
        }
        $agentStandingDirectives = new AgentStandingDirectives();
        $agentStandingDirectives->directivesBlock = $directivesBlock;
        $agentStandingDirectives->newestValidFrom = $currentDirectives->findNewestValidFromOfCurrentDirectives();
        return $agentStandingDirectives;
    }

    /**
     * Override point: the header line of the standing-directives block the model reads (the block's leading separator
     * and its lines stay {@see AgentMemories::toDirectivesBlock()}'s). An application with its own word for the owner
     * answers its own line. The line is part of the cached prefix: keep it the same for every conversation.
     *
     * @return string
     */
    protected function getDirectivesBlockHeader(): string
    {
        return AgentMemories::DIRECTIVES_BLOCK_HEADER;
    }

    /**
     * Curates the memory from the turn `$conversation` just answered (`$async` = in the background). Best effort: a
     * curation failure must never fail the answered turn. Without the memory store: nothing.
     *
     * @param AIConversation $conversation
     * @param bool $async
     * @return void
     */
    public function curateConversationAfterTurn(AIConversation $conversation, bool $async): void
    {
        if (!static::isMemoryStoreEnabled()) {
            return;
        }
        $this->getAgentMemoryStoreService()->curateConversationAfterTurn($conversation, $async);
    }

    /**
     * The memories of account `$accountId` that apply to `$agentSpace` (null = the account-wide ones only) most
     * similar to `$query`, at most `$limit`. Without the memory store: none.
     *
     * @param string $query
     * @param int $accountId
     * @param AgentSpace|null $agentSpace
     * @param int $limit
     * @return AgentMemoryHits
     * @throws BadRequestException
     * @throws InternalErrorException
     * @throws InvalidArgumentException
     * @throws ReflectionException
     */
    public function findSimilarMemories(string $query, int $accountId, ?AgentSpace $agentSpace, int $limit): AgentMemoryHits
    {
        $agentMemoryHits = new AgentMemoryHits();
        if (!static::isMemoryStoreEnabled()) {
            return $agentMemoryHits;
        }
        $similarMemories = $this->keepOnlyMemoriesFitForAgentSpace(
            $this->getAgentMemoryStoreService()->findSimilarMemories($query, $accountId, $this->findAgentSpaceId($agentSpace), $limit),
            $agentSpace
        );
        foreach ($similarMemories->getElements() as $agentMemory) {
            $agentMemoryHit = $this->buildMemoryHit($agentMemory);
            $agentMemoryHits->add($agentMemoryHit);
        }
        return $agentMemoryHits;
    }

    /**
     * {@see findSimilarMemories()} for `$readingConversation`: for a private conversation the query is never embedded
     * ({@see AgentMemoryStoreService::findSimilarMemoriesReadByConversation()}). Without the memory store, and for an
     * open conversation, this is {@see findSimilarMemories()}.
     *
     * @param string $query
     * @param int $accountId
     * @param AgentSpace|null $agentSpace
     * @param int $limit
     * @param AIConversation $readingConversation
     * @return AgentMemoryHits
     * @throws BadRequestException
     * @throws InternalErrorException
     * @throws InvalidArgumentException
     * @throws ReflectionException
     */
    public function findSimilarMemoriesReadByConversation(
        string $query,
        int $accountId,
        ?AgentSpace $agentSpace,
        int $limit,
        AIConversation $readingConversation
    ): AgentMemoryHits {
        if (!static::isMemoryStoreEnabled() || !$this->isPrivateContentRelevantForConversation($readingConversation)) {
            return $this->findSimilarMemories($query, $accountId, $agentSpace, $limit);
        }
        $agentMemoryHits = new AgentMemoryHits();
        $similarMemories = $this->keepOnlyMemoriesFitForAgentSpace(
            $this->getAgentMemoryStoreService()->findSimilarMemoriesReadByConversation($readingConversation, $query, $accountId, $this->findAgentSpaceId($agentSpace), $limit),
            $agentSpace
        );
        foreach ($similarMemories->getElements() as $agentMemory) {
            $agentMemoryHit = $this->buildMemoryHit($agentMemory);
            $agentMemoryHits->add($agentMemoryHit);
        }
        return $agentMemoryHits;
    }

    /**
     * Whether a read for `$conversation` must tell memories of private conversations apart: the conversation is private,
     * or the application replaced the codec (private memories may exist). Otherwise the reads stay as they were.
     */
    protected function isPrivateContentRelevantForConversation(AIConversation $conversation): bool
    {
        /** @var AIConversationContentCodecService $aiConversationContentCodecService */
        $aiConversationContentCodecService = DDDService::instance()->getService(AIConversationContentCodecService::class);
        if ($aiConversationContentCodecService->isPrivateContentInUse()) {
            return true;
        }
        try {
            return $aiConversationContentCodecService->isConversationContentPrivate($conversation);
        } catch (\Throwable) {
            return true;
        }
    }

    /**
     * The memory tables whose zero vectors the embedding repair re-embeds: those the memory store names
     * ({@see AgentMemoryStoreService::getEmbeddingRepairTargets()}); none while memory is off.
     *
     * @return AgentEmbeddingRepairTargets
     */
    public function getEmbeddingRepairTargets(): AgentEmbeddingRepairTargets
    {
        if (!static::isMemoryStoreEnabled()) {
            return new AgentEmbeddingRepairTargets();
        }
        return $this->getAgentMemoryStoreService()->getEmbeddingRepairTargets();
    }

    /**
     * The hit of a stored memory.
     *
     * @param AgentMemory $agentMemory
     * @return AgentMemoryHit
     */
    protected function buildMemoryHit(AgentMemory $agentMemory): AgentMemoryHit
    {
        $agentMemoryHit = new AgentMemoryHit();
        $agentMemoryHit->memoryId = isset($agentMemory->id) ? (int)$agentMemory->id : null;
        $agentMemoryHit->memoryType = $agentMemory->memoryType;
        $agentMemoryHit->content = $agentMemory->content;
        $agentMemoryHit->createdTime = $agentMemory->getCreatedTime();
        $agentMemoryHit->modifiedTime = $agentMemory->getModifiedTime();
        return $agentMemoryHit;
    }

    /**
     * The data-flow rule of memories: in a space whose conversations others read (a shared space,
     * {@see AgentSpaceAnchorsService::isAnchoredAgentSpaceReadByOthers()}) only the memories of that space itself enter
     * the conversation — the account-level memories of the owner (said in a personal space or at account level) stay
     * out, or every member would read them. Every other space keeps the space's and the account's memories.
     */
    protected function keepOnlyMemoriesFitForAgentSpace(AgentMemories $agentMemories, ?AgentSpace $agentSpace): AgentMemories
    {
        return $this->keepOnlyMemoriesFitForConversationSpaceId($agentMemories, $this->findAgentSpaceId($agentSpace));
    }

    /**
     * {@see self::keepOnlyMemoriesFitForAgentSpace()} for the space id of the conversation the memories go into (the
     * memory tools pass the space of the calling conversation, whatever space the call asked for).
     */
    public function keepOnlyMemoriesFitForConversationSpaceId(AgentMemories $agentMemories, ?int $agentSpaceId): AgentMemories
    {
        if ($agentSpaceId === null) {
            return $agentMemories;
        }
        /** @var AgentSpaceAnchorsService $agentSpaceAnchorsService */
        $agentSpaceAnchorsService = DDDService::instance()->getService(AgentSpaceAnchorsService::class);
        if ($agentSpaceAnchorsService->isAnchoredAgentSpaceReadByOthers($agentSpaceId) !== true) {
            return $agentMemories;
        }
        $memoriesOfTheSpace = AgentMemories::newInstance();
        foreach ($agentMemories->getElements() as $agentMemory) {
            if ((int)($agentMemory->agentSpaceId ?? 0) === $agentSpaceId) {
                $memoriesOfTheSpace->add($agentMemory);
            }
        }
        return $memoriesOfTheSpace;
    }

    protected function findAgentSpaceId(?AgentSpace $agentSpace): ?int
    {
        return $agentSpace !== null && isset($agentSpace->id) ? (int)$agentSpace->id : null;
    }

    /**
     * The hash of a memory's content ({@see AgentMemory::$contentHash}), the exact-duplicate check before any model
     * call. Default: the md5 of {@see AgentMemory::normalizeContentForHash()} (unchanged). An application whose
     * memories hold private content overrides it in a same-name subclass with a keyed hash (an md5 of a known text is
     * guessable); the hash must stay equal for equal normalized content, and a change of it makes existing rows no
     * duplicates of new ones until they are rewritten.
     */
    public function calculateMemoryContentHash(string $content): string
    {
        return md5(AgentMemory::normalizeContentForHash($content));
    }

    protected function getAgentMemoryStoreService(): AgentMemoryStoreService
    {
        /** @var AgentMemoryStoreService $agentMemoryStoreService */
        $agentMemoryStoreService = DDDService::instance()->getService(AgentMemoryStoreService::class);
        return $agentMemoryStoreService;
    }
}
