<?php

declare(strict_types=1);

namespace DDD\Tests\Agents\Domain\AI\Services\Conversations\RunRelease;

use DDD\Domain\AI\Entities\Conversations\AIConversation;
use DDD\Domain\AI\Services\Conversations\BackgroundJobs\AgentBackgroundJobNotificationsService;

/** The background-job notifications of the release stage: no job notification was lost; the conversations asked are kept. */
class RunReleaseBackgroundJobNotificationsServiceDouble extends AgentBackgroundJobNotificationsService
{
    /** @var int[] The conversation ids the turn head delivered lost notifications for. */
    public array $lostNotificationsDeliveredForConversationIds = [];

    public function __construct()
    {
        // The parent service is container-managed and holds no constructor state.
    }

    public function deliverLostNotificationsOfRoot(AIConversation $rootConversation): int
    {
        $this->lostNotificationsDeliveredForConversationIds[] = $rootConversation->id;
        return 0;
    }
}
