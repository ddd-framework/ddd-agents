<?php

declare(strict_types=1);

namespace DDD\Tests\Agents\Support\Connections;

use DDD\Domain\AI\Entities\Connections\Adapters\AgentConnectionContactsScope;
use DDD\Domain\AI\Entities\Connections\AgentConnection;
use DDD\Domain\AI\Entities\Connections\AgentConnections;
use DDD\Domain\AI\Entities\Conversations\Agent\AgentToolCallProvenance;
use DDD\Domain\AI\Services\Connections\Adapters\ContactsAgentConnectionAdapter;
use DDD\Domain\AI\Services\Connections\Adapters\Fake\FakeAgentConnectionAdapter;
use DDD\Domain\AI\Services\Connections\AgentConnectionOperationsService;
use DDD\Domain\AI\Services\Connections\AgentConnectionsService;
use DDD\Presentation\Mcp\Client\Connections\AgentConnectionsContactsMCPPackage;

/**
 * The contacts tools over the fake adapter, without a database: the named connection is always `$agentConnection`
 * (a search without a connection walks `$usableConnections`), the scope allows everything, the acting account is 1 and
 * the gate records ({@see RecordingContactsAgentConnectionOperationsService}).
 */
class RecordingContactsMCPPackage extends AgentConnectionsContactsMCPPackage
{
    public AgentConnection $agentConnection;

    public AgentConnections $usableConnections;

    public RecordingContactsAgentConnectionOperationsService $recordingOperationsService;

    public InMemoryAgentConnectionsService $inMemoryConnectionsService;

    public function __construct()
    {
        $this->agentConnection = static::buildConnection(12, 'Anna (Google)', 'anna@example.org');
        $this->usableConnections = AgentConnections::newInstance();
        $this->usableConnections->add($this->agentConnection);
        $this->recordingOperationsService = new RecordingContactsAgentConnectionOperationsService();
        $this->inMemoryConnectionsService = new InMemoryAgentConnectionsService();
    }

    public static function buildConnection(int $connectionId, string $displayName, string $externalAddress): AgentConnection
    {
        $agentConnection = AgentConnection::newInstance();
        $agentConnection->id = $connectionId;
        $agentConnection->displayName = $displayName;
        $agentConnection->externalAddress = $externalAddress;
        $agentConnection->provider = 'GOOGLE';
        $agentConnection->status = AgentConnection::STATUS_CONNECTED;
        $agentConnection->ownership = AgentConnection::OWNERSHIP_ACCOUNT_GRANTED;
        $agentConnection->accountId = 1;
        return $agentConnection;
    }

    protected function resolveConnection(AgentToolCallProvenance $callProvenance, ?string $connectionReference, string $capability = ''): AgentConnection
    {
        return $this->agentConnection;
    }

    protected function findUsableConnections(AgentToolCallProvenance $callProvenance): AgentConnections
    {
        return $this->usableConnections;
    }

    protected function findActingAccountId(AgentToolCallProvenance $callProvenance): int
    {
        return 1;
    }

    protected function buildContactsScope(AgentConnection $agentConnection, AgentToolCallProvenance $callProvenance): AgentConnectionContactsScope
    {
        return AgentConnectionContactsScope::newInstance();
    }

    protected function getContactsAdapter(AgentConnection $agentConnection): ContactsAgentConnectionAdapter
    {
        return new FakeAgentConnectionAdapter();
    }

    protected function getOperationsService(): AgentConnectionOperationsService
    {
        return $this->recordingOperationsService;
    }

    protected function getAgentConnectionsService(): AgentConnectionsService
    {
        return $this->inMemoryConnectionsService;
    }
}
