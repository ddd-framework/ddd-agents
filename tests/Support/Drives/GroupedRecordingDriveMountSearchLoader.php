<?php

declare(strict_types=1);

namespace DDD\Tests\Agents\Support\Drives;

use DDD\Domain\AI\Entities\Conversations\Agent\AgentToolCallProvenance;
use DDD\Domain\AI\Entities\Drives\AgentDriveFile;
use DDD\Domain\AI\Entities\Drives\AgentDriveFindRequest;
use DDD\Domain\AI\Entities\Drives\AgentDriveFindResult;
use DDD\Domain\AI\Entities\Drives\AgentDriveMount;
use DDD\Domain\AI\Entities\Drives\AgentDriveMounts;
use DDD\Domain\AI\Entities\Drives\AgentDriveMountSearch;
use DDD\Domain\AI\Entities\Drives\AgentDriveMountSearches;
use DDD\Domain\AI\Services\Drives\AgentDriveGroupedMountSearchLoader;

/**
 * A loader of the store `memory` that searches several mounts with ONE request to the test server (the router answers
 * `hitCount` hits; here every mount of the group gets them) and counts what it built
 */
class GroupedRecordingDriveMountSearchLoader implements AgentDriveGroupedMountSearchLoader
{
    public int $builtGroupCount = 0;

    public int $builtSearchCount = 0;

    /** @var string[] The space keys of the mounts of the last group */
    public array $groupedSpaceKeys = [];

    /** @var string[] */
    public array $completedMounts = [];

    public int $sleepMilliseconds = 0;

    /** The request of the last grouped search */
    public ?AgentDriveFindRequest $lastGroupedRequest = null;

    public function __construct(public string $baseUrl)
    {
    }

    public function getStoreName(): string
    {
        return 'memory';
    }

    public function isGroupableMount(AgentDriveMount $agentDriveMount): bool
    {
        return true;
    }

    public function buildGroupedMountSearch(AgentToolCallProvenance $callProvenance, AgentDriveMounts $agentDriveMounts, AgentDriveFindRequest $agentDriveFindRequest): ?AgentDriveMountSearch
    {
        $this->builtGroupCount++;
        $this->lastGroupedRequest = $agentDriveFindRequest;
        $this->groupedSpaceKeys = array_map(static fn (AgentDriveMount $agentDriveMount): string => $agentDriveMount->spaceKey, array_values($agentDriveMounts->getElements()));
        $agentDriveMountSearch = new AgentDriveMountSearch();
        $agentDriveMountSearch->requestUrl = $this->baseUrl . '?' . http_build_query(['mount' => 'group', 'hitCount' => 1, 'sleepMs' => $this->sleepMilliseconds]);
        $agentDriveMountSearch->timeoutSeconds = 10;
        return $agentDriveMountSearch;
    }

    public function buildMountSearch(AgentToolCallProvenance $callProvenance, AgentDriveMount $agentDriveMount, AgentDriveFindRequest $agentDriveFindRequest): ?AgentDriveMountSearch
    {
        $this->builtSearchCount++;
        $agentDriveMountSearch = new AgentDriveMountSearch();
        $agentDriveMountSearch->requestUrl = $this->baseUrl . '?' . http_build_query(['mount' => $agentDriveMount->spaceKey, 'hitCount' => 1, 'sleepMs' => $this->sleepMilliseconds]);
        $agentDriveMountSearch->timeoutSeconds = 10;
        return $agentDriveMountSearch;
    }

    public function acceptMountSearchAnswers(AgentToolCallProvenance $callProvenance, AgentDriveMountSearches $agentDriveMountSearches): void
    {
    }

    public function completeMountSearch(AgentToolCallProvenance $callProvenance, AgentDriveMount $agentDriveMount, AgentDriveFindRequest $agentDriveFindRequest, AgentDriveMountSearch $agentDriveMountSearch): AgentDriveFindResult
    {
        $this->completedMounts[] = $agentDriveMount->spaceKey;
        $answer = json_decode((string)$agentDriveMountSearch->responseBody, true);
        $agentDriveFindResult = new AgentDriveFindResult();
        $agentDriveFindResult->placeLine = 'place ' . $agentDriveMount->spaceKey;
        for ($hitIndex = 0; $hitIndex < (int)($answer['hitCount'] ?? 0); $hitIndex++) {
            $agentDriveFile = new AgentDriveFile();
            $agentDriveFile->path = $agentDriveMount->spaceKey . '/hit-' . $hitIndex . '.md';
            $agentDriveFile->reference = 'drive/' . $hitIndex;
            $agentDriveFindResult->agentDriveFiles->add($agentDriveFile);
        }
        return $agentDriveFindResult;
    }
}
