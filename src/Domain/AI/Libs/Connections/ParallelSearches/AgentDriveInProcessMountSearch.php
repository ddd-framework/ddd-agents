<?php

declare(strict_types=1);

namespace DDD\Domain\AI\Libs\Connections\ParallelSearches;

use DDD\Domain\AI\Entities\Conversations\Agent\AgentToolCallProvenance;
use DDD\Domain\AI\Entities\Drives\AgentDriveFindRequest;
use DDD\Domain\AI\Entities\Drives\AgentDriveMountFindOutcome;
use DDD\Domain\AI\Services\Drives\AgentDriveFindService;
use DDD\Domain\AI\Services\Drives\AgentDriveStoresService;
use Symfony\Component\DependencyInjection\Attribute\Exclude;

/**
 * One mount searched in this process as a search of a parallel run
 * ({@see \DDD\Domain\AI\Services\Drives\AgentDriveParallelSearchesService::runSideBySide()}): the run starts it in a
 * fiber; it writes its result or refusal into its outcome
 */
#[Exclude]
class AgentDriveInProcessMountSearch
{
    public function __construct(
        public AgentDriveFindService $agentDriveFindService,
        public AgentDriveStoresService $agentDriveStoresService,
        public AgentToolCallProvenance $callProvenance,
        public AgentDriveMountFindOutcome $agentDriveMountFindOutcome,
        public AgentDriveFindRequest $agentDriveFindRequest,
        public int $limit,
        public int $deadlineHr
    ) {
    }

    public function __invoke(): void
    {
        $this->agentDriveFindService->searchMountInThisProcess($this->agentDriveStoresService, $this->callProvenance, $this->agentDriveMountFindOutcome, $this->agentDriveFindRequest, $this->limit, $this->deadlineHr);
    }
}
