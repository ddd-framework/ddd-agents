<?php

declare(strict_types=1);

namespace DDD\Tests\Agents\Domain\AI\Services\Conversations;

use DDD\Domain\AI\Entities\Conversations\AIConversation;
use DDD\Domain\AI\Entities\Conversations\Messages\AIConversationMessages;
use DDD\Domain\AI\Services\Conversations\AIConversationMessagesService;

/** Messages whose newest page is the one the test hands in; the page sizes asked for are recorded. */
class MessagesServiceWithScriptedNewestMessagesDouble extends AIConversationMessagesService
{
    /** @var array<int|null> The limits asked for, in order */
    public array $recordedLimits = [];

    public function __construct(protected AIConversationMessages $newestMessages)
    {
    }

    public function findAllMessagesForConversationInOrder(
        AIConversation $aiConversation,
        ?int $offset = null,
        ?int $limit = null,
        bool $useEntityRegistrCache = true
    ): ?AIConversationMessages {
        $this->recordedLimits[] = $limit;
        return $this->newestMessages;
    }
}
