<?php

declare(strict_types=1);

namespace DDD\Domain\AI\Services\Connections;

use DDD\Infrastructure\Untrusted\UnsafeNameCharacters;
use DDD\Infrastructure\Services\DDDService;
use DDD\Domain\AI\Entities\Connections\AgentConnectionScopeBoundary;
use DDD\Domain\AI\Entities\Connections\Adapters\AgentConnectionDriveChanges;
use DDD\Domain\AI\Entities\Connections\Adapters\AgentConnectionDriveItem;
use DDD\Domain\AI\Entities\Connections\Adapters\AgentConnectionDriveItems;
use DDD\Domain\AI\Entities\Connections\AgentConnection;
use DDD\Domain\AI\Exceptions\Connections\AgentConnectionRefusedException;
use DDD\Domain\AI\Libs\Connections\AgentConnectionDriveSearchContinuation;
use DDD\Domain\AI\Libs\Connections\AgentConnectionDriveSearchFilters;
use DDD\Domain\AI\Services\Connections\Adapters\DriveAgentConnectionAdapter;
use DDD\Domain\AI\Services\Connections\Adapters\MyDriveSearchingDriveAgentConnectionAdapter;

/**
 * The roots of a drive connection, enforced on every operation for every release way (the agent's own identity
 * included): list, search, get, download, the change feed. The roots of one reach are the FOLDER boundaries of the
 * connection and of the release it is reached through ({@see AgentConnectionAccess::getAllowedBoundaryValues()}); no
 * root = nothing is visible (never the whole drive).
 *
 * An item is inside when a walk up its parents reaches a root (a provider's "in parents" matches direct parents
 * only). Search runs over the token's corpus and keeps a hit only after that walk, paging on until the page is full;
 * its answer carries a continuation over the filtered hits ({@see searchInsideRoots()}).
 */
class AgentConnectionDriveScopeService
{
    public const string BOUNDARY_KIND_FOLDER = AgentConnectionScopeBoundary::KIND_FOLDER;

    /** @var int a walk never climbs further (a cycle or a very deep tree is refused) */
    public const int MAXIMUM_ANCESTRY_DEPTH = 40;

    public const int MAXIMUM_SEARCH_PAGES = 10;

    /** @var int the size of a provider page of a search; a continuation's position counts inside a page of this size */
    public const int SEARCH_PAGE_SIZE = 100;

    /** @var array<string, bool> per access fingerprint and item id: inside the roots */
    protected array $insideByKey = [];

    /** @var array<string, bool> per access fingerprint and root: the root is a shared drive */
    protected array $sharedDriveRootByScope = [];

    /** @var int a search reads the folder tree below its roots with at most this many listing calls … */
    public const int MAXIMUM_TREE_LISTING_CALLS = 40;

    /** @var int … and at most this many folders; a larger tree falls back to the walk per hit */
    public const int MAXIMUM_TREE_FOLDERS = 400;

    /** @var array<string, array<string, true>|false> per walk scope: every folder id below the roots (and the roots), false = too large */
    protected array $folderTreeByScope = [];

    /**
     * @var int|null When the running search must end (an `hrtime(true)` value), set around one search by the caller
     *     ({@see setSearchDeadlineHr()}); null: no deadline
     */
    protected ?int $searchDeadlineHr = null;

    /** @var bool The last walk up the parents stopped at the deadline (read and cleared by {@see searchInsideRoots()}) */
    protected bool $isWalkCutByDeadline = false;

    /**
     * Sets when the searches of {@see searchInsideRoots()} end (an `hrtime(true)` value; null: no deadline) and returns
     * the value before, which the caller puts back in `finally`. A search that reaches it stops between two provider
     * reads, answers the hits it has with a continuation behind the last item it checked and marks the answer
     * {@see AgentConnectionDriveItems::$isCutByDeadline}; a folder tree it was reading is not remembered.
     */
    public function setSearchDeadlineHr(?int $searchDeadlineHr): ?int
    {
        $searchDeadlineHrBefore = $this->searchDeadlineHr;
        $this->searchDeadlineHr = $searchDeadlineHr;
        return $searchDeadlineHrBefore;
    }

