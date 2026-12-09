<?php

declare(strict_types=1);

namespace DDD\Domain\AI\Exceptions\Connections;

use DDD\Infrastructure\Logging\IssuesGroupDiscriminatorInterface;
use RuntimeException;

/**
 * Never thrown: the carrier of one chat message whose files beyond the limit were not taken, written to the issues log
 * as a WARNING ({@see \DDD\Domain\AI\Services\Connections\Adapters\Slack\SlackAgentConnectionAdapter::reportDroppedFilesOfEvent()}).
 * Its message names the counts and the setting, never a file name or text; one error group for every such message,
 * so the issues log counts them.
 */
class AgentConnectionChatFilesDroppedException extends RuntimeException implements IssuesGroupDiscriminatorInterface
{
    public function getIssuesGroupDiscriminator(): string
    {
        return 'agentConnectionChatFilesDropped';
    }
}
