<?php

declare(strict_types=1);

namespace DDD\Tests\Agents\Support\Connections;

use DDD\Domain\AI\Entities\Connections\AgentConnection;
use DDD\Domain\AI\Entities\Connections\AgentConnectionAccountLinks;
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
