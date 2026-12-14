<?php

declare(strict_types=1);

namespace DDD\Tests\Agents\Support\Connections;

use DDD\Domain\AI\Entities\Connections\Adapters\AgentConnectionDriveItem;
use DDD\Domain\AI\Entities\Connections\Adapters\AgentConnectionDriveItems;
use DDD\Domain\AI\Exceptions\Connections\AgentConnectionRefusedException;
use GuzzleHttp\ClientInterface;

/** The paged FAKE drive with a slow provider: every round trip (search page, item read, folder listing) waits */
class SlowPagedSearchFakeAgentConnectionAdapter extends PagedSearchFakeAgentConnectionAdapter
{
    /** @var int Microseconds every provider round trip takes */
    public int $roundTripMicroseconds = 300_000;

    /** @var bool Folder listings are refused (the search then walks up the parents of every hit) */
    public bool $refusesFolderListings = false;

    /**
     * @var ClientInterface|null With a client, every round trip is an HTTP request to the test server (`sleepMs` =
     *     the round trip), sent through the client's handler (the parallel searches' transport in the tests); without,
     *     the process sleeps
     */
    public ?ClientInterface $roundTripHttpClient = null;

    public string $roundTripUrl = '';

    /** @var string The root whose search this adapter serves (named in the requests) */
    public string $servedRootId = '';

    /** @var int The provider round trips made */
    public int $roundTripCount = 0;

    public function searchDriveItems(string $query, ?string $pageToken, int $pageSize): AgentConnectionDriveItems
    {
        $this->waitForRoundTrip();
        return parent::searchDriveItems($query, $pageToken, $pageSize);
    }

    public function getDriveItem(string $itemId): AgentConnectionDriveItem
    {
        $this->waitForRoundTrip();
        return parent::getDriveItem($itemId);
    }

    public function listFolderChildren(string $folderId, ?string $pageToken, int $pageSize): AgentConnectionDriveItems
    {
        $this->waitForRoundTrip();
        if ($this->refusesFolderListings) {
            throw new AgentConnectionRefusedException('The folder cannot be listed.');
        }
        return parent::listFolderChildren($folderId, $pageToken, $pageSize);
    }

    protected function waitForRoundTrip(): void
    {
        $this->roundTripCount++;
        if ($this->roundTripHttpClient !== null) {
            $this->roundTripHttpClient->request('GET', $this->roundTripUrl . '?' . http_build_query(['mount' => $this->servedRootId, 'sleepMs' => intdiv($this->roundTripMicroseconds, 1000)]), ['http_errors' => false, 'timeout' => 10]);
            return;
        }
        usleep($this->roundTripMicroseconds);
    }
}