    /** Whether the deadline of {@see setSearchDeadlineHr()} has passed */
    public function isSearchDeadlinePassed(): bool
    {
        return $this->searchDeadlineHr !== null && hrtime(true) >= $this->searchDeadlineHr;
    }

    /** @return string[] the roots of this reach; empty = nothing visible */
    public function findRootIds(AgentConnection $agentConnection, AgentConnectionAccess $agentConnectionAccess): array
    {
        return $agentConnectionAccess->getAllowedBoundaryValues($agentConnection, static::BOUNDARY_KIND_FOLDER) ?? [];
    }

    /** @throws AgentConnectionRefusedException */
    public function requireRootIds(AgentConnection $agentConnection, AgentConnectionAccess $agentConnectionAccess): array
    {
        $rootIds = $this->findRootIds($agentConnection, $agentConnectionAccess);
        if ($rootIds === []) {
            throw new AgentConnectionRefusedException(UnsafeNameCharacters::escapeUnsafeNameCharacters(sprintf('No folder of "%s" is released here; a person who manages the connection adds one as a root.', $agentConnection->getLabel())));
        }
        return $rootIds;
    }

    public function isInsideRoots(DriveAgentConnectionAdapter $driveAdapter, AgentConnection $agentConnection, AgentConnectionAccess $agentConnectionAccess, AgentConnectionDriveItem $driveItem): bool
    {
        $rootIds = $this->findRootIds($agentConnection, $agentConnectionAccess);
        if ($rootIds === []) {
            return false;
        }
        return $this->walkReachesRoot($driveAdapter, $rootIds, $agentConnectionAccess->fingerprint($agentConnection), $driveItem);
    }

    /**
     * The walk up the parents of `$driveItem` until one of `$rootIds`. `$walkScope` keys the remembered walks: the
     * reach's fingerprint, or that plus one root when only that root counts. An id of `$knownInsideItemIds` (folders the
     * caller already knows inside these roots) ends the walk as inside at once; such a walk is never remembered, so a
     * caller's stale knowledge cannot answer a later check.
     *
     * @param string[] $rootIds
     * @param string[] $knownInsideItemIds
     */
    protected function walkReachesRoot(DriveAgentConnectionAdapter $driveAdapter, array $rootIds, string $walkScope, AgentConnectionDriveItem $driveItem, array $knownInsideItemIds = []): bool
    {
        $visitedIds = [];
        $currentItem = $driveItem;
        for ($depth = 0; $depth < static::MAXIMUM_ANCESTRY_DEPTH; $depth++) {
            $cacheKey = $walkScope . ':' . $currentItem->itemId;
            if (isset($this->insideByKey[$cacheKey])) {
                return $this->remember($walkScope, $visitedIds, $this->insideByKey[$cacheKey]);
            }
            if (in_array($currentItem->itemId, $rootIds, true)) {
                return $this->remember($walkScope, [...$visitedIds, $currentItem->itemId], true);
            }
            if (in_array($currentItem->itemId, $knownInsideItemIds, true)) {
                return true;
            }
            $visitedIds[] = $currentItem->itemId;
            $parentId = $currentItem->parentIds[0] ?? null;
            if ($parentId === null || in_array($parentId, $visitedIds, true)) {
                return $this->remember($walkScope, $visitedIds, false);
            }
            if (in_array($parentId, $rootIds, true)) {
                return $this->remember($walkScope, $visitedIds, true);
            }
            if (in_array($parentId, $knownInsideItemIds, true)) {
                return true;
            }
            if ($this->isSearchDeadlinePassed()) {
                // no provider read past the deadline: the item counts as outside, nothing is remembered
                $this->isWalkCutByDeadline = true;
                return false;
            }
            try {
                $currentItem = $driveAdapter->getDriveItem($parentId);
            } catch (AgentConnectionRefusedException) {
                // a parent the token cannot read (the top of a drive, a folder of someone else): the walk ends outside
                return $this->remember($walkScope, $visitedIds, false);
            }
        }
        return $this->remember($walkScope, $visitedIds, false);
    }

