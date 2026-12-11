<?php

declare(strict_types=1);

namespace DDD\Domain\AI\Services\Connections;

use DDD\Domain\AI\Entities\Connections\Adapters\AgentConnectionDriveItem;
use DDD\Domain\AI\Entities\Connections\AgentConnection;
use DDD\Domain\AI\Entities\Connections\AgentConnectionDriveRoot;
use DDD\Domain\AI\Entities\Connections\AgentConnectionDriveRoots;
use DDD\Domain\AI\Libs\Caches\AgentDatabaseScopeCacheKeys;
use DDD\Domain\AI\Services\Connections\Adapters\DriveAgentConnectionAdapter;
use DDD\Infrastructure\Base\DateTime\DateTime;
use DDD\Infrastructure\Cache\Cache;
use DDD\Infrastructure\Services\DDDService;
use Throwable;

/**
 * Where the roots of a drive connection lie, for a person's screen ({@see AgentConnectionDriveRoot::$path},
 * {@see AgentConnectionDriveRoot::$section}, {@see AgentConnectionDriveRoot::$lastCheckedAt}). Since 0.25.0.
 *
 * - **Path:** the names from the drive's top down to the root's item, read through the parent chain of the item at the
 *   provider ("My Drive › Marketing › Flyer", "Sales drive › Offers", "Shared with me › Plans"). A resolved path and
 *   section are kept per connection and item in the shared cache for {@see PLACE_TTL_SECONDS} (one entry per
 *   connection, {@see getPlacesCache()}), so a drive answer within that time asks the provider nothing; each item read
 *   is also remembered in this process for {@see RESOLUTION_TTL_SECONDS}, like the id of My Drive's top folder
 *   ({@see AgentConnectionDriveRootRulesService::findMyDriveItemIdOfConnection()}). A cache that refuses leaves only
 *   the memory of the process. A provider error (of the item or of a parent, also a transient one) leaves path and
 *   section unresolved and is never kept; it never fails the answer.
 * - **Section:** MY_DRIVE (the chain ends at the top folder of the account's own drive), SHARED_DRIVE (the item lies in a
 *   shared drive), SHARED_WITH_ME (the chain ends at a folder without a parent that the account does not own: shared
 *   with it by someone else). The rule MY_DRIVE is MY_DRIVE, the rules ALL_SHARED_DRIVES and WHOLE_ACCOUNT have none;
 *   without an answer of the provider a root of kind SHARED_DRIVE is still SHARED_DRIVE, any other none.
 * - **Last check:** when the provider last confirmed the root (the check of the roots,
 *   {@see AgentConnectionDriveReleasesService::markLostRoots()}, or a read of its path). Kept in the same cache group
 *   for {@see LAST_CHECKED_TTL_SECONDS}, never in a column: null when not known. A path served from the cache is no new
 *   check: the last check stays the one of the read that resolved it.
 */
class AgentConnectionDriveRootPathsService
{
    public const int RESOLUTION_TTL_SECONDS = AgentConnectionDriveRootRulesService::RESOLUTION_TTL_SECONDS;

    /** @var int how long a resolved path and section are kept in the shared cache (10 minutes) */
    public const int PLACE_TTL_SECONDS = 600;

    /** @var int how long the time of the last check is kept (30 days) */
    public const int LAST_CHECKED_TTL_SECONDS = 2592000;

    /** @var int the parent chain is read up to this many levels (a deeper root shows its innermost levels) */
    public const int MAXIMUM_PATH_DEPTH = 20;

    public const string PATH_SEPARATOR = ' › ';

    /** @var string the first part of the path of a root that someone else shared with the account */
    public const string SHARED_WITH_ME_NAME = 'Shared with me';

    /** @var array<string, array{readAt: int, item: AgentConnectionDriveItem}> items read per connection id and item id */
    protected array $itemsByKey = [];

