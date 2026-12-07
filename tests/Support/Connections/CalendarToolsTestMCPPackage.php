<?php

declare(strict_types=1);

namespace DDD\Tests\Agents\Support\Connections;

use DDD\Domain\AI\Entities\Connections\AgentConnection;
use DDD\Domain\AI\Entities\Conversations\Agent\AgentToolCallProvenance;
use DDD\Domain\AI\Services\Connections\Adapters\Fake\FakeAgentConnectionAdapter;
use DDD\Domain\AI\Services\Connections\AgentConnectionCalendarFreeSlotsService;
use DDD\Domain\AI\Services\Connections\AgentConnectionOperationsService;
use DDD\Presentation\Mcp\Client\Connections\AgentConnectionsCalendarMCPPackage;

/**
 * The calendar tools on one FAKE connection without a database: the connection, the acting account and the calendar
 * boundary are fixtures; the gate is {@see CalendarToolsAgentConnectionOperationsService}.
 */
class CalendarToolsTestMCPPackage extends AgentConnectionsCalendarMCPPackage
{
    public const int ACTING_ACCOUNT_ID = 7;

    public AgentConnection $fixtureConnection;

    public CalendarToolsAgentConnectionOperationsService $fixtureOperationsService;

    /** @var string[]|null the allowed calendar ids (null = no boundary) */
    public ?array $fixtureAllowedCalendarIds = null;

    public function __construct()
    {
        $this->fixtureConnection = AgentConnection::newInstance();
        $this->fixtureConnection->id = 31;
        $this->fixtureConnection->provider = 'FAKE';
        $this->fixtureConnection->displayName = 'Work calendar';
        $this->fixtureConnection->externalAddress = 'owner@example.com';
        $this->fixtureConnection->status = AgentConnection::STATUS_CONNECTED;
        $this->fixtureOperationsService = new CalendarToolsAgentConnectionOperationsService();
    }

    protected function resolveConnection(AgentToolCallProvenance $callProvenance, ?string $connectionReference, string $capability = ''): AgentConnection
    {
        return $this->fixtureConnection;
    }

    protected function findActingAccountId(AgentToolCallProvenance $callProvenance): int
    {
        return static::ACTING_ACCOUNT_ID;
    }

    protected function findAllowedBoundaryValues(AgentConnection $agentConnection, AgentToolCallProvenance $callProvenance, string $boundaryKind): ?array
    {
        return $boundaryKind === static::BOUNDARY_CALENDAR ? $this->fixtureAllowedCalendarIds : null;
    }

    protected function getCapabilityAdapter(AgentConnection $agentConnection, string $capabilityInterface): object
    {
        return new FakeAgentConnectionAdapter();
    }

    protected function getOperationsService(): AgentConnectionOperationsService
    {
        return $this->fixtureOperationsService;
    }

    protected function getFreeSlotsService(): AgentConnectionCalendarFreeSlotsService
    {
        return new AgentConnectionCalendarFreeSlotsService();
    }
}
