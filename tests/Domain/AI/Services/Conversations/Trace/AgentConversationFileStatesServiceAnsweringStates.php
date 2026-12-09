<?php

declare(strict_types=1);

namespace DDD\Tests\Agents\Domain\AI\Services\Conversations\Trace;

use DDD\Domain\AI\Entities\Conversations\AIConversation;
use DDD\Domain\AI\Entities\Conversations\FileChanges\AgentConversationFileReferences;
use DDD\Domain\AI\Entities\Conversations\FileChanges\AgentConversationFileStates;
use DDD\Domain\AI\Services\Conversations\FileChanges\AgentConversationFileStatesService;

/** The file states without a drive: answers the states a test set, whatever is asked. */
class AgentConversationFileStatesServiceAnsweringStates extends AgentConversationFileStatesService
{
    public function __construct(public AgentConversationFileStates $agentConversationFileStates)
    {
    }

    public function findFileStates(AIConversation $conversation, AgentConversationFileReferences $agentConversationFileReferences): AgentConversationFileStates
    {
        return $this->agentConversationFileStates;
    }
}
