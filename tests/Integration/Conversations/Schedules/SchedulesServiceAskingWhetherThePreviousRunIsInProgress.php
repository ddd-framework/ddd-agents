<?php

declare(strict_types=1);

namespace DDD\Tests\Agents\Integration\Conversations\Schedules;

use DDD\Domain\AI\Entities\Conversations\AIConversation;
use DDD\Domain\AI\Services\Conversations\AIConversationSchedulesService;

/** The schedules service with its question "is the previous run still in progress" asked from outside. */
class SchedulesServiceAskingWhetherThePreviousRunIsInProgress extends AIConversationSchedulesService
{
    /**
     * The protected question, asked from the test.
     *
     * @param AIConversation $previousRunConversation
     * @return bool
     */
    public function askIsPreviousRunInProgress(AIConversation $previousRunConversation): bool
    {
        return $this->isPreviousRunInProgress($previousRunConversation);
    }
}
