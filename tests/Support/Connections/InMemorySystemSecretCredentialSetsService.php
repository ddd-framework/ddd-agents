<?php

declare(strict_types=1);

namespace DDD\Tests\Agents\Support\Connections;

use DDD\Domain\AI\Entities\Connections\AgentConnection;
use DDD\Domain\AI\Entities\Connections\AgentConnectionCredentials;
use DDD\Domain\AI\Services\Connections\AgentConnectionCredentialSetsService;

/** The credentials rows of system connections in memory (keyed by connection id), without a database */
class InMemorySystemSecretCredentialSetsService extends AgentConnectionCredentialSetsService
{
    /** @var array<int, AgentConnectionCredentials> */
    public array $credentialsByConnectionId = [];

    public int $rowReadCount = 0;

    public function storeEnvironmentReference(int $agentConnectionId, string $environmentVariableName): void
    {
        $agentConnectionCredentials = AgentConnectionCredentials::newInstance();
        $agentConnectionCredentials->agentConnectionId = $agentConnectionId;
        $agentConnectionCredentials->credentialType = AgentConnectionCredentials::TYPE_ENVIRONMENT_REFERENCE;
        $agentConnectionCredentials->environmentVariableName = $environmentVariableName;
        $this->credentialsByConnectionId[$agentConnectionId] = $agentConnectionCredentials;
    }

    protected function findOfConnection(AgentConnection $agentConnection): ?AgentConnectionCredentials
    {
        $this->rowReadCount++;
        return $this->credentialsByConnectionId[(int)$agentConnection->id] ?? null;
    }
}
