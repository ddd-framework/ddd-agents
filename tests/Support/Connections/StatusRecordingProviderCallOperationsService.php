<?php

declare(strict_types=1);

namespace DDD\Tests\Agents\Support\Connections;

use DDD\Domain\AI\Services\Connections\AgentConnectionOperation;

/** The provider call test service that records the reason of every connection status the gate would show */
class StatusRecordingProviderCallOperationsService extends ProviderCallAgentConnectionOperationsService
{
    /** @var string[] the reasons of the status widgets shown, in order */
    public array $shownStatusReasons = [];

    protected function showConnectionStatus(AgentConnectionOperation $agentConnectionOperation, string $reason): bool
    {
        $this->shownStatusReasons[] = $reason;
        return true;
    }
}
