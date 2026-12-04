<?php

declare(strict_types=1);

namespace DDD\Tests\Agents\Domain\AI\Services\Conversations\BackgroundWork;

use DDD\Domain\AI\Entities\Conversations\AIConversation;
use DDD\Domain\AI\Services\Conversations\AIConversationRunClaimsService;

/** The claim of the short wait: the heartbeat always holds; no sub-agent run is asked about directly any more. */
class ShortWaitRunClaimsServiceDouble extends AIConversationRunClaimsService
{
    public function __construct()
    {
        // The parent service is container-managed and holds no constructor state.
    }

    public function heartbeat(AIConversation $conversation, string $runToken): bool
    {
        return true;
    }
}
