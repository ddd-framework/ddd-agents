<?php

declare(strict_types=1);

namespace DDD\Tests\Agents\Domain\AI\Services\Mandates\Probes;

use DDD\Domain\AI\Services\Mandates\AgentMandatesService;
use DDD\Domain\Base\Repo\DatabaseRepoEntitySet;

/** The mandates service over {@see AgentMandatesRepoRecordingQueries}: no expiry sweep, no database. */
class AgentMandatesServiceOverRecordingRepo extends AgentMandatesService
{
    public function markExpiredMandates(?int $accountId = null): void
    {
    }

    public function getEntitySetRepoClassInstance(): ?DatabaseRepoEntitySet
    {
        return new AgentMandatesRepoRecordingQueries();
    }
}
