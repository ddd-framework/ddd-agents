<?php

declare(strict_types=1);

namespace DDD\Tests\Agents\Domain\AI\Services\Drives\FileSearch;

use DDD\Domain\AI\Entities\Conversations\AIConversation;
use DDD\Domain\AI\Entities\Conversations\Widgets\Composed\Bindings\ComposedViewToolCallResult;
use DDD\Domain\AI\Entities\Drives\AgentFileSearchArguments;
use DDD\Domain\AI\Entities\MCPPackages\ToolResult;
use DDD\Domain\AI\Services\Drives\AgentFileSearchResultsService;

/** The file search reads of the tests: the call's stored result and the run again are given, not read from a conversation */
class StoredCallAgentFileSearchResultsService extends AgentFileSearchResultsService
{
    /** @var ComposedViewToolCallResult[] The stored results by tool call id */
    public array $storedToolCallResultsByToolCallId = [];

    public ?ToolResult $toolResultOfSearchAgain = null;

    /** @var AgentFileSearchArguments[] The arguments each run again received */
    public array $searchAgainArguments = [];

    protected function findStoredToolCallResult(AIConversation $conversation, string $toolCallId): ?ComposedViewToolCallResult
    {
        return $this->storedToolCallResultsByToolCallId[$toolCallId] ?? null;
    }

    /** @var array<int, array<string, mixed>> The tool arguments each run with arguments (a place's next page) received */
    public array $toolArgumentsOfRuns = [];

    public ?ToolResult $toolResultOfRun = null;

    protected function runFindFilesWithArguments(AIConversation $conversation, string $toolCallId, array $toolArguments): ToolResult
    {
        $this->toolArgumentsOfRuns[] = $toolArguments;
        return $this->toolResultOfRun ?? new ToolResult('no run', true);
    }

    protected function runFindFilesAgain(AIConversation $conversation, string $toolCallId, AgentFileSearchArguments $agentFileSearchArguments): ToolResult
    {
        $this->searchAgainArguments[] = $agentFileSearchArguments;
        return $this->toolResultOfSearchAgain ?? new ToolResult('no run', true);
    }
}