    /**
     * Fills path, section and last check of every root (the drive answer). Asks the provider only for the active roots
     * of a usable connection, and at most once per item and connection within {@see RESOLUTION_TTL_SECONDS}.
     */
    public function describeRoots(AgentConnection $agentConnection, AgentConnectionDriveRoots $agentConnectionDriveRoots): void
    {
        $driveAdapter = null;
        $adapterLookedUp = false;
        $cachedPlaces = null;
        $placesChanged = false;
        foreach ($agentConnectionDriveRoots->getElements() as $agentConnectionDriveRoot) {
            $agentConnectionDriveRoot->section = static::findSectionOfStoredKind($agentConnectionDriveRoot);
            $agentConnectionDriveRoot->path = (string)$agentConnectionDriveRoot->rootKind === AgentConnectionDriveRoot::KIND_MY_DRIVE
                ? AgentConnectionDriveRootRulesService::MY_DRIVE_NAME
                : null;
            if (!AgentConnectionDriveRootRulesService::isRuleRoot($agentConnectionDriveRoot) && $agentConnectionDriveRoot->isActive()
                && (string)$agentConnectionDriveRoot->itemId !== '' && $agentConnection->isUsable()) {
                $itemId = (string)$agentConnectionDriveRoot->itemId;
                $cachedPlaces ??= $this->readCachedPlaces($agentConnection);
                $cachedPlace = $cachedPlaces[$itemId] ?? null;
                if ($cachedPlace !== null && time() - $cachedPlace['resolvedAt'] < static::PLACE_TTL_SECONDS) {
                    $agentConnectionDriveRoot->path = $cachedPlace['path'];
                    $agentConnectionDriveRoot->section = $cachedPlace['section'] ?? static::findSectionOfStoredKind($agentConnectionDriveRoot);
                } else {
                    if (!$adapterLookedUp) {
                        $driveAdapter = $this->findDriveAdapter($agentConnection);
                        $adapterLookedUp = true;
                    }
                    if ($driveAdapter !== null && $this->applyPlaceOfRoot($agentConnection, $driveAdapter, $agentConnectionDriveRoot)) {
                        $cachedPlaces[$itemId] = [
                            'path' => (string)$agentConnectionDriveRoot->path,
                            'section' => $agentConnectionDriveRoot->section,
                            'resolvedAt' => time(),
                        ];
                        $placesChanged = true;
                    }
                }
            }
            $agentConnectionDriveRoot->lastCheckedAt ??= $this->findLastCheckedAt($agentConnectionDriveRoot);
        }
        if ($placesChanged) {
            $this->writeCachedPlaces($agentConnection, $cachedPlaces);
        }
    }

    /**
     * The section a root has by its stored kind alone: a rule MY_DRIVE is MY_DRIVE, a shared drive SHARED_DRIVE; null
     * for everything else (a folder needs the provider)
     */
    public static function findSectionOfStoredKind(AgentConnectionDriveRoot $agentConnectionDriveRoot): ?string
    {
        return match ((string)$agentConnectionDriveRoot->rootKind) {
            AgentConnectionDriveRoot::KIND_MY_DRIVE => AgentConnectionDriveRoot::SECTION_MY_DRIVE,
            AgentConnectionDriveRoot::KIND_SHARED_DRIVE => AgentConnectionDriveRoot::SECTION_SHARED_DRIVE,
            default => null,
        };
    }

    /** Notes that the provider confirmed the root now (or at `$checkedAt`); a cache that cannot be written is skipped */
    public function markRootChecked(AgentConnectionDriveRoot $agentConnectionDriveRoot, ?DateTime $checkedAt = null): void
    {
        $checkedAt ??= new DateTime();
        $agentConnectionDriveRoot->lastCheckedAt = $checkedAt;
        if (!isset($agentConnectionDriveRoot->id)) {
            return;
        }
        try {
            $this->getPlacesCache()->set($this->getLastCheckedKey($agentConnectionDriveRoot), $checkedAt->getTimestamp(), static::LAST_CHECKED_TTL_SECONDS);
        } catch (Throwable $cacheFailure) {
            DDDService::instance()->getLogger()->info('[AgentConnectionDriveRootPaths] last check not kept', [
                'driveRootId' => $agentConnectionDriveRoot->id,
                'reason' => mb_substr($cacheFailure->getMessage(), 0, 300),
            ]);
        }
    }

    /** When the provider last confirmed the root; null when not known (never checked, or forgotten by the cache) */
    public function findLastCheckedAt(AgentConnectionDriveRoot $agentConnectionDriveRoot): ?DateTime
    {
        if (!isset($agentConnectionDriveRoot->id)) {
            return null;
        }
        try {
            $checkedAtTimestamp = $this->getPlacesCache()->get($this->getLastCheckedKey($agentConnectionDriveRoot));
        } catch (Throwable) {
            return null;
        }
        if (!is_int($checkedAtTimestamp) && !(is_string($checkedAtTimestamp) && ctype_digit($checkedAtTimestamp))) {
            return null;
        }
        return DateTime::fromTimestamp((int)$checkedAtTimestamp);
    }

    /**
     * Forgets the items read of one connection, or of every connection, in this process; for one connection also its
     * places in the shared cache
     */
    public function forgetPlaces(?AgentConnection $agentConnection = null): void
    {
        if ($agentConnection === null) {
            $this->itemsByKey = [];
            return;
        }
        try {
            $this->getPlacesCache()->delete($this->getPlacesKey($agentConnection));
        } catch (Throwable) {
            // nothing kept, or the cache is not reachable: the entry ends with its TTL
        }
        $keyPrefix = ($agentConnection->id ?? 0) . ':';
        foreach (array_keys($this->itemsByKey) as $key) {
            if (str_starts_with((string)$key, $keyPrefix)) {
                unset($this->itemsByKey[$key]);
            }
        }
    }

