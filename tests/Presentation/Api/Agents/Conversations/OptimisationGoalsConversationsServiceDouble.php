<?php

declare(strict_types=1);

namespace DDD\Tests\Agents\Presentation\Api\Agents\Conversations;

use DDD\Domain\AI\Entities\Conversations\AIConversation;
use DDD\Domain\AI\Services\Conversations\AIConversationsService;
use DDD\Infrastructure\Exceptions\NotFoundException;

/** The conversations the caller sees and the ones it may write. */
class OptimisationGoalsConversationsServiceDouble extends AIConversationsService
{
    /** @var AIConversation[] by id */
    public array $visibleConversationsById = [];

    /** @var int[] the ids the caller may write */
    public array $writableConversationIds = [];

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

    public function findWritableByCustomer(int $aiConversationId): AIConversation
    {
        if (!in_array($aiConversationId, $this->writableConversationIds, true)) {
            throw new NotFoundException("AIConversation {$aiConversationId} not found.");
        }
        return $this->findVisibleToCustomer($aiConversationId);
    }
}
