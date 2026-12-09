<?php

declare(strict_types=1);

namespace DDD\Tests\Agents\Support\Connections;

use DDD\Domain\AI\Entities\Connections\AgentConnection;
use DDD\Domain\AI\Entities\Connections\AgentConnectionMailSignature;
use DDD\Domain\AI\Entities\Connections\AgentConnectionMailSignatures;
use DDD\Domain\AI\Entities\Connections\AgentConnectionMailSignatureVersion;
use DDD\Domain\AI\Entities\Connections\AgentConnectionMailSignatureVersions;
use DDD\Domain\AI\Services\Connections\Adapters\MailSignaturesAgentConnectionAdapter;
use DDD\Domain\AI\Services\Connections\AgentConnectionMailSignatureService;

/**
 * The signature service without a database: signatures and versions live in this object (ids counted up), the
 * provider's signatures come from the adapter given (or none). For the mail tool and signature tests.
 */
class InMemoryMailSignatureService extends AgentConnectionMailSignatureService
{
    /** @var AgentConnectionMailSignature[] */
    public array $signatures = [];

    /** @var AgentConnectionMailSignatureVersion[] by id */
    public array $versions = [];

    public int $nextId = 1;

    public function __construct(public ?MailSignaturesAgentConnectionAdapter $providerSignatures = null)
    {
    }

    protected function findMissingSignatureTablesReason(): ?string
    {
        return null;
    }

    public function findProviderSignatures(AgentConnection $agentConnection): ?MailSignaturesAgentConnectionAdapter
    {
        return $this->providerSignatures;
    }

    public function findSignaturesOfConnection(AgentConnection $agentConnection): AgentConnectionMailSignatures
    {
        $agentConnectionMailSignatures = new AgentConnectionMailSignatures();
        foreach ($this->signatures as $agentConnectionMailSignature) {
            if ((int)$agentConnectionMailSignature->agentConnectionId === (int)$agentConnection->id) {
                $agentConnectionMailSignatures->add($agentConnectionMailSignature);
            }
        }
        return $agentConnectionMailSignatures;
    }

    public function findVersionsOfSignature(AgentConnectionMailSignature $agentConnectionMailSignature): AgentConnectionMailSignatureVersions
    {
        $ownVersions = [];
        foreach ($this->versions as $version) {
            if ((int)$version->agentConnectionMailSignatureId === (int)$agentConnectionMailSignature->id) {
                $ownVersions[(int)$version->versionNumber] = $version;
            }
        }
        krsort($ownVersions);
        $agentConnectionMailSignatureVersions = new AgentConnectionMailSignatureVersions();
        foreach ($ownVersions as $version) {
            $agentConnectionMailSignatureVersions->add($version);
        }
        return $agentConnectionMailSignatureVersions;
    }

    public function findVersion(int $versionId): ?AgentConnectionMailSignatureVersion
    {
        return $this->versions[$versionId] ?? null;
    }

    protected function persist(AgentConnectionMailSignature|AgentConnectionMailSignatureVersion $entity): void
    {
        if (!isset($entity->id)) {
            $entity->id = $this->nextId++;
        }
        if ($entity instanceof AgentConnectionMailSignatureVersion) {
            $this->versions[(int)$entity->id] = $entity;
            return;
        }
        $this->signatures[(int)$entity->id] = $entity;
    }
}
