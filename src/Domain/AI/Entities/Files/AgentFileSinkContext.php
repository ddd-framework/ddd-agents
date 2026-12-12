<?php

declare(strict_types=1);

namespace DDD\Domain\AI\Entities\Files;

use DDD\Domain\Base\Entities\ValueObject;

/**
 * Where and as whom an {@see \DDD\Domain\AI\Services\Files\AgentFileSink} keeps a tool's file: the agent space whose
 * own drive takes it (the scratch drive of an eval case's workspace instead, `workspaceKey`), the operator it is
 * written as, the conversation and the tool (for the version comment and the file changes of the call).
 */
class AgentFileSinkContext extends ValueObject
{
    /** @var int|null The agent space whose own drive takes the file */
    public ?int $agentSpaceId = null;

    /** @var int|null The account the file is written as (the operator of the call) */
    public ?int $accountId = null;

    /** @var int|null The conversation of the call */
    public ?int $conversationId = null;

    /** @var string|null The eval case's workspace: its scratch drive takes the file */
    public ?string $workspaceKey = null;

    /** @var string|null The tool that made the file */
    public ?string $toolName = null;

    public function uniqueKey(): string
    {
        return self::uniqueKeyStatic(($this->agentSpaceId ?? 0) . ':' . ($this->workspaceKey ?? '') . ':' . ($this->conversationId ?? 0) . ':' . ($this->toolName ?? ''));
    }
}
