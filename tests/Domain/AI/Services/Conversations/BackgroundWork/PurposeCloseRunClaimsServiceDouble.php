<?php

declare(strict_types=1);

namespace DDD\Tests\Agents\Domain\AI\Services\Conversations\BackgroundWork;

use DDD\Domain\AI\Entities\Conversations\AIConversation;
use DDD\Domain\AI\Services\Conversations\AIConversationRunClaimsService;

/** The run claims of the purpose-close stage: the guarded close is counted and always wins. */
class PurposeCloseRunClaimsServiceDouble extends AIConversationRunClaimsService
{
    /** @var int[] the conversations closed, in order */
    public array $closedConversationIds = [];

    public function __construct()
    {
        // The parent service is container-managed and holds no constructor state.
    }

    public function closeConversation(AIConversation $conversation): bool
    {
        $this->closedConversationIds[] = $conversation->id;
        return true;
    }
}
