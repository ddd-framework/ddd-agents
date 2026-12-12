<?php

declare(strict_types=1);

namespace DDD\Tests\Agents\Presentation\Api\Agents\Conversations;

use DDD\Domain\AI\Entities\Conversations\AIConversation;
use DDD\Domain\AI\Services\Conversations\AIConversationsService;
use DDD\Infrastructure\Exceptions\NotFoundException;

/** The conversations service answering the visibility read from the conversations the test made visible; reads nothing. */
class BackgroundJobsConversationsServiceDouble extends AIConversationsService
{
    /** @var AIConversation[] The conversations the caller sees, by id */
    public array $visibleConversationsById = [];

    /** @var int[] The ids the visibility read was asked for, in order */
    public array $askedConversationIds = [];

    public function __construct()
    {
    }

    public function findVisibleToCustomer(int $aiConversationId): AIConversation
    {
        $this->askedConversationIds[] = $aiConversationId;
        $conversation = $this->visibleConversationsById[$aiConversationId] ?? null;
        if (!$conversation instanceof AIConversation) {
            throw new NotFoundException("AIConversation {$aiConversationId} not found.");
        }
        return $conversation;
    }

    /** The double answers writes like reads: the caller's conversations are the ones it sees */
    public function findWritableByCustomer(int $aiConversationId): AIConversation
    {
        return $this->findVisibleToCustomer($aiConversationId);
    }
}