    /**
     * Reads the root's item and its parents at the provider and sets path and section; the root counts as checked when
     * its item was read and is not in the trash. True when the place was resolved (it may be kept); false after a
     * provider error of the item or of a parent (also a transient one): path and section stay as they were (no path,
     * the section by the stored kind).
     */
    protected function applyPlaceOfRoot(AgentConnection $agentConnection, DriveAgentConnectionAdapter $driveAdapter, AgentConnectionDriveRoot $agentConnectionDriveRoot): bool
    {
        try {
            $rootItem = $this->readItem($agentConnection, $driveAdapter, (string)$agentConnectionDriveRoot->itemId);
        } catch (Throwable $providerFailure) {
            DDDService::instance()->getLogger()->info('[AgentConnectionDriveRootPaths] path of a root not read', [
                'agentConnectionId' => $agentConnection->id ?? null,
                'itemId' => $agentConnectionDriveRoot->itemId,
                'reason' => mb_substr($providerFailure->getMessage(), 0, 300),
            ]);
            return false;
        }
        if (!$rootItem->isTrashed) {
            $this->markRootChecked($agentConnectionDriveRoot);
        }
        $names = [$rootItem->name !== '' ? $rootItem->name : (string)$agentConnectionDriveRoot->itemName];
        $currentItem = $rootItem;
        $section = null;
        $seenItemIds = [$rootItem->itemId => true];
        for ($depth = 0; $depth < static::MAXIMUM_PATH_DEPTH; $depth++) {
            if ($currentItem->isSharedDriveRoot()) {
                $section = AgentConnectionDriveRoot::SECTION_SHARED_DRIVE;
                break;
            }
            $parentId = (string)($currentItem->parentIds[0] ?? '');
            if ($parentId === '' || isset($seenItemIds[$parentId])) {
                $section = $this->findSectionOfTopItem($currentItem);
                break;
            }
            try {
                $parentItem = $this->readItem($agentConnection, $driveAdapter, $parentId);
            } catch (Throwable $providerFailure) {
                // a failure is no answer (it may be transient): a parent the account may not see is not listed at all
                DDDService::instance()->getLogger()->info('[AgentConnectionDriveRootPaths] parent of a root not read', [
                    'agentConnectionId' => $agentConnection->id ?? null,
                    'itemId' => $agentConnectionDriveRoot->itemId,
                    'parentId' => $parentId,
                    'reason' => mb_substr($providerFailure->getMessage(), 0, 300),
                ]);
                return false;
            }
            $seenItemIds[$parentItem->itemId] = true;
            $names[] = $parentItem->name;
            $currentItem = $parentItem;
        }
        if ($section === null) {
            // deeper than the limit: the innermost levels, the section by the drive alone
            $section = $this->hasDrive($currentItem) ? AgentConnectionDriveRoot::SECTION_SHARED_DRIVE : null;
        }
        if ($section === AgentConnectionDriveRoot::SECTION_MY_DRIVE && count($names) > 1 && $names[count($names) - 1] === '') {
            $names[count($names) - 1] = AgentConnectionDriveRootRulesService::MY_DRIVE_NAME;
        }
        if ($section === AgentConnectionDriveRoot::SECTION_SHARED_WITH_ME) {
            $names[] = static::SHARED_WITH_ME_NAME;
        }
        $agentConnectionDriveRoot->path = implode(static::PATH_SEPARATOR, array_reverse(array_map(static fn(string $name): string => $name !== '' ? $name : '…', $names)));
        $agentConnectionDriveRoot->section = $section ?? static::findSectionOfStoredKind($agentConnectionDriveRoot);
        return true;
    }

    /**
     * The cache of the places and of the last checks: the group of the connections' locks and counters
     * ({@see AgentConnectionLockCacheService::resolveLockAndCounterCacheGroup()}: the configured group, else `redis`
     * when configured, else Core's default), so every host of the application reads the same entries
     */
    protected function getPlacesCache(): Cache
    {
        /** @var AgentConnectionLockCacheService $agentConnectionLockCacheService */
        $agentConnectionLockCacheService = DDDService::instance()->getService(AgentConnectionLockCacheService::class);
        return Cache::instance($agentConnectionLockCacheService->resolveLockAndCounterCacheGroup());
    }

