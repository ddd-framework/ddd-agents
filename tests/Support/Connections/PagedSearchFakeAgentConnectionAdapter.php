<?php

declare(strict_types=1);

namespace DDD\Tests\Agents\Support\Connections;

use DDD\Domain\AI\Entities\Connections\Adapters\AgentConnectionDriveItem;
use DDD\Domain\AI\Entities\Connections\Adapters\AgentConnectionDriveItems;
use DDD\Domain\AI\Services\Connections\Adapters\Fake\FakeAgentConnectionAdapter;

/**
 * The FAKE drive with a search that pages like a provider (`$pageToken` is the offset of the page) and counts what a
 * search costs: the pages asked and the items read for a walk.
 */
class PagedSearchFakeAgentConnectionAdapter extends FakeAgentConnectionAdapter
{
    /** @var array<int, string|null> the page tokens of the corpus searches, oldest first */
    public array $searchPageTokens = [];

    /** @var string[] the shared drives searched alone, oldest first */
    public array $searchedSharedDriveIds = [];

    /** @var string[] the items read one by one (the walks), oldest first */
    public array $readItemIds = [];

    public function searchDriveItems(string $query, ?string $pageToken, int $pageSize): AgentConnectionDriveItems
    {
        $this->searchPageTokens[] = $pageToken;
        $allHits = array_values(parent::searchDriveItems($query, null, $pageSize)->getElements());
        $pageOffset = (int)$pageToken;
        $driveItems = AgentConnectionDriveItems::newInstance();
        foreach (array_slice($allHits, $pageOffset, $pageSize) as $driveItem) {
            $driveItems->add($driveItem);
        }
        $driveItems->nextPageToken = $pageOffset + $pageSize < count($allHits) ? (string)($pageOffset + $pageSize) : null;
        return $driveItems;
    }

    public function searchDriveItemsInSharedDrive(string $sharedDriveId, string $query, ?string $pageToken, int $pageSize): AgentConnectionDriveItems
    {
        $this->searchedSharedDriveIds[] = $sharedDriveId;
        return parent::searchDriveItemsInSharedDrive($sharedDriveId, $query, $pageToken, $pageSize);
    }

    public function getDriveItem(string $itemId): AgentConnectionDriveItem
    {
        $this->readItemIds[] = $itemId;
        return parent::getDriveItem($itemId);
    }
}
