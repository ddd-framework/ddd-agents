<?php

declare(strict_types=1);

namespace DDD\Tests\Agents\Domain\AI\Services\Drives\Fixtures;

use DDD\Domain\AI\Entities\Conversations\Agent\AgentToolCallProvenance;
use DDD\Domain\AI\Entities\Drives\AgentDriveMount;
use DDD\Domain\AI\Services\Drives\AgentDriveStoresService;

/** A host's same-path subclass of the tests: outward writes into the named mounts need no consent, all others ask */
class MountDecidingAgentDriveStoresService extends AgentDriveStoresService
{
    /** @var string[] The mount names whose outward-visible writes run without the owner's consent */
    public array $mountNamesWithoutConsent = [];

    protected function isOutwardWriteConsentRequired(AgentDriveMount $agentDriveMount, AgentToolCallProvenance $callProvenance): bool
    {
        return !in_array($agentDriveMount->mountName, $this->mountNamesWithoutConsent, true);
    }
}
