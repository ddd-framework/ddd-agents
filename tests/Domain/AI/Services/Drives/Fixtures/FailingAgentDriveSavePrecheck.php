<?php

declare(strict_types=1);

namespace DDD\Tests\Agents\Domain\AI\Services\Drives\Fixtures;

use DDD\Domain\AI\Entities\Conversations\Agent\AgentToolCallProvenance;
use DDD\Domain\AI\Entities\Drives\AgentDriveMount;
use DDD\Domain\AI\Entities\Drives\AgentDriveSaveRefusals;
use DDD\Domain\AI\Services\Drives\AgentDriveSavePrecheck;
use Throwable;

/** The save precheck of the test drive store: refuses nothing, throws for a target in a mount named in `$failuresByMountName` */
class FailingAgentDriveSavePrecheck implements AgentDriveSavePrecheck
{
    /** @var array<string, Throwable> A precheck for a target in the mount of this name (`''` = the own drive) throws this */
    public array $failuresByMountName = [];

    public function getStoreName(): string
    {
        return InMemoryAgentDriveStore::STORE_NAME;
    }

    public function findSaveRefusals(AgentToolCallProvenance $callProvenance, array $sourcePaths, AgentDriveMount $targetMount, string $targetFolderPath): AgentDriveSaveRefusals
    {
        $precheckFailure = $this->failuresByMountName[$targetMount->mountName ?? ''] ?? null;
        if ($precheckFailure !== null) {
            throw $precheckFailure;
        }
        return new AgentDriveSaveRefusals();
    }
}
