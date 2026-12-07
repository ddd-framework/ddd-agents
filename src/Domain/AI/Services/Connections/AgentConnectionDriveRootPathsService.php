<?php

declare(strict_types=1);

namespace DDD\Domain\AI\Services\Connections;

use DDD\Domain\AI\Entities\Connections\Adapters\AgentConnectionDriveItem;
use DDD\Domain\AI\Entities\Connections\AgentConnection;
use DDD\Domain\AI\Entities\Connections\AgentConnectionDriveRoot;
use DDD\Domain\AI\Entities\Connections\AgentConnectionDriveRoots;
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
 *   provider ("My Drive › Marketing › Flyer", "Sales drive › Offers", "Shared with me › Plans"). Each item read is
 *   remembered per connection for {@see RESOLUTION_TTL_SECONDS}, like the id of My Drive's top folder
 *   ({@see AgentConnectionDriveRootRulesService::findMyDriveItemIdOfConnection()}). A provider error leaves the path
 *   null; it never fails the answer.
 * - **Section:** MY_DRIVE (the chain ends at the top folder of the account's own drive), SHARED_DRIVE (the item lies in a
 *   shared drive), SHARED_WITH_ME (the chain ends at a folder others shared with the account: its parent is not the
 *   account's to read). The rule MY_DRIVE is MY_DRIVE, the rules ALL_SHARED_DRIVES and WHOLE_ACCOUNT have none; without
 *   an answer of the provider a root of kind SHARED_DRIVE is still SHARED_DRIVE, any other none.
 * - **Last check:** when the provider last confirmed the root (the check of the roots,
 *   {@see AgentConnectionDriveReleasesService::markLostRoots()}, or a read of its path). Kept in the application's cache
 *   for {@see LAST_CHECKED_TTL_SECONDS}, never in a column: null when not known.
 */
class AgentConnectionDriveRootPathsService
{
    public const int RESOLUTION_TTL_SECONDS = AgentConnectionDriveRootRulesService::RESOLUTION_TTL_SECONDS;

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
        foreach ($agentConnectionDriveRoots->getElements() as $agentConnectionDriveRoot) {
            $agentConnectionDriveRoot->section = static::findSectionOfStoredKind($agentConnectionDriveRoot);
            $agentConnectionDriveRoot->path = (string)$agentConnectionDriveRoot->rootKind === AgentConnectionDriveRoot::KIND_MY_DRIVE
                ? AgentConnectionDriveRootRulesService::MY_DRIVE_NAME
                : null;
            if (!AgentConnectionDriveRootRulesService::isRuleRoot($agentConnectionDriveRoot) && $agentConnectionDriveRoot->isActive()
                && (string)$agentConnectionDriveRoot->itemId !== '' && $agentConnection->isUsable()) {
                if (!$adapterLookedUp) {
                    $driveAdapter = $this->findDriveAdapter($agentConnection);
                    $adapterLookedUp = true;
                }
                if ($driveAdapter !== null) {
                    $this->applyPlaceOfRoot($agentConnection, $driveAdapter, $agentConnectionDriveRoot);
                }
            }
            $agentConnectionDriveRoot->lastCheckedAt ??= $this->findLastCheckedAt($agentConnectionDriveRoot);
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
            Cache::instance()->set($this->getLastCheckedKey($agentConnectionDriveRoot), $checkedAt->getTimestamp(), static::LAST_CHECKED_TTL_SECONDS);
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
            $checkedAtTimestamp = Cache::instance()->get($this->getLastCheckedKey($agentConnectionDriveRoot));
        } catch (Throwable) {
            return null;
        }
        if (!is_int($checkedAtTimestamp) && !(is_string($checkedAtTimestamp) && ctype_digit($checkedAtTimestamp))) {
            return null;
        }
        return DateTime::fromTimestamp((int)$checkedAtTimestamp);
    }

    /** Forgets the items read of one connection, or of every connection */
    public function forgetPlaces(?AgentConnection $agentConnection = null): void
    {
        if ($agentConnection === null) {
            $this->itemsByKey = [];
            return;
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
     * its item was read and is not in the trash. A provider error leaves the path null (the section by the stored kind).
     */
    protected function applyPlaceOfRoot(AgentConnection $agentConnection, DriveAgentConnectionAdapter $driveAdapter, AgentConnectionDriveRoot $agentConnectionDriveRoot): void
    {
        try {
            $rootItem = $this->readItem($agentConnection, $driveAdapter, (string)$agentConnectionDriveRoot->itemId);
        } catch (Throwable $providerFailure) {
            DDDService::instance()->getLogger()->info('[AgentConnectionDriveRootPaths] path of a root not read', [
                'agentConnectionId' => $agentConnection->id ?? null,
                'itemId' => $agentConnectionDriveRoot->itemId,
                'reason' => mb_substr($providerFailure->getMessage(), 0, 300),
            ]);
            return;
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
            } catch (Throwable) {
                // the parent is not the account's to read: the chain ends at a folder others shared with it
                $section = $this->hasDrive($currentItem) ? AgentConnectionDriveRoot::SECTION_SHARED_DRIVE : AgentConnectionDriveRoot::SECTION_SHARED_WITH_ME;
                break;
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
        return 'agentConnectionDriveRootCheckedAt_' . (int)$agentConnectionDriveRoot->id;
    }
}