    /**
     * The item and every folder above it, nearest first (the first parent of each, as the walk to the roots reads it),
     * up to {@see MAXIMUM_ANCESTRY_DEPTH}; a parent the token cannot read ends the chain. The places of a write are the
     * roots among these ids ({@see AgentConnectionDrivePlaceLevelsService}).
     *
     * @return string[]
     * @throws AgentConnectionRefusedException the item itself cannot be read
     */
    public function findItemAndAncestorIds(DriveAgentConnectionAdapter $driveAdapter, string $itemId): array
    {
        $currentItem = $driveAdapter->getDriveItem($itemId);
        $itemAndAncestorIds = [$currentItem->itemId];
        for ($depth = 0; $depth < static::MAXIMUM_ANCESTRY_DEPTH; $depth++) {
            $parentId = $currentItem->parentIds[0] ?? null;
            if ($parentId === null || $parentId === '' || in_array($parentId, $itemAndAncestorIds, true)) {
                break;
            }
            $itemAndAncestorIds[] = $parentId;
            try {
                $currentItem = $driveAdapter->getDriveItem($parentId);
            } catch (AgentConnectionRefusedException) {
                // the top of a drive or a folder of someone else: the chain ends with the id of the unreadable parent
                break;
            }
        }
        return $itemAndAncestorIds;
    }

    /** @throws AgentConnectionRefusedException */
    public function requireItemInsideRoots(DriveAgentConnectionAdapter $driveAdapter, AgentConnection $agentConnection, AgentConnectionAccess $agentConnectionAccess, string $itemId): AgentConnectionDriveItem
    {
        $this->requireRootIds($agentConnection, $agentConnectionAccess);
        $driveItem = $driveAdapter->getDriveItem($itemId);
        if (!$this->isInsideRoots($driveAdapter, $agentConnection, $agentConnectionAccess, $driveItem)) {
            throw new AgentConnectionRefusedException(UnsafeNameCharacters::escapeUnsafeNameCharacters(sprintf('The item %s lies outside the folders released for "%s".', $itemId, $agentConnection->getLabel())));
        }
        return $driveItem;
    }

    /** The children of a folder inside the roots (the folder itself must be inside) */
    public function listFolderInsideRoots(DriveAgentConnectionAdapter $driveAdapter, AgentConnection $agentConnection, AgentConnectionAccess $agentConnectionAccess, string $folderId, ?string $pageToken, int $pageSize): AgentConnectionDriveItems
    {
        $this->requireItemInsideRoots($driveAdapter, $agentConnection, $agentConnectionAccess, $folderId);
        return $driveAdapter->listFolderChildren($folderId, $pageToken, $pageSize);
    }

