<?php

declare(strict_types=1);

namespace DDD\Tests\Agents\Domain\AI\Services\Conversations;

use DDD\Domain\AI\Entities\Conversations\Agent\Turns\AgentToolCallFork;
use DDD\Domain\AI\Entities\Conversations\AIConversation;
use DDD\Domain\AI\Entities\Conversations\Messages\ToolCall;
use Symfony\Component\Process\Process;

/**
 * The fork-join service whose children are short sleeps (no console, no claim, no database): it counts the most
 * children that ran at once.
 */
class AgentToolCallForkJoinServiceWithShortChildrenDouble extends AgentToolCallForkJoinServiceInProjectDouble
{
    public int $mostChildrenRunningAtOnce = 0;

    /** @var Process[] */
    protected array $startedProcesses = [];

    /** The package's default script (the suite's kernel switches the children off) */
    public function getChildProcessConsoleScript(): ?string
    {
        return self::DEFAULT_CONSOLE_SCRIPT;
    }

    protected function startChildOfToolCall(AgentToolCallFork $agentToolCallFork, ToolCall $toolCall, AIConversation $conversation, string $consoleScriptPath, string $commandName): void
    {
        $process = new Process([PHP_BINARY, '-r', 'usleep(150000);']);
        $process->start();
        $this->startedProcesses[] = $process;
        $runningCount = count(array_filter($this->startedProcesses, static fn (Process $startedProcess): bool => $startedProcess->isRunning()));
        $this->mostChildrenRunningAtOnce = max($this->mostChildrenRunningAtOnce, $runningCount);
        $toolCallId = (string)$toolCall->toolCallId;
        $agentToolCallFork->processesByToolCallId[$toolCallId] = $process;
        $agentToolCallFork->messageIdsByToolCallId[$toolCallId] = $agentToolCallFork->callMessageIdsByToolCallId[$toolCallId];
        $agentToolCallFork->timeoutSecondsByToolCallId[$toolCallId] = 30;
    }
}
