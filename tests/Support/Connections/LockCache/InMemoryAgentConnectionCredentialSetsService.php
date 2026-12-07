<?php

declare(strict_types=1);

namespace DDD\Tests\Agents\Support\Connections\LockCache;

use DDD\Domain\AI\Entities\Connections\AgentConnection;
use DDD\Domain\AI\Entities\Connections\AgentConnectionCredentials;
use DDD\Domain\AI\Services\Connections\AgentConnectionCredentialSetsService;
use DDD\Domain\AI\Services\Connections\AgentConnectionSecretPayload;

/** The stored secrets of one connection in memory, without a database or an encryption key */
class InMemoryAgentConnectionCredentialSetsService extends AgentConnectionCredentialSetsService
{
    public int $storeCount = 0;

    public function __construct(public AgentConnectionSecretPayload $storedSecretPayload, public ?int $accessTokenExpiresAtUnixTime)
    {
    }

    public function storeSecrets(
        AgentConnection $agentConnection,
        string $credentialType,
        AgentConnectionSecretPayload $secretPayload,
        ?int $accessTokenExpiresAtUnixTime = null,
        ?string $environmentVariableName = null
    ): AgentConnectionCredentials {
        $this->storeCount++;
        $this->storedSecretPayload = $secretPayload;
        $this->accessTokenExpiresAtUnixTime = $accessTokenExpiresAtUnixTime;
        return AgentConnectionCredentials::newInstance();
    }

    public function readSecrets(AgentConnection $agentConnection): AgentConnectionSecretPayload
    {
        return $this->storedSecretPayload;
    }

    public function findAccessTokenExpiry(AgentConnection $agentConnection): ?int
    {
        return $this->accessTokenExpiresAtUnixTime;
    }
}