    /**
     * A search over the corpus, hits kept only inside the roots, paging on until `$maximumResults`, the last page or
     * {@see MAXIMUM_SEARCH_PAGES} provider pages. The answer's `nextPageToken` is an opaque continuation (the provider's
     * page token and the position inside that page) when more hits may follow, null at the end: passed back as
     * `$continuation`, the search goes on behind the last hit, so a caller pages over the FILTERED hits without a gap
     * or a repeat.
     *
     * @param string|null $continuation the `nextPageToken` of the previous answer of the same search; null = from the start
     * @param string|null $onlyRootItemId keeps only hits below this root (it must be a root of the reach); a shared
     * drive as the root is searched alone ({@see DriveAgentConnectionAdapter::searchDriveItemsInSharedDrive()}); the
     * whole My Drive as the only root searched (named here, or the one root of the reach) over the account's own drive
     * only, where the adapter can ({@see MyDriveSearchingDriveAgentConnectionAdapter})
     * @param string[] $knownInsideItemIds folders the caller already knows inside the roots searched: a walk that meets
     * one ends as inside at once
     * @param AgentConnectionDriveSearchFilters|null $searchFilters the one filter set; empty = none (the words alone)
     * @throws AgentConnectionRefusedException
     */
    public function searchInsideRoots(
        DriveAgentConnectionAdapter $driveAdapter,
        AgentConnection $agentConnection,
        AgentConnectionAccess $agentConnectionAccess,
        string $query,
        int $maximumResults,
        ?string $continuation = null,
        ?string $onlyRootItemId = null,
        array $knownInsideItemIds = [],
        ?AgentConnectionDriveSearchFilters $searchFilters = null
    ): AgentConnectionDriveItems {
        $rootIds = $this->requireRootIds($agentConnection, $agentConnectionAccess);
        $searchFilters = $searchFilters !== null && !$searchFilters->isEmpty() ? $searchFilters : null;
        $walkScope = $agentConnectionAccess->fingerprint($agentConnection);
        $sharedDriveId = null;
        if ($onlyRootItemId !== null) {
            if (!in_array($onlyRootItemId, $rootIds, true)) {
                throw new AgentConnectionRefusedException(UnsafeNameCharacters::escapeUnsafeNameCharacters(sprintf('The folder %s is no released root of "%s".', $onlyRootItemId, $agentConnection->getLabel())));
            }
            $rootIds = [$onlyRootItemId];
            // the walks to this one root are remembered apart from the walks to any root of the reach
            $walkScope .= ':root:' . $onlyRootItemId;
            $sharedDriveId = $this->isSharedDriveRoot($driveAdapter, $walkScope, $onlyRootItemId) ? $onlyRootItemId : null;
        }
        // the whole My Drive alone: its own corpus, never the items of the shared drives
        $myDriveRootId = $sharedDriveId === null && count($rootIds) === 1 && $driveAdapter instanceof MyDriveSearchingDriveAgentConnectionAdapter
            && $this->isMyDriveRuleRoot($agentConnection, $rootIds[0]) ? $rootIds[0] : null;
        // a continuation belongs to its words AND its filters
        $searchKey = AgentConnectionDriveSearchContinuation::keyOfSearch((int)$agentConnection->id, $searchFilters === null ? $query : $query . '|' . json_encode(get_object_vars($searchFilters)), $onlyRootItemId);
        $searchContinuation = AgentConnectionDriveSearchContinuation::fromToken($continuation, $searchKey);
        $pageToken = $searchContinuation->pageToken;
        $positionInPage = $searchContinuation->positionInPage;
        $insideItems = AgentConnectionDriveItems::newInstance();
        // a search runs over the whole account: a hit outside the roots costs a walk of provider reads up its parents
        // (30 s for a common word). A small tree below the roots is read once instead; a hit is then inside exactly
        // when it is a root or its parent is a folder of that tree, without one more provider read.
        $folderTree = $sharedDriveId === null ? $this->findFolderTreeOfRoots($driveAdapter, $rootIds, $walkScope) : null;
        for ($pageNumber = 0; $pageNumber < static::MAXIMUM_SEARCH_PAGES; $pageNumber++) {
            if ($this->isSearchDeadlinePassed()) {
                // no provider round trip past the deadline, the first page included
                $insideItems->nextPageToken = (new AgentConnectionDriveSearchContinuation($pageToken, $positionInPage, $searchKey))->toToken();
                $insideItems->isCutByDeadline = true;
                return $insideItems;
            }
            $pageItems = match (true) {
                $myDriveRootId !== null && $driveAdapter instanceof MyDriveSearchingDriveAgentConnectionAdapter => $driveAdapter->searchDriveItemsInMyDrive($query, $pageToken, static::SEARCH_PAGE_SIZE, $searchFilters),
                $searchFilters !== null => $driveAdapter->searchDriveItemsWithFilters($query, $pageToken, static::SEARCH_PAGE_SIZE, $searchFilters, $sharedDriveId),
                $sharedDriveId !== null => $driveAdapter->searchDriveItemsInSharedDrive($sharedDriveId, $query, $pageToken, static::SEARCH_PAGE_SIZE),
                default => $driveAdapter->searchDriveItems($query, $pageToken, static::SEARCH_PAGE_SIZE),
            };
            $pageElements = array_values($pageItems->getElements());
            $pageElementCount = count($pageElements);
            for ($elementIndex = $positionInPage; $elementIndex < $pageElementCount; $elementIndex++) {
                $driveItem = $pageElements[$elementIndex];
                if ($folderTree === null && $this->isSearchDeadlinePassed()) {
                    // a walk per hit costs provider reads: the deadline ends the search here, the next page starts at this item
                    $insideItems->nextPageToken = (new AgentConnectionDriveSearchContinuation($pageToken, $elementIndex, $searchKey))->toToken();
                    $insideItems->isCutByDeadline = true;
                    return $insideItems;
                }
                // every item of a shared drive lies below that drive's root
                $this->isWalkCutByDeadline = false;
                $isInside = $folderTree !== null
                    ? $this->isInsideFolderTree($folderTree, $rootIds, $driveItem)
                    : (($sharedDriveId !== null && $driveItem->driveId === $sharedDriveId)
                        || $this->walkReachesRoot($driveAdapter, $rootIds, $walkScope, $driveItem, $knownInsideItemIds));
                if ($this->isWalkCutByDeadline) {
                    // the walk of this item stopped at the deadline: the next page starts at this item
                    $this->isWalkCutByDeadline = false;
                    $insideItems->nextPageToken = (new AgentConnectionDriveSearchContinuation($pageToken, $elementIndex, $searchKey))->toToken();
                    $insideItems->isCutByDeadline = true;
                    return $insideItems;
                }
                if (!$isInside) {
                    continue;
                }
                $insideItems->continuationTokensBeforeItems[] = (new AgentConnectionDriveSearchContinuation($pageToken, $elementIndex, $searchKey))->toToken();
                $insideItems->add($driveItem);
                if ($insideItems->count() >= $maximumResults) {
                    if ($elementIndex + 1 < $pageElementCount) {
                        $insideItems->nextPageToken = (new AgentConnectionDriveSearchContinuation($pageToken, $elementIndex + 1, $searchKey))->toToken();
                    } elseif ($pageItems->nextPageToken !== null) {
                        $insideItems->nextPageToken = (new AgentConnectionDriveSearchContinuation($pageItems->nextPageToken, 0, $searchKey))->toToken();
                    }
                    return $insideItems;
                }
            }
            $positionInPage = 0;
            $pageToken = $pageItems->nextPageToken;
            if ($pageToken === null) {
                return $insideItems;
            }
        }
        // the page limit of one call ended it: the caller goes on from the next provider page
        $insideItems->nextPageToken = (new AgentConnectionDriveSearchContinuation($pageToken, 0, $searchKey))->toToken();
        return $insideItems;
    }

