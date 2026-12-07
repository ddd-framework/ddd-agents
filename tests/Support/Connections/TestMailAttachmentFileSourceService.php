<?php

declare(strict_types=1);

namespace DDD\Tests\Agents\Support\Connections;

use DDD\Domain\AI\Entities\Connections\AgentConnection;
use DDD\Domain\AI\Services\Connections\Adapters\MailAgentConnectionAdapter;
use DDD\Domain\AI\Services\Connections\AgentConnectionMailAttachmentFileSourceService;
use DDD\Domain\AI\Services\Connections\AgentConnectionOperationsService;
use DDD\Domain\AI\Services\Connections\AgentConnectionReach;
use DDD\Domain\AI\Services\Connections\AgentConnectionsService;
use DDD\Domain\AI\Services\Conversations\Agent\AgentToolCallScopeService;

/**
 * The mail attachment source of the tests: the connections are the board's in-memory rows (usable = owned by the
 * acting account or listed in `$usableConnectionIds`), the mailbox is a counting fake, the gate is the real one
 * without a database, the call scope and the cap are the test's.
 */
class TestMailAttachmentFileSourceService extends AgentConnectionMailAttachmentFileSourceService
{
    public MailAttachmentsGateOperationsService $gateOperationsService;

    public CountingFakeMailAgentConnectionAdapter $countingMailAdapter;

    public AgentToolCallScopeService $testToolCallScopeService;

    public int $maxAttachmentBytes = 1_000_000;

    /** @var int[] the connections the acting account reaches besides its own */
    public array $usableConnectionIds = [];

    public function __construct()
    {
        $this->gateOperationsService = new MailAttachmentsGateOperationsService();
        $this->countingMailAdapter = new CountingFakeMailAgentConnectionAdapter();
        $this->testToolCallScopeService = new AgentToolCallScopeService();
    }

    public function addConnection(AgentConnection $agentConnection): void
    {
        $this->gateOperationsService->boardConnectionsService->connectionsById[(int)$agentConnection->id] = $agentConnection;
    }

    protected function findUsableConnection(int $connectionId, int $actingAccountId, AgentConnectionReach $agentConnectionReach): ?AgentConnection
    {
        $agentConnection = $this->gateOperationsService->boardConnectionsService->connectionsById[$connectionId] ?? null;
        if ($agentConnection === null) {
            return null;
        }
        return (int)$agentConnection->accountId === $actingAccountId || in_array($connectionId, $this->usableConnectionIds, true) ? $agentConnection : null;
    }

    protected function findMailAdapterOfConnection(AgentConnection $agentConnection): ?MailAgentConnectionAdapter
    {
        return $this->countingMailAdapter;
    }

    public function getMaxAttachmentBytes(): int
    {
        return $this->maxAttachmentBytes;
    }

    protected function getAgentToolCallScopeService(): AgentToolCallScopeService
    {
        return $this->testToolCallScopeService;
    }

    protected function getOperationsService(): AgentConnectionOperationsService
    {
        return $this->gateOperationsService;
    }

    protected function getAgentConnectionsService(): AgentConnectionsService
    {
        return $this->gateOperationsService->boardConnectionsService;
    }
}
