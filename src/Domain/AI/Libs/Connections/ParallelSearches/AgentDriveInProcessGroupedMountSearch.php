<?php

declare(strict_types=1);

namespace DDD\Domain\AI\Libs\Connections\ParallelSearches;

use DDD\Domain\AI\Entities\Conversations\Agent\AgentToolCallProvenance;
use DDD\Domain\AI\Entities\Drives\AgentDriveFindRequest;
use DDD\Domain\AI\Entities\Drives\AgentDriveMountFindOutcomes;
use DDD\Domain\AI\Services\Drives\AgentDriveFindService;
use DDD\Domain\AI\Services\Drives\AgentDriveGroupedFileFinder;
use DDD\Domain\AI\Services\Drives\AgentDriveStoresService;
use Symfony\Component\DependencyInjection\Attribute\Exclude;

/**
 * Several mounts of one store searched with ONE provider search in this process, as a search of a parallel run
 * ({@see \DDD\Domain\AI\Services\Drives\AgentDriveParallelSearchesService::runSideBySide()}, {@see AgentDriveGroupedFileFinder}):
 * the run starts it in a fiber; it writes each mount's result or refusal into that mount's outcome
 */
#[Exclude]
class AgentDriveInProcessGroupedMountSearch
{
    public function __construct(
        public AgentDriveFindService $agentDriveFindService,
        public AgentDriveStoresService $agentDriveStoresService,
        public AgentToolCallProvenance $callProvenance,
        public AgentDriveGroupedFileFinder $agentDriveGroupedFileFinder,
        public AgentDriveMountFindOutcomes $agentDriveMountFindOutcomes,
        public AgentDriveFindRequest $agentDriveFindRequest,
        public int $limit,
        public int $deadlineHr
    ) {
    }

    public function __invoke(): void
    {
        $this->agentDriveFindService->searchMountGroupInThisProcess($this->agentDriveStoresService, $this->callProvenance, $this->agentDriveGroupedFileFinder, $this->agentDriveMountFindOutcomes, $this->agentDriveFindRequest, $this->limit, $this->deadlineHr);
    }
}
