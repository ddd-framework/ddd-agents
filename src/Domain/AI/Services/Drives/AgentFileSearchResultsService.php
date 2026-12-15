<?php

declare(strict_types=1);

namespace DDD\Domain\AI\Services\Drives;

use DDD\Domain\AI\Entities\Conversations\Agent\AgentToolCallProvenance;
use DDD\Domain\AI\Entities\Conversations\AIConversation;
use DDD\Domain\AI\Entities\Conversations\Widgets\Composed\Bindings\ComposedViewToolCallResult;
use DDD\Domain\AI\Entities\Drives\AgentDriveFile;
use DDD\Domain\AI\Entities\Drives\AgentDriveFiles;
use DDD\Domain\AI\Entities\Drives\AgentFileSearchArguments;
use DDD\Domain\AI\Entities\Drives\AgentFileSearchResult;
use DDD\Domain\AI\Entities\MCPPackages\ToolResult;
use DDD\Domain\AI\Services\Conversations\ComposedViewBindingResolutionService;
use DDD\Infrastructure\Exceptions\BadRequestException;
use DDD\Infrastructure\Exceptions\ForbiddenException;
use DDD\Infrastructure\Exceptions\NotFoundException;
use DDD\Infrastructure\Services\DDDService;
use DDD\Infrastructure\Services\Service;
use DDD\Presentation\Mcp\Client\Agents\AgentFilesMCPPackage;
use DDD\Presentation\Mcp\Services\MCPToolExecutorService;
use stdClass;
use Throwable;

/**
 * The file search widget's reads (`FileSearchResults`): the stored search of a `findFiles` call of a conversation, and
 * the same search run again fresh. Both answer under the rights of the person VIEWING the widget, never those of the
 * agent or of the call: every hit is read again through its store's card read
 * ({@see AgentDriveStoresService::findFileCards()}, the viewer's rights) and a hit the viewer may not open is left
 * out and counted ({@see AgentFileSearchResult::$hiddenHitCount}). The caller checks that the viewer may read the
 * conversation first (the conversation routes do).
 */
class AgentFileSearchResultsService extends Service
{
    /** @var string The key of the search in the stored structured shape of a `findFiles` call */
    public const string STORED_SEARCH_KEY = 'fileSearch';

    /** @var string The tool whose calls the widget shows */
    public const string FIND_FILES_TOOL_NAME = 'findFiles';

    /**
     * The stored search of the `findFiles` call `$toolCallId` of the conversation, hits filtered for the viewer.
     *
     * @throws NotFoundException the conversation has no such call, or the call stored no search (another tool, a failed
     *         call, a search too large to keep: the widget offers "Search again")
     */
    public function findFileSearchResultOfToolCall(AIConversation $conversation, string $toolCallId): AgentFileSearchResult
    {
        $composedViewToolCallResult = $this->findStoredToolCallResult($conversation, $toolCallId);
        $agentFileSearchResult = $composedViewToolCallResult !== null ? $this->readStoredSearch($composedViewToolCallResult) : null;
        if ($agentFileSearchResult === null) {
            throw new NotFoundException('This conversation has no stored file search under this tool call id.');
        }
        return $this->filterHitsForViewerOfCall(
            $agentFileSearchResult,
            $this->findWidgetSelfHydrationKeyOfConversation($conversation),
            $this->buildViewerReadProvenance($conversation, $toolCallId)
        );
    }

    /**
     * The search of the `findFiles` call `$toolCallId` run again fresh with its arguments (no continuation, no first
     * page), as a direct call of the viewer in the conversation's agent space, hits filtered for the viewer. Nothing is
     * written into the conversation.
     *
     * @throws NotFoundException the call stored no search
     * @throws BadRequestException the search refused its arguments now (a place no longer mounted)
     */
    public function searchFilesAgain(AIConversation $conversation, string $toolCallId): AgentFileSearchResult
    {
        $composedViewToolCallResult = $this->findStoredToolCallResult($conversation, $toolCallId);
        $storedSearch = $composedViewToolCallResult !== null ? $this->readStoredSearch($composedViewToolCallResult) : null;
        if ($storedSearch === null) {
            throw new NotFoundException('This conversation has no stored file search under this tool call id.');
        }
        $toolResult = $this->runFindFilesAgain($conversation, $toolCallId, $storedSearch->searchArguments);
        if ($toolResult->isError) {
            throw new BadRequestException(trim($toolResult->content) !== '' ? trim($toolResult->content) : 'The search could not run again.');
        }
        $freshToolCallResult = ComposedViewToolCallResult::fromStoredValues($toolCallId, 'COMPLETED', $toolResult->content, $toolResult->bindableResult);
        $freshSearch = $this->readStoredSearch($freshToolCallResult);
        if ($freshSearch === null) {
            throw new BadRequestException('The search ran again but gave no result to show.');
        }
        return $this->filterHitsForViewerOfCall(
            $freshSearch,
            $this->findWidgetSelfHydrationKeyOfConversation($conversation),
            $this->buildViewerReadProvenance($conversation, $toolCallId)
        );
    }

