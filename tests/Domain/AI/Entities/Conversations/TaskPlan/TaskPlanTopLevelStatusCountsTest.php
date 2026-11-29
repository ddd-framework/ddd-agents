<?php

declare(strict_types=1);

namespace DDD\Tests\Agents\Domain\AI\Entities\Conversations\TaskPlan;

use DDD\Domain\AI\Entities\Conversations\Agent\TaskPlan;
use DDD\Domain\AI\Entities\Conversations\Agent\TaskPlanItem;
use DDD\Domain\AI\Entities\Conversations\Agent\TaskPlanItems;
use DDD\Tests\Agents\Support\UnitTestCase;

/**
 * The progress of a task plan in the trace and the inspect header counts its top-level items per state
 * ({@see TaskPlan::countTopLevelItemsByStatus()}): a blocked item is never counted done, and the counts add up to the
 * top-level item count.
 */
class TaskPlanTopLevelStatusCountsTest extends UnitTestCase
{
    public function testABlockedItemCountsBlockedNotDone(): void
    {
        $taskPlan = $this->plan([
            $this->item('1', TaskPlanItem::STATUS_DONE),
            $this->item('2', TaskPlanItem::STATUS_DONE),
            $this->item('3', TaskPlanItem::STATUS_NOT_APPLICABLE),
            $this->item('4', TaskPlanItem::STATUS_DONE),
            $this->item('5', TaskPlanItem::STATUS_BLOCKED),
        ]);

        $taskPlanItemStatusCounts = $taskPlan->countTopLevelItemsByStatus();

        self::assertSame(4, $taskPlanItemStatusCounts->done);
        self::assertSame(1, $taskPlanItemStatusCounts->blocked);
        self::assertSame(0, $taskPlanItemStatusCounts->open);
        self::assertCount(5, $taskPlan->getTopLevelItemKeys());
    }

    public function testContainersCountByTheirSubtasksAndOnlyTopLevelItemsAreCounted(): void
    {
        $openContainer = $this->item('1', TaskPlanItem::STATUS_DONE);
        $openContainer->subtasks = $this->itemSet([$this->item('1.1', TaskPlanItem::STATUS_DONE), $this->item('1.2', TaskPlanItem::STATUS_OPEN)]);
        $closedContainer = $this->item('2', TaskPlanItem::STATUS_OPEN);
        $closedContainer->subtasks = $this->itemSet([$this->item('2.1', TaskPlanItem::STATUS_DONE), $this->item('2.2', TaskPlanItem::STATUS_NOT_APPLICABLE)]);
        $blockedContainer = $this->item('3', TaskPlanItem::STATUS_OPEN);
        $blockedContainer->subtasks = $this->itemSet([$this->item('3.1', TaskPlanItem::STATUS_BLOCKED)]);
        $taskPlan = $this->plan([$openContainer, $closedContainer, $blockedContainer, $this->item('4', TaskPlanItem::STATUS_OPEN)]);

        $taskPlanItemStatusCounts = $taskPlan->countTopLevelItemsByStatus();

        self::assertSame(2, $taskPlanItemStatusCounts->open, 'the container with an open subtask and the open leaf');
        self::assertSame(1, $taskPlanItemStatusCounts->done, 'the container whose subtasks are all closed');
        self::assertSame(1, $taskPlanItemStatusCounts->blocked, 'the container whose only subtask is blocked');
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
        $taskPlan = new TaskPlan();
        $taskPlan->title = 'Report';
        $taskPlan->items = $this->itemSet($taskPlanItemList);
        return $taskPlan;
    }

    /** @param TaskPlanItem[] $taskPlanItemList */
    protected function itemSet(array $taskPlanItemList): TaskPlanItems
    {
        $taskPlanItems = new TaskPlanItems();
        foreach ($taskPlanItemList as $taskPlanItem) {
            $taskPlanItems->add($taskPlanItem);
        }
        return $taskPlanItems;
    }
}
