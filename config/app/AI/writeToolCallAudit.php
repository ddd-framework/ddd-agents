<?php

declare(strict_types=1);

/**
 * The audit of writing tool calls (`AI.writeToolCallAudit`, read per key as a setting): with `enabled` every finished
 * call of an admin-audience tool that writes or deletes (or declares no effect) leaves one row in the table of
 * {@see \DDD\Domain\AI\Entities\Conversations\WriteToolCalls\AgentWriteToolCall}, refused and failed calls included. Off
 * by default: create the table first (`app:entity:show-sql AgentWriteToolCall`), then switch it on. While it is on, a
 * row that cannot be stored fails the call's hook (the call's own result stays as it was).
 */
return [
    'enabled' => false,
];
