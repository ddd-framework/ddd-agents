<?php

declare(strict_types=1);

namespace DDD\Tests\Agents\Support\Connections;

use DDD\Domain\AI\Entities\Connections\AgentConnections;
use DDD\Domain\AI\Services\Connections\Installation\AgentConnectionSystemSecretsInstallationCheckService;

/** The system secrets check over given connections and enabled providers, without a database or a configuration */
class FixedSystemConnectionsSecretsInstallationCheckService extends AgentConnectionSystemSecretsInstallationCheckService
{
    /** @param string[] $enabledProviders */
    public function __construct(public AgentConnections $systemConnections, public array $enabledProviders)
    {
    }

    protected function findEnabledProviders(): array
    {
        return $this->enabledProviders;
    }

    protected function findSystemConnectionsOfStage(): AgentConnections
    {
        return $this->systemConnections;
    }
}
