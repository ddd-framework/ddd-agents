<?php

declare(strict_types=1);

namespace DDD\Tests\Agents\Support\Connections;

use DDD\Domain\AI\Entities\Connections\AgentConnection;
use Throwable;

/** Counts the errors that would pause a connection, without a database */
class SlackColleagueErrorCountingConnectionsService extends InMemoryAgentConnectionsService
{
    /** @var string[] */
    public array $countedErrors = [];

    /** @var string[] */
    public array $expiredReasons = [];

    public function recordProviderError(AgentConnection $agentConnection, string $errorText): void
    {
        $this->countedErrors[] = $errorText;
    }

    public function markExpired(AgentConnection $agentConnection, string $reason): void
    {
        $this->expiredReasons[] = $reason;
    }

    protected function logInternalProviderCallFailure(AgentConnection $agentConnection, Throwable $callFailure, string $context, string $consequence = ''): void
    {
    }
}
