<?php

declare(strict_types=1);

namespace DDD\Tests\Agents\Support\Connections;

use DDD\Domain\AI\Entities\Connections\AgentConnection;
use DDD\Domain\AI\Entities\Connections\AgentConnectionAccountLinks;
use DDD\Domain\AI\Entities\Connections\AgentConnectionRelease;
use DDD\Domain\AI\Services\Connections\AgentConnectionAccess;
use DDD\Domain\AI\Services\Connections\AgentConnectionReach;
use DDD\Domain\AI\Entities\Connections\AgentConnections;
use Throwable;

/**
 * The in-memory connections service with account links and a record of the provider failures it was asked to count
 * (no database: the counting itself is the real service's, tested elsewhere).
 */
class SlackWorkspaceAgentConnectionsService extends InMemoryAgentConnectionsService
{
    public AgentConnectionAccountLinks $accountLinks;

    /** @var string[] the class names of the failures handed to {@see recordProviderCallFailure()}, in order */
    public array $recordedProviderFailures = [];

    public function __construct()
    {
        parent::__construct();
        $this->accountLinks = new AgentConnectionAccountLinks();
    }

    /** @var AgentConnection[] the connections the signed-in account may use through a release (the list screen) */
    public array $usableConnections = [];

    /** @var AgentConnection[] the system connections of the stage (the list screen, with the system right) */
    public array $systemConnections = [];

    /** @var AgentConnectionRelease|null The release through which the signed-in account reaches every connection; null = the default rule */
    public ?AgentConnectionRelease $accessRelease = null;

    public function getAccessOfAccount(AgentConnection $agentConnection, int $accountId, AgentConnectionReach $agentConnectionReach, ?string $capability = null): ?AgentConnectionAccess
    {
        if ($this->accessRelease !== null) {
            return AgentConnectionAccess::throughRelease($this->accessRelease);
        }
        return parent::getAccessOfAccount($agentConnection, $accountId, $agentConnectionReach, $capability);
    }

    public function findOfStage(?int $ownerAccountId = null, bool $onlySystem = false, ?string $provider = null): AgentConnections
    {
        $agentConnections = AgentConnections::newInstance();
        foreach ($onlySystem ? $this->systemConnections : [] as $agentConnection) {
            $agentConnections->add($agentConnection);
        }
        return $agentConnections;
    }

    public function findUsableConnectionsOfAccount(int $accountId, AgentConnectionReach $agentConnectionReach): AgentConnections
    {
        $agentConnections = AgentConnections::newInstance();
        foreach ($this->usableConnections as $agentConnection) {
            $agentConnections->add($agentConnection);
        }
        return $agentConnections;
    }

    public function findAccountLinksOfConnection(AgentConnection $agentConnection): AgentConnectionAccountLinks
    {
        return $this->accountLinks;
    }

    public function recordProviderCallFailure(AgentConnection $agentConnection, Throwable $callFailure, string $context = ''): string
    {
        $this->recordedProviderFailures[] = $callFailure::class;
        return $this->isInternalProviderCallFailure($callFailure) ? static::FAILURE_OUTCOME_NOT_COUNTED : static::FAILURE_OUTCOME_COUNTED;
    }
}