    /**
     * The next page of ONE place of the `findFiles` call `$toolCallId`: its stored arguments with the continuation of
     * that place's set (as the set or the previous page answered it), run as a direct call of the viewer in the
     * conversation's agent space, hits filtered for the viewer. The answer holds that place's set only: a set's
     * continuation never pages another place. Nothing is written into the conversation.
     *
     * @throws NotFoundException the call stored no search
     * @throws BadRequestException the continuation is no continuation of this search (expired, another conversation)
     */
    public function findMoreHitsOfResultSet(AIConversation $conversation, string $toolCallId, string $continuation): AgentFileSearchResult
    {
        $composedViewToolCallResult = $this->findStoredToolCallResult($conversation, $toolCallId);
        $storedSearch = $composedViewToolCallResult !== null ? $this->readStoredSearch($composedViewToolCallResult) : null;
        if ($storedSearch === null) {
            throw new NotFoundException('This conversation has no stored file search under this tool call id.');
        }
        if (trim($continuation) === '') {
            throw new BadRequestException('The next page of a place needs the continuation of its set.');
        }
        $toolResult = $this->runFindFilesWithArguments($conversation, $toolCallId, [...$storedSearch->searchArguments->toToolArguments(), 'continuation' => trim($continuation)]);
        if ($toolResult->isError) {
            throw new BadRequestException(trim($toolResult->content) !== '' ? trim($toolResult->content) : 'The next page of this place could not be read.');
        }
        $freshToolCallResult = ComposedViewToolCallResult::fromStoredValues($toolCallId, 'COMPLETED', $toolResult->content, $toolResult->bindableResult);
        $nextPage = $this->readStoredSearch($freshToolCallResult);
        if ($nextPage === null) {
            throw new BadRequestException('The next page of this place gave no result to show.');
        }
        return $this->filterHitsForViewerOfCall(
            $nextPage,
            $this->findWidgetSelfHydrationKeyOfConversation($conversation),
            $this->buildViewerReadProvenance($conversation, $toolCallId)
        );
    }

    /**
     * Keeps the hits the viewer may open: per store one card read under the viewer's rights; the others are left out
     * and counted. The facts the read answers (name, path, size, date, state, open link) replace the stored ones, so a
     * renamed file shows its name of now; the search's own fields (rank class, passage, ranges) stay. Without the
     * viewer's call a hit of a connected drive (`external/<id>`) is only kept when its store's card read answers it
     * ({@see filterHitsForViewerOfCall()}).
     */
    public function filterHitsForViewer(AgentFileSearchResult $agentFileSearchResult, ?int $widgetSelfHydrationKey): AgentFileSearchResult
    {
        return $this->filterHitsForViewerOfCall($agentFileSearchResult, $widgetSelfHydrationKey, null);
    }

