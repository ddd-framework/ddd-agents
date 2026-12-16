<?php

declare(strict_types=1);

namespace DDD\Tests\Agents\Integration\Conversations\Compaction;

use DDD\Domain\AI\Entities\Conversations\AIConversation;
use DDD\Domain\AI\Services\Conversations\AIConversationsService;

/** The conversations service without the display summary's model call (the finalize chain refreshes it at its end). */
class ConversationsServiceWithoutSummaryCall extends AIConversationsService
{
    public int $summaryRefreshCount = 0;

    public function generateAndPersistSummary(AIConversation $conversation, bool $async = false, bool $forceFullRebuild = false): void
    {
        $this->summaryRefreshCount++;
    }
}
