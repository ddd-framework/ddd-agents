<?php

declare(strict_types=1);

namespace DDD\Tests\Agents\Domain\AI\Services\Eval;

use DDD\Domain\AI\Entities\Conversations\AIConversation;
use DDD\Domain\AI\Entities\Conversations\Messages\AIConversationMessages;
use DDD\Domain\AI\Entities\Evals\AgentEvalRunOptions;
use DDD\Domain\AI\Services\Eval\AgentEvalRunnerService;

/**
 * The runner with a typed owner message recorded instead of written, and without a database: the rows a click wrote
 * are not read in, the process state is not reset, the stored rows are the ones the test gives (none: the set in
 * memory). The click itself is the runner's own.
 */
class AgentEvalRunnerServiceWithRecordedOwnerTurnsDouble extends AgentEvalRunnerService
{
    /** @var string[] The owner messages typed into the chat, in order */
    public array $typedOwnerMessages = [];

    /** @var AIConversationMessages|null The rows the database holds for the conversation; null = none read */
    public ?AIConversationMessages $storedMessages = null;

    public function startCase(): void
    {
        $this->startOwnerStepClicksOfCase();
    }

    public function sendFollowUp(AIConversation $conversation, string $followUpPrompt, AgentEvalRunOptions $agentEvalRunOptions): bool
    {
        return $this->sendOwnerFollowUp($conversation, $followUpPrompt, $agentEvalRunOptions);
    }

    protected function appendOwnerMessage(AIConversation $conversation, string $ownerMessageText, AgentEvalRunOptions $agentEvalRunOptions): void
    {
        $this->typedOwnerMessages[] = $ownerMessageText;
    }

    protected function appendStoredRowsMissingInMemory(AIConversation $conversation): void
    {
    }

    protected function resetProcessStateLikeANewWorkerJob(): void
    {
    }

    protected function findFreshMessagesOfStoredConversation(AIConversation $conversation): ?AIConversationMessages
    {
        return $this->storedMessages;
    }
}
