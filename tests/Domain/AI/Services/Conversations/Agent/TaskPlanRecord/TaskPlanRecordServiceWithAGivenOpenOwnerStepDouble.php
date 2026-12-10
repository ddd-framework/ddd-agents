<?php

declare(strict_types=1);

namespace DDD\Tests\Agents\Domain\AI\Services\Conversations\Agent\TaskPlanRecord;

use DDD\Domain\AI\Entities\Conversations\AIConversation;
use DDD\Domain\AI\Services\Conversations\Agent\AIConversationTaskPlanRecordService;
use DDD\Domain\AI\Services\Conversations\TurnEvents\AIConversationTurnEventsService;
use DDD\Tests\Agents\Domain\AI\Services\Conversations\Agent\DoneCriterionRecheck\RecordingTurnEventsService;

/**
 * The task-plan record service whose conversation has an open owner step or not, as the test says, and whose turn
 * events go to a {@see RecordingTurnEventsService}.
 */
class TaskPlanRecordServiceWithAGivenOpenOwnerStepDouble extends AIConversationTaskPlanRecordService
{
    public bool $conversationHasOpenOwnerStep = false;

    public int $openOwnerStepLookupCount = 0;

    public RecordingTurnEventsService $recordingTurnEventsService;

    public function __construct()
    {
        $this->recordingTurnEventsService = new RecordingTurnEventsService();
    }

    protected function conversationHasOpenOwnerStep(AIConversation $conversation): bool
    {
        $this->openOwnerStepLookupCount++;
        return $this->conversationHasOpenOwnerStep;
    }

    protected function turnEventsService(): AIConversationTurnEventsService
    {
        return $this->recordingTurnEventsService;
    }
}