    /**
     * The places of one connection's roots kept in the shared cache, by item id (path, section, when resolved); empty
     * when nothing is kept or the cache refuses
     *
     * @return array<string, array{path: string, section: ?string, resolvedAt: int}>
     */
    protected function readCachedPlaces(AgentConnection $agentConnection): array
    {
        try {
            $cachedValue = $this->getPlacesCache()->get($this->getPlacesKey($agentConnection));
        } catch (Throwable) {
            return [];
        }
        if (!is_array($cachedValue)) {
            return [];
        }
        $cachedPlaces = [];
        foreach ($cachedValue as $itemId => $cachedPlace) {
            if (is_array($cachedPlace) && is_string($cachedPlace['path'] ?? null) && is_int($cachedPlace['resolvedAt'] ?? null)
                && (($cachedPlace['section'] ?? null) === null || is_string($cachedPlace['section']))) {
                $cachedPlaces[(string)$itemId] = ['path' => $cachedPlace['path'], 'section' => $cachedPlace['section'] ?? null, 'resolvedAt' => $cachedPlace['resolvedAt']];
            }
        }
        return $cachedPlaces;
    }

    /**
     * Keeps the places of one connection (entries older than {@see PLACE_TTL_SECONDS} left out); a cache that refuses
     * is skipped (the memory of the process remains)
     *
     * @param array<string, array{path: string, section: ?string, resolvedAt: int}> $cachedPlaces
     */
    protected function writeCachedPlaces(AgentConnection $agentConnection, array $cachedPlaces): void
    {
        $now = time();
        $cachedPlaces = array_filter($cachedPlaces, static fn(array $cachedPlace): bool => $now - $cachedPlace['resolvedAt'] < static::PLACE_TTL_SECONDS);
        try {
            $this->getPlacesCache()->set($this->getPlacesKey($agentConnection), $cachedPlaces, static::PLACE_TTL_SECONDS);
        } catch (Throwable $cacheFailure) {
            DDDService::instance()->getLogger()->info('[AgentConnectionDriveRootPaths] places not kept', [
                'agentConnectionId' => $agentConnection->id ?? null,
                'reason' => mb_substr($cacheFailure->getMessage(), 0, 300),
            ]);
        }
    }

    protected function getPlacesKey(AgentConnection $agentConnection): string
    {
        return AgentDatabaseScopeCacheKeys::buildScopedKey('agentConnectionDriveRootPlaces_' . (int)($agentConnection->id ?? 0));
    }

    /** The section of the item at the top of a chain (it has no parent) */
    protected function findSectionOfTopItem(AgentConnectionDriveItem $topItem): ?string
    {
        if ($this->hasDrive($topItem)) {
            return AgentConnectionDriveRoot::SECTION_SHARED_DRIVE;
        }
        if ($topItem->isMyDriveRoot() || in_array($topItem->itemId, AgentConnectionDriveRootRulesService::MY_DRIVE_ALIASES, true)) {
            return AgentConnectionDriveRoot::SECTION_MY_DRIVE;
        }
        // an item without a parent that the account does not own: shared with it by someone else
        return $topItem->isOwnedByConnectedAccount === false ? AgentConnectionDriveRoot::SECTION_SHARED_WITH_ME : AgentConnectionDriveRoot::SECTION_MY_DRIVE;
    }

    protected function hasDrive(AgentConnectionDriveItem $driveItem): bool
    {
        return $driveItem->driveId !== null && $driveItem->driveId !== '';
    }

    /** One item at the provider, remembered per connection for {@see RESOLUTION_TTL_SECONDS} (a failure is not remembered) */
    protected function readItem(AgentConnection $agentConnection, DriveAgentConnectionAdapter $driveAdapter, string $itemId): AgentConnectionDriveItem
    {
        $key = ($agentConnection->id ?? 0) . ':' . $itemId;
        $remembered = $this->itemsByKey[$key] ?? null;
        if ($remembered !== null && time() - $remembered['readAt'] < static::RESOLUTION_TTL_SECONDS) {
            return $remembered['item'];
        }
        $driveItem = $driveAdapter->getDriveItem($itemId);
        $this->itemsByKey[$key] = ['readAt' => time(), 'item' => $driveItem];
        return $driveItem;
    }

    protected function findDriveAdapter(AgentConnection $agentConnection): ?DriveAgentConnectionAdapter
    {
        try {
            /** @var AgentConnectionAdaptersService $agentConnectionAdaptersService */
            $agentConnectionAdaptersService = DDDService::instance()->getService(AgentConnectionAdaptersService::class);
            $adapter = $agentConnectionAdaptersService->getAdapterOfConnection($agentConnection);
        } catch (Throwable) {
            return null;
        }
        return $adapter instanceof DriveAgentConnectionAdapter ? $adapter : null;
    }

    protected function getLastCheckedKey(AgentConnectionDriveRoot $agentConnectionDriveRoot): string
    {
        return AgentDatabaseScopeCacheKeys::buildScopedKey('agentConnectionDriveRootCheckedAt_' . (int)$agentConnectionDriveRoot->id);
    }
}