    /**
     * Every folder below `$rootIds` and the roots themselves, read breadth first by listing; null when the tree needs
     * more than {@see MAXIMUM_TREE_LISTING_CALLS} listings or holds more than {@see MAXIMUM_TREE_FOLDERS} folders (the
     * search then walks per hit). Remembered per walk scope until {@see forgetWalks()}.
     *
     * @param string[] $rootIds
     * @return array<string, true>|null
     */
    protected function findFolderTreeOfRoots(DriveAgentConnectionAdapter $driveAdapter, array $rootIds, string $walkScope): ?array
    {
        if (isset($this->folderTreeByScope[$walkScope])) {
            return $this->folderTreeByScope[$walkScope] === false ? null : $this->folderTreeByScope[$walkScope];
        }
        $folderIds = array_fill_keys($rootIds, true);
        $pendingFolderIds = $rootIds;
        $listingCalls = 0;
        while ($pendingFolderIds !== []) {
            $folderId = array_shift($pendingFolderIds);
            $pageToken = null;
            do {
                if ($this->isSearchDeadlinePassed()) {
                    // past the deadline: the walk per hit decides (and stops at the deadline itself); not remembered
                    return null;
                }
                if (++$listingCalls > static::MAXIMUM_TREE_LISTING_CALLS) {
                    $this->folderTreeByScope[$walkScope] = false;
                    return null;
                }
                try {
                    $children = $driveAdapter->listFolderChildren($folderId, $pageToken, static::SEARCH_PAGE_SIZE);
                } catch (AgentConnectionRefusedException) {
                    // a root the token cannot list: the walk per hit decides, as before
                    $this->folderTreeByScope[$walkScope] = false;
                    return null;
                }
                foreach ($children->getElements() as $childItem) {
                    if ($childItem->isFolder() && !isset($folderIds[$childItem->itemId])) {
                        $folderIds[$childItem->itemId] = true;
                        $pendingFolderIds[] = $childItem->itemId;
                    }
                }
                if (count($folderIds) > static::MAXIMUM_TREE_FOLDERS) {
                    $this->folderTreeByScope[$walkScope] = false;
                    return null;
                }
                $pageToken = $children->nextPageToken;
            } while ($pageToken !== null);
        }
        $this->folderTreeByScope[$walkScope] = $folderIds;
        return $folderIds;
    }

