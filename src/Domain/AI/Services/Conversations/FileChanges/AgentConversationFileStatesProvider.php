<?php

declare(strict_types=1);

namespace DDD\Domain\AI\Services\Conversations\FileChanges;

use DDD\Domain\AI\Entities\Conversations\AIConversation;
use DDD\Domain\AI\Entities\Conversations\FileChanges\AgentConversationFileReferences;
use DDD\Domain\AI\Entities\Conversations\FileChanges\AgentConversationFileStates;
use Symfony\Component\DependencyInjection\Attribute\AutoconfigureTag;

/**
 * The port that answers the state of a conversation's files at display time: released, pending scan, blocked, quarantined, and whether the reader may open the file. The drive owns
 * the state; ddd-agents never stores it. Implemented by the drive package over its service, read under the READER's
 * own drive rights, one call per page of files.
 *
 * Never throws: a file the provider cannot look up is not in the answer. One implementation per host (tag
 * {@see TAG}; the first one wins, {@see AgentConversationFileStatesService}).
 */
#[AutoconfigureTag(AgentConversationFileStatesProvider::TAG)]
interface AgentConversationFileStatesProvider
{
    public const string TAG = 'ai.agent_conversation_file_states_provider';

    /**
     * The states of a page of files. `$withStateOutsideReaderRights` (the host switch
     * `AI.conversationFiles.scanStateForEveryReader`, on by default): a file the reader may not read gets its
     * scan state by a system read, and ONLY the state: `isVisibleToReader` false, no node, no space, no refusal reason;
     * preview and download stay bound to the reader's own drive rights.
     */
    public function findFileStates(AIConversation $conversation, AgentConversationFileReferences $agentConversationFileReferences, bool $withStateOutsideReaderRights = false): AgentConversationFileStates;
}
