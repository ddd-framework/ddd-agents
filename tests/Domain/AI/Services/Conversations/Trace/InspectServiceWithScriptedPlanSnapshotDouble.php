<?php

declare(strict_types=1);

namespace DDD\Tests\Agents\Domain\AI\Services\Conversations\Trace;

use DDD\Domain\AI\Entities\Conversations\Agent\TaskPlan;
use DDD\Domain\AI\Entities\Conversations\AIConversation;
use DDD\Domain\AI\Entities\Conversations\Trace\AgentInspectConversationHeader;
use DDD\Domain\AI\Services\Conversations\Trace\AgentConversationInspectService;

/**
 * The inspect service with a scripted newest plan snapshot instead of the message read.
 */
class InspectServiceWithScriptedPlanSnapshotDouble extends AgentConversationInspectService
{
    /** @var TaskPlan|null The plan the snapshot read answers */
    public ?TaskPlan $scriptedNewestTaskPlanSnapshot = null;

    /**
     * Opens {@see AgentConversationInspectService::applyTaskPlanToHeader()} to the test.
     *
     * @param AgentInspectConversationHeader $agentInspectConversationHeader
     * @param AIConversation $conversation
     * @return void
     */
    public function applyTaskPlanToHeaderForTest(AgentInspectConversationHeader $agentInspectConversationHeader, AIConversation $conversation): void
    {
        $this->applyTaskPlanToHeader($agentInspectConversationHeader, $conversation);
    }

    /**
     * {@inheritDoc}
     */
    protected function findNewestTaskPlanSnapshot(AIConversation $conversation): ?TaskPlan
    {
        return $this->scriptedNewestTaskPlanSnapshot;
    }
}
