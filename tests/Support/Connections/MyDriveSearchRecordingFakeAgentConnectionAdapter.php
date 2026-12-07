<?php

declare(strict_types=1);

namespace DDD\Tests\Agents\Support\Connections;

use DDD\Domain\AI\Entities\Connections\Adapters\AgentConnectionDriveItems;
use DDD\Domain\AI\Libs\Connections\AgentConnectionDriveSearchFilters;
use DDD\Domain\AI\Services\Connections\Adapters\Fake\FakeAgentConnectionAdapter;

/** The FAKE drive that counts which corpus a search asked: the account's own drive, or everything */
class MyDriveSearchRecordingFakeAgentConnectionAdapter extends FakeAgentConnectionAdapter
{
    /** @var string[] the queries searched over the own drive only, oldest first */
    public array $myDriveSearchQueries = [];

    /** @var string[] the queries searched over the whole corpus (shared drives included), oldest first */
    public array $corpusSearchQueries = [];

    public function searchDriveItemsInMyDrive(string $query, ?string $pageToken, int $pageSize, ?AgentConnectionDriveSearchFilters $searchFilters = null): AgentConnectionDriveItems
    {
        $this->myDriveSearchQueries[] = $query;
        return parent::searchDriveItemsInMyDrive($query, $pageToken, $pageSize, $searchFilters);
    }

    public function searchDriveItems(string $query, ?string $pageToken, int $pageSize): AgentConnectionDriveItems
    {
        $this->corpusSearchQueries[] = $query;
        return parent::searchDriveItems($query, $pageToken, $pageSize);
    }

    public function searchDriveItemsWithFilters(string $query, ?string $pageToken, int $pageSize, AgentConnectionDriveSearchFilters $searchFilters, ?string $sharedDriveId = null): AgentConnectionDriveItems
    {
        $this->corpusSearchQueries[] = $query;
        return parent::searchDriveItemsWithFilters($query, $pageToken, $pageSize, $searchFilters, $sharedDriveId);
    }
}
