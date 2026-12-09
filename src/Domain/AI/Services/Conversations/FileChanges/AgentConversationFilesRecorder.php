<?php

declare(strict_types=1);

namespace DDD\Domain\AI\Services\Conversations\FileChanges;

use DDD\Domain\AI\Entities\Conversations\FileChanges\AgentConversationDownloadedFiles;
use DDD\Domain\AI\Entities\Conversations\FileChanges\AgentConversationFileOrigin;
use Symfony\Component\DependencyInjection\Attribute\AutoconfigureTag;

/**
 * The port through which a tool that downloads files reports what it stored, so the conversation's file list
 * ("Arbeitsbereich") shows downloads beside every other file change.
 * Implemented by the drive package beside its file changes (it knows the mount and the node of a stored path); the
 * browser's file sink calls it once per job slice with all files of the slice, never once per file.
 *
 * Fail-open: an implementation never throws to the caller; a file it cannot record is logged and left out. A file a
 * call looked for and did not store is no row: it is an issue of the call's outcome.
 *
 * One implementation per host (tag {@see TAG}; the first one wins, {@see AgentConversationFilesRecorderService}).
 */
#[AutoconfigureTag(AgentConversationFilesRecorder::TAG)]
interface AgentConversationFilesRecorder
{
    public const string TAG = 'ai.agent_conversation_files_recorder';

    /**
     * Records the downloaded files of one slice as `DOWNLOADED` changes of source `WEB` in one write.
     *
     * @return int the rows written
     */
    public function recordDownloadedFiles(AgentConversationFileOrigin $agentConversationFileOrigin, AgentConversationDownloadedFiles $agentConversationDownloadedFiles): int;
}