    /**
     * @param array<string, true> $folderTree
     * @param string[] $rootIds
     */
    protected function isInsideFolderTree(array $folderTree, array $rootIds, AgentConnectionDriveItem $driveItem): bool
    {
        if (in_array($driveItem->itemId, $rootIds, true)) {
            return true;
        }
        foreach ($driveItem->parentIds as $parentId) {
            if (isset($folderTree[$parentId])) {
                return true;
            }
        }
        return false;
    }

    /** Whether a root is a shared drive itself (the root item's id is its drive's id); asked once per reach and root */
    protected function isSharedDriveRoot(DriveAgentConnectionAdapter $driveAdapter, string $walkScope, string $rootItemId): bool
    {
        if (!isset($this->sharedDriveRootByScope[$walkScope])) {
            $rootItem = $driveAdapter->getDriveItem($rootItemId);
            $this->sharedDriveRootByScope[$walkScope] = $rootItem->driveId !== null && $rootItem->driveId === $rootItem->itemId;
        }
        return $this->sharedDriveRootByScope[$walkScope];
    }

    /**
     * Whether a root is the account's whole My Drive as the connection's rule root MY_DRIVE stands for it (resolved and
     * remembered by {@see AgentConnectionDriveRootRulesService}, as the roots of the reach were); a connection without
     * that rule asks nothing
     */
    protected function isMyDriveRuleRoot(AgentConnection $agentConnection, string $rootItemId): bool
    {
        if (!in_array(AgentConnectionScopeBoundary::FOLDER_RULE_MY_DRIVE, $agentConnection->getScopeBoundaryValues(AgentConnectionScopeBoundary::KIND_FOLDER_RULE), true)) {
            return false;
        }
        /** @var AgentConnectionDriveRootRulesService $agentConnectionDriveRootRulesService */
        $agentConnectionDriveRootRulesService = DDDService::instance()->getService(AgentConnectionDriveRootRulesService::class);
        return in_array($rootItemId, $agentConnectionDriveRootRulesService->resolveRuleItemIds($agentConnection, [AgentConnectionDriveRootRulesService::RULE_MY_DRIVE]), true);
    }

    /** The change feed narrowed to the roots: a changed item outside them counts as removed (moved out) */
    public function filterChangesToRoots(DriveAgentConnectionAdapter $driveAdapter, AgentConnection $agentConnection, AgentConnectionAccess $agentConnectionAccess, AgentConnectionDriveChanges $driveChanges): AgentConnectionDriveChanges
    {
        $filteredChanges = AgentConnectionDriveChanges::newInstance();
        $filteredChanges->removedItemIds = $driveChanges->removedItemIds;
        $filteredChanges->nextPageToken = $driveChanges->nextPageToken;
        $filteredChanges->newStartPageToken = $driveChanges->newStartPageToken;
        foreach ($driveChanges->changedItems->getElements() as $driveItem) {
            if ($this->isInsideRoots($driveAdapter, $agentConnection, $agentConnectionAccess, $driveItem)) {
                $filteredChanges->changedItems->add($driveItem);
                continue;
            }
            $filteredChanges->removedItemIds[] = $driveItem->itemId;
        }
        return $filteredChanges;
    }

    /** Forgets every walk (roots, releases or the tree changed) */
    public function forgetWalks(): void
    {
        $this->insideByKey = [];
        $this->sharedDriveRootByScope = [];
        $this->folderTreeByScope = [];
        /** @var AgentConnectionDriveRootRulesService $agentConnectionDriveRootRulesService */
        $agentConnectionDriveRootRulesService = DDDService::instance()->getService(AgentConnectionDriveRootRulesService::class);
        $agentConnectionDriveRootRulesService->forgetResolutions();
    }

    /** @param string[] $itemIds */
    protected function remember(string $fingerprint, array $itemIds, bool $isInside): bool
    {
        if (count($this->insideByKey) > 5000) {
            $this->insideByKey = [];
        }
        foreach ($itemIds as $itemId) {
            $this->insideByKey[$fingerprint . ':' . $itemId] = $isInside;
        }
        return $isInside;
    }
}
