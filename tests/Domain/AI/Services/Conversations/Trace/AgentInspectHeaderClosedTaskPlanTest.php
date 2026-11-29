<?php

declare(strict_types=1);

namespace DDD\Tests\Agents\Domain\AI\Services\Conversations\Trace;

use DDD\Domain\AI\Entities\Conversations\Agent\TaskPlan;
use DDD\Domain\AI\Entities\Conversations\Agent\TaskPlanItem;
use DDD\Domain\AI\Entities\Conversations\Agent\TaskPlanItems;
use DDD\Domain\AI\Entities\Conversations\AIConversation;
use DDD\Domain\AI\Entities\Conversations\Trace\AgentInspectConversationHeader;
use DDD\Tests\Agents\Support\IntegrationTestCase;

/**
 * The plan figures of the inspect header ({@see \DDD\Domain\AI\Services\Conversations\Trace\AgentConversationInspectService::applyTaskPlanToHeader()}):
 * a closed plan has left the working state, so the header reads the newest plan snapshot of the messages. Without
 * that the progress card of a conversation opened directly on another tab (`?tab=context`, no turns loaded) read
 * "no task plan".
 */
class AgentInspectHeaderClosedTaskPlanTest extends IntegrationTestCase
{
    public function testAClosedPlanIsReadFromTheNewestSnapshotWithItsItemsAndCounts(): void
    {
        $inspectService = new InspectServiceWithScriptedPlanSnapshotDouble();
        $inspectService->scriptedNewestTaskPlanSnapshot = $this->plan([
            $this->item('1', TaskPlanItem::STATUS_DONE),
            $this->item('2', TaskPlanItem::STATUS_DONE),
            $this->item('3', TaskPlanItem::STATUS_DONE),
            $this->item('4', TaskPlanItem::STATUS_DONE),
            $this->item('5', TaskPlanItem::STATUS_BLOCKED),
        ]);
        $agentInspectConversationHeader = new AgentInspectConversationHeader();

        $inspectService->applyTaskPlanToHeaderForTest($agentInspectConversationHeader, new AIConversation());

        self::assertTrue($agentInspectConversationHeader->isTaskPlanClosed);
        self::assertSame('W11 test', $agentInspectConversationHeader->taskPlanTitle);
        self::assertSame(5, $agentInspectConversationHeader->taskPlanItemCount);
        self::assertSame(4, $agentInspectConversationHeader->taskPlanDoneItemCount);
        self::assertSame(1, $agentInspectConversationHeader->taskPlanBlockedItemCount);
        self::assertSame(0, $agentInspectConversationHeader->taskPlanOpenItemCount);
        self::assertCount(5, $agentInspectConversationHeader->taskPlanItems?->getElements() ?? []);
        $serialized = json_decode($agentInspectConversationHeader->toJSON(), true);
        self::assertCount(5, $serialized['taskPlanItems']['elements'] ?? [], 'the items reach the wire as a set');
    }

    public function testNoPlanAndNoSnapshotLeavesThePlanFiguresEmpty(): void
    {
        $inspectService = new InspectServiceWithScriptedPlanSnapshotDouble();
        $agentInspectConversationHeader = new AgentInspectConversationHeader();

        $inspectService->applyTaskPlanToHeaderForTest($agentInspectConversationHeader, new AIConversation());

        self::assertFalse($agentInspectConversationHeader->isTaskPlanClosed);
        self::assertNull($agentInspectConversationHeader->taskPlanItemCount);
        self::assertNull($agentInspectConversationHeader->taskPlanItems);
    }

    protected function item(string $key, string $status): TaskPlanItem
    {
        $taskPlanItem = new TaskPlanItem();
        $taskPlanItem->key = $key;
        $taskPlanItem->text = 'Item ' . $key;
        $taskPlanItem->status = $status;
        return $taskPlanItem;
    }

    /** @param TaskPlanItem[] $taskPlanItemList */
    protected function plan(array $taskPlanItemList): TaskPlan
    {
        $taskPlanItems = new TaskPlanItems();
        foreach ($taskPlanItemList as $taskPlanItem) {
            $taskPlanItems->add($taskPlanItem);
        }
        $taskPlan = new TaskPlan();
        $taskPlan->title = 'W11 test';
        $taskPlan->items = $taskPlanItems;
        return $taskPlan;
    }
}