    /**
     * {@see filterHitsForViewer()} with the viewer's direct call in the conversation: a hit whose reference belongs to
     * a reference resolver (`external/<id>` of a connected drive) and that the card read did not answer is read once
     * more through the viewer's mounts ({@see findReadableFilesOfResolverReferences()}), so the owner of a connection
     * sees the hits of its drive; a viewer the connection does not reach still sees only the count.
     */
    public function filterHitsForViewerOfCall(
        AgentFileSearchResult $agentFileSearchResult,
        ?int $widgetSelfHydrationKey,
        ?AgentToolCallProvenance $viewerCallProvenance
    ): AgentFileSearchResult {
        /** @var AgentDriveStoresService $agentDriveStoresService */
        $agentDriveStoresService = DDDService::instance()->getService(AgentDriveStoresService::class);
        // the hits are read in the sets (a search stored before the sets gets them from its flat list)
        $agentFileSearchResult->withResultSetsOfFlatHits();
        if (!$agentFileSearchResult->resultSets->isEmpty()) {
            $agentFileSearchResult->hits = $agentFileSearchResult->resultSets->collectHits();
        }
        $referencesByStoreName = [];
        foreach ($agentFileSearchResult->hits->getElements() as $agentDriveFile) {
            if ($agentDriveFile->storeName !== '' && $agentDriveFile->reference !== '') {
                $referencesByStoreName[$agentDriveFile->storeName][] = $agentDriveFile->reference;
            }
        }
        $readableFilesByKey = [];
        foreach ($referencesByStoreName as $storeName => $references) {
            $readableFiles = $agentDriveStoresService->findFileCards((string)$storeName, array_values(array_unique($references)), $widgetSelfHydrationKey);
            foreach ($readableFiles->getElements() as $readableFile) {
                $readableFilesByKey[$storeName . "\n" . $readableFile->reference] = $readableFile;
            }
        }
        if ($viewerCallProvenance !== null) {
            $unansweredResolverHits = new AgentDriveFiles();
            foreach ($agentFileSearchResult->hits->getElements() as $agentDriveFile) {
                if (
                    $agentDriveFile->storeName !== ''
                    && !isset($readableFilesByKey[$agentDriveFile->storeName . "\n" . $agentDriveFile->reference])
                    && $agentDriveStoresService->isReferenceOfResolver($agentDriveFile->reference)
                ) {
                    $unansweredResolverHits->add($agentDriveFile);
                }
            }
            if (!$unansweredResolverHits->isEmpty()) {
                foreach ($this->findReadableFilesOfResolverReferences($unansweredResolverHits, $viewerCallProvenance)->getElements() as $readableFile) {
                    $readableFilesByKey[$readableFile->storeName . "\n" . $readableFile->reference] = $readableFile;
                }
            }
        }
        $viewerHits = new AgentDriveFiles();
        $hiddenHitCount = 0;
        $viewerHitsByObjectId = [];
        foreach ($agentFileSearchResult->hits->getElements() as $agentDriveFile) {
            $readableFile = $readableFilesByKey[$agentDriveFile->storeName . "\n" . $agentDriveFile->reference] ?? null;
            if ($readableFile === null) {
                $hiddenHitCount++;
                continue;
            }
            $viewerHit = $this->withFactsOfViewerRead($agentDriveFile, $readableFile);
            $viewerHits->add($viewerHit);
            $viewerHitsByObjectId[spl_object_id($agentDriveFile)] = $viewerHit;
        }
        // every set keeps the hits the viewer may open and counts the others
        foreach ($agentFileSearchResult->resultSets->getElements() as $agentDriveFindResultSet) {
            $setViewerHits = new AgentDriveFiles();
            $setHiddenHitCount = 0;
            foreach ($agentDriveFindResultSet->hits->getElements() as $agentDriveFile) {
                $viewerHit = $viewerHitsByObjectId[spl_object_id($agentDriveFile)] ?? null;
                if ($viewerHit === null) {
                    $setHiddenHitCount++;
                    continue;
                }
                $setViewerHits->add($viewerHit);
            }
            $agentDriveFindResultSet->hits = $setViewerHits;
            $agentDriveFindResultSet->hiddenHitCount = $setHiddenHitCount;
        }
        $agentFileSearchResult->hits = $viewerHits;
        $agentFileSearchResult->hiddenHitCount = $hiddenHitCount;
        return $agentFileSearchResult;
    }

