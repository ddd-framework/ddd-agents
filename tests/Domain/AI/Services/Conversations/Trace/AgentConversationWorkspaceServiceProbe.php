<?php

declare(strict_types=1);

namespace DDD\Tests\Agents\Domain\AI\Services\Conversations\Trace;

use DDD\Domain\AI\Entities\Conversations\AIConversation;
use DDD\Domain\AI\Entities\Conversations\FileChanges\AIConversationFileChanges;
use DDD\Domain\AI\Entities\Conversations\Messages\AIConversationMessages;
use DDD\Domain\AI\Entities\Conversations\Trace\AgentConversationRounds;
use DDD\Domain\AI\Entities\Conversations\Trace\AgentInspectConversationFile;
use DDD\Domain\AI\Entities\Conversations\Trace\AgentInspectConversationFilesQuery;
use DDD\Domain\AI\Entities\Conversations\Trace\AgentInspectMissingFiles;
use DDD\Domain\AI\Services\Conversations\FileChanges\AgentConversationFileStatesService;
use DDD\Domain\AI\Services\Conversations\Trace\AgentConversationWorkspaceService;

/** Opens the protected steps of the workspace service; the shown widgets come from a text. */
class AgentConversationWorkspaceServiceProbe extends AgentConversationWorkspaceService
{
    public string $shownWidgetsText = '';

    public ?AgentConversationFileStatesService $fileStatesService = null;

    public function buildConversationFilesForTest(AIConversationFileChanges $fileChanges, AIConversationMessages $toolCallMessages, AgentConversationRounds $agentConversationRounds): array
    {
        return $this->buildConversationFiles($fileChanges, $toolCallMessages, $agentConversationRounds);
    }

    public function applyShownAndPostedForTest(AIConversation $conversation, array $conversationFiles, AIConversationMessages $toolCallMessages): void
    {
        $this->applyShownAndPosted($conversation, $conversationFiles, $toolCallMessages);
    }

    public function matchesFiltersForTest(AgentInspectConversationFile $conversationFile, AgentInspectConversationFilesQuery $query, bool $withRound = true): bool
    {
        return $this->matchesFilters($conversationFile, $query, $withRound);
    }

    public function buildMissingFilesForTest(AIConversationMessages $toolCallMessages, AgentConversationRounds $agentConversationRounds): AgentInspectMissingFiles
    {
        return $this->buildMissingFiles($toolCallMessages, $agentConversationRounds);
    }

    /** @param AgentInspectConversationFile[] $conversationFiles */
    public function applyFileStatesForTest(AIConversation $conversation, array $conversationFiles): void
    {
        $this->applyFileStates($conversation, $conversationFiles);
    }

    protected function getFileStatesService(): AgentConversationFileStatesService
    {
        return $this->fileStatesService ?? parent::getFileStatesService();
    }

    protected function readShownWidgetsText(AIConversation $conversation): string
    {
        return $this->shownWidgetsText;
    }
}
