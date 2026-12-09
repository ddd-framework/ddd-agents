<?php

declare(strict_types=1);

namespace DDD\Tests\Agents\Domain\AI\Services\Conversations\FileChanges;

use DDD\Domain\AI\Entities\Conversations\AIConversation;
use DDD\Domain\AI\Entities\Conversations\FileChanges\AgentConversationFileReferences;
use DDD\Domain\AI\Entities\Conversations\FileChanges\AgentConversationFileState;
use DDD\Domain\AI\Entities\Conversations\FileChanges\AgentConversationFileStates;
use DDD\Domain\AI\Services\Conversations\FileChanges\AgentConversationFileStatesProvider;

/** A drive that answers one readable file and, when asked, one file outside the reader's rights (with node and reason). */
class AgentConversationFileStatesProviderDouble implements AgentConversationFileStatesProvider
{
    public bool $askedWithStateOutsideReaderRights = false;

    public function findFileStates(AIConversation $conversation, AgentConversationFileReferences $agentConversationFileReferences, bool $withStateOutsideReaderRights = false): AgentConversationFileStates
    {
        $this->askedWithStateOutsideReaderRights = $withStateOutsideReaderRights;
        $agentConversationFileStates = new AgentConversationFileStates();
        $readableState = AgentConversationFileState::of('|own.png', AgentConversationFileState::STATE_RELEASED, true);
        $readableState->driveNodeId = 11;
        $readableState->driveSpaceId = 31;
        $agentConversationFileStates->add($readableState);
        $foreignState = AgentConversationFileState::of('secret|Plan.pdf', $withStateOutsideReaderRights ? AgentConversationFileState::STATE_PENDING_SCAN : null, false);
        $foreignState->driveNodeId = 12;
        $foreignState->driveSpaceId = 99;
        $foreignState->refusalReason = 'scan queued';
        $agentConversationFileStates->add($foreignState);
        return $agentConversationFileStates;
    }
}