    /**
     * The hits of resolver references (`external/<id>`) the viewer's call may read: each reference resolved against
     * the mounts of the viewer's call (a reference outside them is left out), then one read per store
     * ({@see AgentDriveStore::findDriveFiles()}, the call's rights: for a connected drive the connection's reach of the
     * viewer). A store that fails reads nothing (logged).
     */
    protected function findReadableFilesOfResolverReferences(AgentDriveFiles $resolverHits, AgentToolCallProvenance $viewerCallProvenance): AgentDriveFiles
    {
        /** @var AgentDriveStoresService $agentDriveStoresService */
        $agentDriveStoresService = DDDService::instance()->getService(AgentDriveStoresService::class);
        $readableFiles = new AgentDriveFiles();
        try {
            $viewerMounts = $agentDriveStoresService->findMountsOfCall($viewerCallProvenance);
        } catch (Throwable $throwable) {
            DDDService::instance()->getLogger()->warning('[AgentDrive] mounts of the file search viewer failed', ['reason' => $throwable->getMessage()]);
            return $readableFiles;
        }
        $drivePathsByStoreName = [];
        foreach ($resolverHits->getElements() as $resolverHit) {
            try {
                $agentDrivePath = $agentDriveStoresService->resolveDrivePath($viewerMounts, $resolverHit->reference, $viewerCallProvenance);
            } catch (BadRequestException|NotFoundException|ForbiddenException) {
                // the item lies in no drive the viewer's call mounts
                continue;
            } catch (Throwable $throwable) {
                DDDService::instance()->getLogger()->warning('[AgentDrive] a file search hit could not be resolved for the viewer', ['reference' => $resolverHit->reference, 'reason' => $throwable->getMessage()]);
                continue;
            }
            $storeName = $agentDrivePath->agentDriveMount?->storeName ?? '';
            if ($storeName === $resolverHit->storeName) {
                $drivePathsByStoreName[$storeName][] = $agentDrivePath;
            }
        }
        foreach ($drivePathsByStoreName as $storeName => $agentDrivePaths) {
            $agentDriveStore = $agentDriveStoresService->findDriveStoreByName((string)$storeName);
            if ($agentDriveStore === null) {
                continue;
            }
            try {
                foreach ($agentDriveStore->findDriveFiles($viewerCallProvenance, $agentDrivePaths)->getElements() as $readableFile) {
                    $readableFiles->add($readableFile);
                }
            } catch (Throwable $throwable) {
                DDDService::instance()->getLogger()->warning('[AgentDrive] file search hits of a connected drive failed', ['store' => $storeName, 'reason' => $throwable->getMessage()]);
            }
        }
        return $readableFiles;
    }

    /** The stored result of the call (status and structured shape), null when the conversation has no such call */
    protected function findStoredToolCallResult(AIConversation $conversation, string $toolCallId): ?ComposedViewToolCallResult
    {
        /** @var ComposedViewBindingResolutionService $composedViewBindingResolutionService */
        $composedViewBindingResolutionService = DDDService::instance()->getService(ComposedViewBindingResolutionService::class);
        return $composedViewBindingResolutionService->findToolCallResultOfConversation($conversation, $toolCallId);
    }

    /** Runs `findFiles` with the stored arguments as the viewer's direct call ({@see buildSearchAgainProvenance()}) */
    protected function runFindFilesAgain(AIConversation $conversation, string $toolCallId, AgentFileSearchArguments $agentFileSearchArguments): ToolResult
    {
        return $this->runFindFilesWithArguments($conversation, $toolCallId, $agentFileSearchArguments->toToolArguments());
    }

    /**
     * Runs `findFiles` with these tool arguments as the viewer's direct call ({@see buildSearchAgainProvenance()})
     *
     * @param array<string, mixed> $toolArguments
     */
    protected function runFindFilesWithArguments(AIConversation $conversation, string $toolCallId, array $toolArguments): ToolResult
    {
        /** @var MCPToolExecutorService $mCPToolExecutorService */
        $mCPToolExecutorService = DDDService::instance()->getService(MCPToolExecutorService::class);
        return $mCPToolExecutorService->execute(
            static::FIND_FILES_TOOL_NAME,
            $toolArguments,
            [$this->getFilesPackageClass()],
            ['conversationId' => $conversation->id ?? null, 'fileSearchAgainOfToolCallId' => $toolCallId],
            $this->buildSearchAgainProvenance($conversation, $toolCallId)
        );
    }

