<?php

declare(strict_types=1);

namespace DDD\Tests\Agents\Domain\AI\Services\Conversations\BackgroundWork;

use DDD\Domain\AI\Entities\Conversations\AIConversation;
use DDD\Domain\AI\Entities\Conversations\A2A\AIConversationTaskPushNotificationConfigMemo;
use DDD\Domain\AI\Services\Conversations\AIConversationRealtimeSignalService;

/** The realtime signal of the purpose-close stage: every published status is kept. */
class PurposeCloseRealtimeSignalServiceDouble extends AIConversationRealtimeSignalService
{
    /** @var string[] the published statuses, in order */
    public array $publishedStatuses = [];

    public function __construct()
    {
        // The parent service is container-managed and holds no constructor state.
    }

    public function publishChangeSignal(AIConversation $conversation, string $runStatus, ?AIConversationTaskPushNotificationConfigMemo $pushConfigMemo = null): void
    {
        $this->publishedStatuses[] = $runStatus;
    }
}
