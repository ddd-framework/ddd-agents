<?php

declare(strict_types=1);

namespace DDD\Tests\Agents\Domain\AI\Services\Conversations\Privacy;

use DDD\Domain\AI\Entities\Conversations\AIConversation;
use DDD\Tests\Agents\Support\ReversibleAIConversationContentCodecService;

/** The reversible test codec with the private conversations named by id (no row is read) */
class FixedPrivateConversationsCodecServiceDouble extends ReversibleAIConversationContentCodecService
{
    /** @var int[] The conversations that are private */
    public array $privateConversationIds = [];

    public function isConversationContentPrivate(AIConversation|int $conversation): bool
    {
        if ($conversation instanceof AIConversation) {
            return $conversation->isContentPrivate();
        }
        return in_array($conversation, $this->privateConversationIds, true);
    }
}
