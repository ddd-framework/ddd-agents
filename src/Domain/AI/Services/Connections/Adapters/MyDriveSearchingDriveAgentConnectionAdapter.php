<?php

declare(strict_types=1);

namespace DDD\Domain\AI\Services\Connections\Adapters;

use DDD\Domain\AI\Entities\Connections\Adapters\AgentConnectionDriveItems;
use DDD\Domain\AI\Libs\Connections\AgentConnectionDriveSearchFilters;

/**
 * Optional for a {@see DriveAgentConnectionAdapter}: a search over the account's own drive only (Google: `corpora=user`
 * without the items of shared drives), for a search whose root is the whole My Drive
 * ({@see \DDD\Domain\AI\Entities\Connections\AgentConnectionDriveRoot::KIND_MY_DRIVE}). The corpus of the user still
 * holds items others shared with the account: the caller keeps a hit only below the My Drive root
 * ({@see \DDD\Domain\AI\Services\Connections\AgentConnectionDriveScopeService::searchInsideRoots()}). Without it such a
 * search runs over the whole corpus, as before.
 */
interface MyDriveSearchingDriveAgentConnectionAdapter
{
    /**
     * {@see DriveAgentConnectionAdapter::searchDriveItems()} over the account's own drive; with filters as
     * {@see DriveAgentConnectionAdapter::searchDriveItemsWithFilters()} (an empty set = the words alone)
     */
    public function searchDriveItemsInMyDrive(string $query, ?string $pageToken, int $pageSize, ?AgentConnectionDriveSearchFilters $searchFilters = null): AgentConnectionDriveItems;
}
