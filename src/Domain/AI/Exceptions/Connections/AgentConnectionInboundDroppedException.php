<?php

declare(strict_types=1);

namespace DDD\Domain\AI\Exceptions\Connections;

use DDD\Domain\AI\Entities\Connections\Adapters\AgentConnectionDroppedInbound;
use DDD\Infrastructure\Logging\IssuesGroupDiscriminatorInterface;
use RuntimeException;

/**
 * Never thrown: the carrier of one dropped inbound event that may have been a person's message, written to the issues
 * log as a WARNING ({@see \DDD\Domain\AI\Services\Connections\AgentConnectionDroppedInboundsService}). Its message is
 * {@see AgentConnectionDroppedInbound::describe()}; its error group is the reason, the adapter's reason and the
 * workspace ({@see AgentConnectionDroppedInbound::buildIssuesGroupKey()}; for a BOT_MESSAGE_WITH_PERSON record of
 * 0.40.1 also the app it was posted through), so one cause in one workspace is one group.
 */
class AgentConnectionInboundDroppedException extends RuntimeException implements IssuesGroupDiscriminatorInterface
{
    protected string $issuesGroupKey = '';

    public static function ofDroppedInbound(AgentConnectionDroppedInbound $agentConnectionDroppedInbound): static
    {
        $agentConnectionInboundDroppedException = new static($agentConnectionDroppedInbound->describe());
        $agentConnectionInboundDroppedException->issuesGroupKey = $agentConnectionDroppedInbound->buildIssuesGroupKey();
        return $agentConnectionInboundDroppedException;
    }

    public function getIssuesGroupDiscriminator(): string
    {
        return 'agentConnectionInboundDropped:' . $this->issuesGroupKey;
    }
}
