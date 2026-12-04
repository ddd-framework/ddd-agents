<?php

declare(strict_types=1);

namespace DDD\Domain\AI\Entities\Conversations\BackgroundJobs\ToolCalls;

use DDD\Domain\AI\Exceptions\Conversations\AgentBackgroundToolCallWritesConversationException;

/**
 * The runtime guard of #[MCPToolRunsAsBackgroundJob]: while a tool's body runs in the worker of its background job
 * (`tool.call`, {@see \DDD\Domain\AI\Services\Conversations\Agent\AgentToolCallExecutionService::executeToolCallWithGatePass()}),
 * the writers of the conversation (every claim-fenced write of its rows, the task plan, the working state and the
 * context slices) throw {@see AgentBackgroundToolCallWritesConversationException}. Process state of one call: opened
 * right before the executor runs the body, closed in a `finally` right after it, forgotten for every new worker job.
 */
class AgentBackgroundToolCallWriteGuard
{
    /** @var string|null The tool whose body runs in the worker now; null otherwise */
    protected static ?string $guardedToolName = null;

    public static function open(string $toolName): void
    {
        static::$guardedToolName = $toolName !== '' ? $toolName : '?';
    }

    public static function close(): void
    {
        static::$guardedToolName = null;
    }

    public static function isOpen(): bool
    {
        return static::$guardedToolName !== null;
    }

    /**
     * @param string $writerName The writer that was asked to write (named in the error)
     * @throws AgentBackgroundToolCallWritesConversationException while a tool body runs in the worker of its job
     */
    public static function assertNoConversationWrite(string $writerName): void
    {
        if (static::$guardedToolName !== null) {
            throw new AgentBackgroundToolCallWritesConversationException(static::$guardedToolName, $writerName);
        }
    }
}