    /** The stored hit with the facts of the viewer's card read; the search's fields stay */
    protected function withFactsOfViewerRead(AgentDriveFile $storedHit, AgentDriveFile $readableFile): AgentDriveFile
    {
        $viewerHit = clone $storedHit;
        $viewerHit->name = $readableFile->name !== '' ? $readableFile->name : $storedHit->name;
        $viewerHit->path = $readableFile->path !== '' ? $readableFile->path : $storedHit->path;
        $viewerHit->isFolder = $readableFile->isFolder;
        $viewerHit->sizeBytes = $readableFile->sizeBytes ?? $storedHit->sizeBytes;
        $viewerHit->contentType = $readableFile->contentType ?? $storedHit->contentType;
        $viewerHit->modifiedAt = $readableFile->modifiedAt ?? $storedHit->modifiedAt;
        $viewerHit->state = $readableFile->state;
        $viewerHit->openLink = $readableFile->openLink;
        if ($viewerHit->name !== $storedHit->name) {
            // the marks were made for the old name
            $viewerHit->nameHighlights = null;
        }
        return $viewerHit;
    }

    /** The search kept in a call's structured shape, null for any other shape */
    protected function readStoredSearch(ComposedViewToolCallResult $composedViewToolCallResult): ?AgentFileSearchResult
    {
        if ($composedViewToolCallResult->resultIsUnusable || !$composedViewToolCallResult->hasBindableData || !is_array($composedViewToolCallResult->bindableData)) {
            return null;
        }
        $storedSearch = $composedViewToolCallResult->bindableData[static::STORED_SEARCH_KEY] ?? null;
        if (!is_array($storedSearch) || (!array_key_exists('hits', $storedSearch) && !array_key_exists('resultSets', $storedSearch))) {
            return null;
        }
        try {
            $storedSearchObject = json_decode((string)json_encode($storedSearch, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));
            if (!$storedSearchObject instanceof stdClass) {
                return null;
            }
            $agentFileSearchResult = new AgentFileSearchResult();
            $agentFileSearchResult->setPropertiesFromObject($storedSearchObject, false);
            $agentFileSearchResult->hiddenHitCount = 0;
            return $agentFileSearchResult->withResultSetsOfFlatHits();
        } catch (Throwable $throwable) {
            DDDService::instance()->getLogger()->warning('[AgentDrive] stored file search unreadable', ['reason' => $throwable->getMessage()]);
            return null;
        }
    }

    /**
     * The call of "Search again": a direct call of the viewer (no agent, no model) in the conversation's agent space,
     * naming the conversation, so the mounts are those of the conversation for the viewer. Only the widget shows its
     * answer ({@see AgentToolCallProvenance::$isReadByPersonOnly}): no first page of a single hit, no model rerank.
     */
    protected function buildSearchAgainProvenance(AIConversation $conversation, string $toolCallId): AgentToolCallProvenance
    {
        $agentSpace = isset($conversation->agentSpaceId) && $conversation->agentSpaceId !== null ? ($conversation->agentSpace ?? null) : null;
        $callProvenance = AgentToolCallProvenance::forDirectCallWithoutAgent($agentSpace);
        $callProvenance->toolName = static::FIND_FILES_TOOL_NAME;
        $callProvenance->conversationId = isset($conversation->id) ? (int)$conversation->id : null;
        $callProvenance->rootConversationId = $conversation->rootConversationId ?? $callProvenance->conversationId;
        $callProvenance->toolCallId = null;
        $callProvenance->isReadByPersonOnly = true;
        return $callProvenance;
    }

    /**
     * The viewer's call for the reads of the widget: the same direct call of the viewer as "Search again"
     * ({@see buildSearchAgainProvenance()}); it carries no conversation owner, so a store acts for the reading account.
     */
    protected function buildViewerReadProvenance(AIConversation $conversation, string $toolCallId): AgentToolCallProvenance
    {
        return $this->buildSearchAgainProvenance($conversation, $toolCallId);
    }

    /** The agent space key the conversation's widgets carry (the card reads take it), null at account level */
    protected function findWidgetSelfHydrationKeyOfConversation(AIConversation $conversation): ?int
    {
        return isset($conversation->agentSpaceId) && $conversation->agentSpaceId !== null ? (int)$conversation->agentSpaceId : null;
    }

    /** The package class `findFiles` runs in; an application whose files package is its own subclass overrides it */
    protected function getFilesPackageClass(): string
    {
        return AgentFilesMCPPackage::class;
    }
}
