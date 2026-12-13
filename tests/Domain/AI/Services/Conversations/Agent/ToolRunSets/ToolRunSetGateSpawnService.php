<?php

declare(strict_types=1);

namespace DDD\Tests\Agents\Domain\AI\Services\Conversations\Agent\ToolRunSets;

use DDD\Domain\AI\Entities\Conversations\Agent\AgentDelegationRequestFromToolResult;
use DDD\Domain\AI\Entities\Conversations\AIConversation;
use DDD\Domain\AI\Services\Conversations\Agent\AIConversationDelegationSpawnService;

/** The spawn service with its gate for a sub-agent's set of tool runs made public */
class ToolRunSetGateSpawnService extends AIConversationDelegationSpawnService
{
    public function allowsSubAgentToStartToolRunSet(AIConversation $parentConversation, AgentDelegationRequestFromToolResult $delegationRequest, bool $asyncDelegations): bool
    {
        return $this->allowsDelegationChildToStartToolRunSet($parentConversation, $delegationRequest, $asyncDelegations);
    }
}
