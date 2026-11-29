<?php

declare(strict_types=1);

/**
 * The record changes of writing tool calls (`Config::get('AI.toolCallRecordChanges')`, read by
 * {@see \DDD\Domain\AI\Repo\DB\Conversations\RecordChanges\AgentToolCallRecordChangeCapture}): while a WRITE or
 * DELETE tool runs, the capture keeps every record the call writes by id with each field before and after.
 *
 * `bookkeepingTables`: tables the application writes ALONGSIDE every tool call (an audit log of the calls, a usage
 * counter) — never a change the call made, so the capture leaves them out. The agent's own tables (messages,
 * conversations, turn and trace events, usage logs, cache invalidations) are left out by the package itself. A host
 * replaces this file whole.
 */
return [
    'bookkeepingTables' => [],
];
