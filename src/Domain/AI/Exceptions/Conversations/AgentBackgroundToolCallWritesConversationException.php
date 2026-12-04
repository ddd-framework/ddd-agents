<?php

declare(strict_types=1);

namespace DDD\Domain\AI\Exceptions\Conversations;

use LogicException;

/**
 * A tool declared #[MCPToolRunsAsBackgroundJob] tried to write a row or a state of the conversation while it ran in the
 * worker of its background job (`tool.call`). The worker holds no run claim: the write would land beside the turn,
 * unfenced. A wrong declaration fails loudly here ({@see \DDD\Domain\AI\Entities\Conversations\BackgroundJobs\ToolCalls\AgentBackgroundToolCallWriteGuard});
 * remove the attribute from the tool or move the write out of it.
 */
class AgentBackgroundToolCallWritesConversationException extends LogicException
{
    public function __construct(public readonly string $toolName, public readonly string $writerName)
    {
        parent::__construct(
            "Tool '{$toolName}' runs as a background job and must not write the conversation ({$writerName}). "
            . 'Remove #[MCPToolRunsAsBackgroundJob] from the tool or move the write out of it.'
        );
    }
}
