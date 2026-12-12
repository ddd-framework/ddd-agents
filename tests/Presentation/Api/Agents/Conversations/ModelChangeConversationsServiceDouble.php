<?php

declare(strict_types=1);

namespace DDD\Tests\Agents\Presentation\Api\Agents\Conversations;

use DDD\Domain\AI\Entities\Conversations\AIConversation;
use DDD\Domain\AI\Services\Conversations\AIConversationsService;
use DDD\Infrastructure\Exceptions\NotFoundException;

/** The conversations the caller sees, and the model overrides the model change persisted. */
class ModelChangeConversationsServiceDouble extends AIConversationsService
{
    /** @var AIConversation[] The conversations the caller sees, by id */
    public array $visibleConversationsById = [];

    /** @var string[] The model names persisted, in order */
    public array $persistedModelNames = [];

    public function __construct()
    {
    }

    public function findVisibleToCustomer(int $aiConversationId): AIConversation
    {
        $conversation = $this->visibleConversationsById[$aiConversationId] ?? null;
        if (!$conversation instanceof AIConversation) {
            throw new NotFoundException("AIConversation {$aiConversationId} not found.");
        }
        return $conversation;
    }

    public function persistAiModelNameOverride(AIConversation $conversation): void
    {
        $this->persistedModelNames[] = (string)$conversation->aiModelNameOverride;
    }

    /** The double answers writes like reads: the caller's conversations are the ones it sees */
    public function findWritableByCustomer(int $aiConversationId): AIConversation
    {
        return $this->findVisibleToCustomer($aiConversationId);
    }
}
