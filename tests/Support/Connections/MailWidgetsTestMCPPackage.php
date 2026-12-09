<?php

declare(strict_types=1);

namespace DDD\Tests\Agents\Support\Connections;

use DDD\Domain\AI\Entities\Connections\AgentConnection;
use DDD\Domain\AI\Entities\Conversations\Agent\AgentToolCallProvenance;
use DDD\Domain\AI\Services\Connections\AgentConnectionMailSignatureService;
use DDD\Domain\AI\Services\Connections\AgentConnectionOperationsService;
use DDD\Presentation\Mcp\Client\Connections\AgentConnectionsMailMCPPackage;

/**
 * The mail tools on one connection, one scripted mailbox and the recording gate of the mail widget tests: no
 * connection lookup, no label boundary, no database.
 */
class MailWidgetsTestMCPPackage extends AgentConnectionsMailMCPPackage
{
    public function __construct(
        public AgentConnection $testConnection,
        public ScriptedMailAgentConnectionAdapter $testMailAdapter,
        public MailWidgetsTestOperationsService $testOperationsService
    ) {
    }

    protected function resolveConnection(AgentToolCallProvenance $callProvenance, ?string $connectionReference, string $capability = ''): AgentConnection
    {
        return $this->testConnection;
    }

    protected function getCapabilityAdapter(AgentConnection $agentConnection, string $capabilityInterface): object
    {
        return $this->testMailAdapter;
    }

    protected function getOperationsService(): AgentConnectionOperationsService
    {
        return $this->testOperationsService;
    }

    protected function findAllowedBoundaryValues(AgentConnection $agentConnection, AgentToolCallProvenance $callProvenance, string $boundaryKind): ?array
    {
        return null;
    }

    protected function findActingAccountId(AgentToolCallProvenance $callProvenance): int
    {
        return 1;
    }

    /** No database: signatures in memory (since 0.41.0 every draft asks for the address's signature) */
    public ?InMemoryMailSignatureService $testMailSignatureService = null;

    protected function getMailSignatureService(): AgentConnectionMailSignatureService
    {
        return $this->testMailSignatureService ??= new InMemoryMailSignatureService();
    }
}
