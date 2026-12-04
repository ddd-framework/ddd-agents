<?php

declare(strict_types=1);

namespace DDD\Tests\Agents\Domain\AI\Entities\Conversations\Agent;

use DDD\Domain\AI\Entities\Conversations\Agent\TaskPlan;
use DDD\Domain\AI\Entities\Conversations\Agent\TaskPlanItem;
use DDD\Domain\AI\Entities\Conversations\Agent\TaskPlanItems;
use DDD\Domain\AI\Entities\Conversations\Agent\Tools\SetTaskStatusTool;
use DDD\Tests\Agents\Support\UnitTestCase;

/**
 * The plan the model reads every call ends its rules on the owner's stop: right after the rule that every item is
 * settled before the final answer, a stop the owner ordered ends the turn and leaves the open items open.
 */
class TaskPlanOwnerOrderedStopTest extends UnitTestCase
{
    protected const string OWNER_ORDERED_STOP_SENTENCE = 'A stop the owner ordered comes first: when the owner says stop, wait or not now, end the turn there; '
        . 'the open items stay open and are not worked off in this turn.';

    public function testTheTickRulesEndWithTheOwnersStopRightAfterTheRuleToSettleEveryItem(): void
    {
        self::assertStringEndsWith(
            'Before your final answer every item is done, blocked, not_applicable or waiting for the answer your text asks for, and the '
                . 'answer reports each outcome to the owner (statusNotes are internal bookkeeping the owner never sees). '
                . self::OWNER_ORDERED_STOP_SENTENCE,
            TaskPlan::buildTickRules()
        );
    }

    /**
     * The rules open with when a tick goes out: every owed tick in one call with the next item's call, at the end of the
     * plan one call before the answer — never "with your answer text" (a response with a call is no final answer).
     */
    public function testTheTickRulesStartWithOneCallForEveryOwedTick(): void
    {
        $tickRules = TaskPlan::buildTickRules();
        self::assertStringStartsWith(
            'Tick an item via set_task_status (its key, a statusNote) once its result is in your context — every tick you owe in'
                . ' ONE call, with the call for the next item; at the end of the plan one call before your answer; never before its'
                . ' call has returned; done: what you produced',
            $tickRules
        );
        self::assertStringNotContainsString('with your answer text', $tickRules);
        self::assertStringNotContainsString('never as a step of its own', $tickRules);
    }

    public function testThePlanHeaderCarriesTheSentenceAndTheTickToolPointsToIt(): void
    {
        $item = new TaskPlanItem();
        $item->text = 'Publish the opening hours';
        $item->status = TaskPlanItem::STATUS_OPEN;
        $items = new TaskPlanItems();
        $items->add($item);
        $taskPlan = new TaskPlan();
        $taskPlan->items = $items;

        $planHeader = explode("\n", $taskPlan->toTailHintText())[0];
        self::assertStringStartsWith('Your task plan (the keys below address the items). Tick an item via set_task_status', $planHeader);
        self::assertStringEndsWith(self::OWNER_ORDERED_STOP_SENTENCE, $planHeader);

        $setTaskStatusDescription = (string)(SetTaskStatusTool::create()->toOpenAiToolSchema()['function']['description'] ?? '');
        // the tick tool is offered only while a plan exists, and the plan header carries the rules in every call
        self::assertStringNotContainsString(self::OWNER_ORDERED_STOP_SENTENCE, $setTaskStatusDescription);
        self::assertStringContainsString('by the tick rules that stand with the plan', $setTaskStatusDescription);
    }
}
