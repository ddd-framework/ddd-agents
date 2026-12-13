<?php

declare(strict_types=1);

namespace DDD\Tests\Agents\Domain\AI\Services\Conversations\LoopExits;

use DDD\Domain\AI\Entities\Conversations\Agent\AgentDelegationRequestFromToolResult;
use DDD\Domain\AI\Entities\Conversations\Agent\AgentRun;
use DDD\Domain\AI\Entities\Conversations\Agent\Turns\AgentTransientMessageIds;
use DDD\Domain\AI\Entities\Conversations\AIConversation;
use DDD\Domain\AI\Entities\Conversations\Messages\ToolCall;
use DDD\Domain\AI\Services\Conversations\Agent\AgentChildTurnRunnerInterface;
use DDD\Presentation\Mcp\Agents\AgentConsoleStream;

/**
 * The spawn of a tool result's tasks in the loop-exit stage: no child is written; the decision whether the turn parks
 * is the real one ({@see runsToolRunSetWithoutParking()}): a set of model-less tool runs lets the turn go on, any other
 * async request parks it as before (the platform's wait row is recorded)
 */
class LoopExitToolRunSetSpawnServiceDouble extends LoopExitDelegationSpawnServiceDouble
{
    public function spawnSubAgentsRequestedByToolResult(
        AgentRun $agentRun,
        AgentChildTurnRunnerInterface $agentChildTurnRunner,
        AIConversation $parentConversation,
        ToolCall $completedToolCall,
        AgentTransientMessageIds $transientMessageIds,
        ?string $modelNameOverride,
        ?AgentConsoleStream $consoleStream,
        bool $asyncDelegations
    ): bool {
        $delegationRequest = AgentDelegationRequestFromToolResult::fromStructuredContent($completedToolCall->getDecodedResult()->structuredContent, (int)($parentConversation->id ?? 0));
        if (!$delegationRequest->declaresTasks) {
            return false;
        }
        $runsAsync = $asyncDelegations && isset($parentConversation->id);
        if ($this->runsToolRunSetWithoutParking($parentConversation, $delegationRequest, $runsAsync)) {
            $agentRun->startedToolRunSetInThisTurn = true;
            $this->eventLog->record('tool run set started, the turn goes on');
            return false;
        }
        $this->eventLog->record('sub-agents started, the turn parks');
        return $runsAsync;
    }

    public function appendPlatformWaitForSubAgentsRow(AgentRun $agentRun, AIConversation $parentConversation, AgentTransientMessageIds $transientMessageIds, ?AgentConsoleStream $consoleStream): void
    {
        $this->eventLog->record('platform wait row');
    }
}
