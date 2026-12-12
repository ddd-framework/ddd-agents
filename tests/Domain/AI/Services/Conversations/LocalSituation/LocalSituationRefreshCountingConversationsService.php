<?php

declare(strict_types=1);

namespace DDD\Tests\Agents\Domain\AI\Services\Conversations\LocalSituation;

use DDD\Domain\AI\Entities\Conversations\AIConversation;
use DDD\Domain\AI\Services\Conversations\AIConversationsService;

/** Counts the local situation refreshes of {@see AIConversationsService::recordInboundMessageActivity()}; no database. */
class LocalSituationRefreshCountingConversationsService extends AIConversationsService
{
    public int $localSituationRefreshCount = 0;

    public function __construct()
    {
    }

    public function refreshLocalSituation(AIConversation $conversation): void
    {
        $this->localSituationRefreshCount++;
    }
}
