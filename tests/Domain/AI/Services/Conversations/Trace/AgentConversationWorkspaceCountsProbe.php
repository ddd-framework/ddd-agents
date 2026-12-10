<?php

declare(strict_types=1);

namespace DDD\Tests\Agents\Domain\AI\Services\Conversations\Trace;

use DDD\Domain\AI\Entities\Conversations\AIConversation;
use DDD\Domain\AI\Entities\Conversations\FileChanges\AIConversationFileChanges;
use DDD\Domain\AI\Entities\Conversations\Messages\AIConversationMessages;
use DDD\Domain\AI\Entities\Conversations\Trace\AgentConversationRounds;
use DDD\Domain\AI\Services\Conversations\Trace\AgentConversationTraceService;
use DDD\Domain\AI\Services\Conversations\Trace\AgentConversationWorkspaceService;

/** The workspace service on fixture rows: the conversation's rows and file changes come from properties, no database. */
class AgentConversationWorkspaceCountsProbe extends AgentConversationWorkspaceService
{
    public ?AIConversationFileChanges $fixtureFileChanges = null;

    public ?AIConversationMessages $fixtureMessages = null;

    public function buildConversationFilesForTest(AIConversationFileChanges $fileChanges, AIConversationMessages $messages, ?AgentConversationRounds $agentConversationRounds): array
    {
        return $this->buildConversationFiles($fileChanges, $this->collectToolCallMessages($messages), $agentConversationRounds);
    }

    protected function findFileChangesOfConversation(AIConversation $conversation): AIConversationFileChanges
    {
        return $this->fixtureFileChanges ?? new AIConversationFileChanges();
    }

    protected function getDetachWindowMs(): int
    {
        return 30000;
    }

    protected function getTraceService(): AgentConversationTraceService
    {
        $traceService = new AgentConversationTraceServiceWithFixtureReads();
        $traceService->fixtureMessages = $this->fixtureMessages?->getElements() ?? [];
        return $traceService;
    }
}
