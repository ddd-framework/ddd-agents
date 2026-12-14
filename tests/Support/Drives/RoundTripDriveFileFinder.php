<?php

declare(strict_types=1);

namespace DDD\Tests\Agents\Support\Drives;

use DDD\Domain\AI\Entities\Conversations\Agent\AgentToolCallProvenance;
use DDD\Domain\AI\Entities\Drives\AgentDriveFile;
use DDD\Domain\AI\Entities\Drives\AgentDriveFindRequest;
use DDD\Domain\AI\Entities\Drives\AgentDriveFindResult;
use DDD\Domain\AI\Entities\Drives\AgentDriveMount;
use DDD\Domain\AI\Services\Drives\AgentDriveFileFinder;
use GuzzleHttp\ClientInterface;

/**
 * A finder of the store `connected` whose search of a mount is ONE request to the test server (it answers after
 * `$roundTripMilliseconds`), sent through `$httpClient` (the parallel searches' transport, or a plain client): the
 * hits of a mount come from `$hitCountsByMount` with an offset continuation. Records the requests, their times and
 * the requests the finder was asked.
 */
class RoundTripDriveFileFinder implements AgentDriveFileFinder
{
    /** @var array<string, float[]> Per mount: the seconds its request started and ended (from `$runStartedAtHr`) */
    public array $requestTimesByMount = [];

    public int $requestCount = 0;

    /** @var AgentDriveFindRequest[] */
    public array $askedRequests = [];

    public int $runStartedAtHr = 0;

    /** @var array<string, int> Mounts whose request takes this many milliseconds instead */
    public array $slowMountMilliseconds = [];

    /** @param array<string, int> $hitCountsByMount */
    public function __construct(
        public ClientInterface $httpClient,
        public string $baseUrl,
        public array $hitCountsByMount,
        public int $roundTripMilliseconds
    ) {
    }

    public function getStoreName(): string
    {
        return 'connected';
    }

    public function searchesMount(AgentDriveMount $agentDriveMount): bool
    {
        return true;
    }

    public function findFiles(AgentToolCallProvenance $callProvenance, AgentDriveMount $agentDriveMount, AgentDriveFindRequest $agentDriveFindRequest): AgentDriveFindResult
    {
        $this->askedRequests[] = $agentDriveFindRequest;
        $startedSeconds = (hrtime(true) - $this->runStartedAtHr) / 1e9;
        $this->requestCount++;
        $this->httpClient->request('GET', $this->baseUrl . '?' . http_build_query(['mount' => $agentDriveMount->spaceKey, 'sleepMs' => $this->slowMountMilliseconds[$agentDriveMount->spaceKey] ?? $this->roundTripMilliseconds]), ['http_errors' => false, 'timeout' => 10]);
        $this->requestTimesByMount[$agentDriveMount->spaceKey] = [$startedSeconds, (hrtime(true) - $this->runStartedAtHr) / 1e9];
        $agentDriveFindResult = new AgentDriveFindResult();
        $agentDriveFindResult->placeLine = 'Google Drive ' . $agentDriveMount->spaceKey;
        $offset = (int)($agentDriveFindRequest->continuation ?? 0);
        $hitCount = $this->hitCountsByMount[$agentDriveMount->spaceKey] ?? 0;
        for ($hitIndex = $offset; $hitIndex < min($hitCount, $offset + $agentDriveFindRequest->limit); $hitIndex++) {
            $agentDriveFile = new AgentDriveFile();
            $agentDriveFile->storeName = 'connected';
            $agentDriveFile->path = rtrim($agentDriveMount->getPathPrefix(), '/') . '/offer-' . $hitIndex . '.pdf';
            $agentDriveFile->reference = 'external/' . $agentDriveMount->spaceKey . '-' . $hitIndex;
            $agentDriveFindResult->agentDriveFiles->add($agentDriveFile);
        }
        if ($offset + $agentDriveFindRequest->limit < $hitCount) {
            $agentDriveFindResult->continuation = (string)($offset + $agentDriveFindRequest->limit);
        }
        return $agentDriveFindResult;
    }
}
