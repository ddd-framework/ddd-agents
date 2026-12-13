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
        return $this->filterHitsForViewer($agentFileSearchResult, $this->findWidgetSelfHydrationKeyOfConversation($conversation));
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
        return $this->filterHitsForViewer($freshSearch, $this->findWidgetSelfHydrationKeyOfConversation($conversation));
    }

    /**
     * Keeps the hits the viewer may open: per store one card read under the viewer's rights; the others are left out
     * and counted. The facts the read answers (name, path, size, date, state, open link) replace the stored ones, so a
     * renamed file shows its name of now; the search's own fields (rank class, passage, ranges) stay.
     */
    public function filterHitsForViewer(AgentFileSearchResult $agentFileSearchResult, ?int $widgetSelfHydrationKey): AgentFileSearchResult
    {
        /** @var AgentDriveStoresService $agentDriveStoresService */
        $agentDriveStoresService = DDDService::instance()->getService(AgentDriveStoresService::class);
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
        $viewerHits = new AgentDriveFiles();
        $hiddenHitCount = 0;
        foreach ($agentFileSearchResult->hits->getElements() as $agentDriveFile) {
            $readableFile = $readableFilesByKey[$agentDriveFile->storeName . "\n" . $agentDriveFile->reference] ?? null;
            if ($readableFile === null) {
                $hiddenHitCount++;
                continue;
            }
            $viewerHit = $this->withFactsOfViewerRead($agentDriveFile, $readableFile);
            $viewerHits->add($viewerHit);
        }
        $agentFileSearchResult->hits = $viewerHits;
        $agentFileSearchResult->hiddenHitCount = $hiddenHitCount;
        return $agentFileSearchResult;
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
        /** @var MCPToolExecutorService $mCPToolExecutorService */
        $mCPToolExecutorService = DDDService::instance()->getService(MCPToolExecutorService::class);
        return $mCPToolExecutorService->execute(
            static::FIND_FILES_TOOL_NAME,
            $agentFileSearchArguments->toToolArguments(),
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
        if (!is_array($storedSearch) || !array_key_exists('hits', $storedSearch)) {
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
            return $agentFileSearchResult;
        } catch (Throwable $throwable) {
            DDDService::instance()->getLogger()->warning('[AgentDrive] stored file search unreadable', ['reason' => $throwable->getMessage()]);
            return null;
        }
    }

    /**
     * The call of "Search again": a direct call of the viewer (no agent, no model) in the conversation's agent space,
     * naming the conversation, so the mounts are those of the conversation for the viewer.
     */
    protected function buildSearchAgainProvenance(AIConversation $conversation, string $toolCallId): AgentToolCallProvenance
    {
        $agentSpace = isset($conversation->agentSpaceId) && $conversation->agentSpaceId !== null ? ($conversation->agentSpace ?? null) : null;
        $callProvenance = AgentToolCallProvenance::forDirectCallWithoutAgent($agentSpace);
        $callProvenance->toolName = static::FIND_FILES_TOOL_NAME;
        $callProvenance->conversationId = isset($conversation->id) ? (int)$conversation->id : null;
        $callProvenance->rootConversationId = $conversation->rootConversationId ?? $callProvenance->conversationId;
        $callProvenance->toolCallId = null;
        return $callProvenance;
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
