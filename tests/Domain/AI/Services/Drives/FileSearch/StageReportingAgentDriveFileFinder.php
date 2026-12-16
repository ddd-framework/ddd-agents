<?php

declare(strict_types=1);

namespace DDD\Tests\Agents\Domain\AI\Services\Drives\FileSearch;

use DDD\Domain\AI\Entities\Conversations\Agent\AgentToolCallProvenance;
use DDD\Domain\AI\Entities\Drives\AgentDriveFile;
use DDD\Domain\AI\Entities\Drives\AgentDriveFindRequest;
use DDD\Domain\AI\Entities\Drives\AgentDriveFindResult;
use DDD\Domain\AI\Entities\Drives\AgentDriveMount;
use DDD\Domain\AI\Services\Drives\AgentDriveFileFinder;
use DDD\Tests\Agents\Domain\AI\Services\Drives\Fixtures\InMemoryAgentDriveStore;

/** A finder of the in-memory store that answers `$hitCount` hits per mount and reports two stages of its own */
class StageReportingAgentDriveFileFinder implements AgentDriveFileFinder
{
    public int $hitCount = 3;

    /** @var AgentDriveFindRequest[] */
    public array $askedRequests = [];

    /** @var int Milliseconds each search takes */
    public int $sleepMilliseconds = 0;

    public function getStoreName(): string
    {
        return InMemoryAgentDriveStore::STORE_NAME;
    }

    public function searchesMount(AgentDriveMount $agentDriveMount): bool
    {
        return true;
    }

    public function findFiles(AgentToolCallProvenance $callProvenance, AgentDriveMount $agentDriveMount, AgentDriveFindRequest $agentDriveFindRequest): AgentDriveFindResult
    {
        $this->askedRequests[] = $agentDriveFindRequest;
        usleep($this->sleepMilliseconds * 1000);
        $agentDriveFindResult = new AgentDriveFindResult();
        $agentDriveFindResult->agentDriveMount = $agentDriveMount;
        $agentDriveFindResult->placeLine = $agentDriveMount->isOwnDrive ? 'own drive' : $agentDriveMount->mountName;
        for ($hitIndex = 1; $hitIndex <= $this->hitCount; $hitIndex++) {
            $agentDriveFile = new AgentDriveFile();
            $agentDriveFile->storeName = InMemoryAgentDriveStore::STORE_NAME;
            $agentDriveFile->reference = 'drive/' . ($agentDriveMount->isOwnDrive ? 100 : 200) . $hitIndex;
            $agentDriveFile->name = 'report-' . $hitIndex . '.pdf';
            $agentDriveFile->path = $agentDriveMount->getPathPrefix() . 'reports/' . $agentDriveFile->name;
            $agentDriveFile->contentType = 'application/pdf';
            $agentDriveFindResult->agentDriveFiles->add($agentDriveFile);
        }
        $agentDriveFindResult->searchTimings = 'search;dur=40, rerank;dur=25';
        return $agentDriveFindResult;
    }
}
