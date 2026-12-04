<?php

declare(strict_types=1);

namespace DDD\Tests\Agents\Domain\AI\Entities\Conversations\Agent\Decisions;

use DDD\Domain\AI\Entities\Conversations\Agent\Decisions\AgentCheckedStopPolicy;
use DDD\Domain\AI\Entities\Conversations\Agent\TaskPlan;
use DDD\Domain\AI\Entities\Conversations\Agent\TaskPlanItem;
use DDD\Tests\Agents\Support\UnitTestCase;

/**
 * The ONE checked-stop rule ({@see AgentCheckedStopPolicy::shouldBounceCheckedStop()}) over every combination of its
 * inputs: a final text is bounced only when the plan was touched in this turn (or a work signal opened it), items are
 * still owed, the text hands nothing to the owner, it is no kickoff opener, the chunk's one bounce is unused and no work
 * runs whose end wakes the conversation. With that work running the text ends only the stretch: the items wait for the
 * end of the work, the plan stays as it is. Also the turn-closing gate's new condition.
 */
class AgentCheckedStopPolicyRuleTableTest extends UnitTestCase
{
    protected const int CURRENT_TURN_INITIATOR_MESSAGE_INDEX = 7;

    protected function buildTaskPlan(bool $touchedThisTurn, bool $owesOpenItems): TaskPlan
    {
        $taskPlan = TaskPlan::fromRepositoryArray(['items' => [
            ['text' => 'Start command 1', 'key' => '1', 'status' => TaskPlanItem::STATUS_DONE, 'statusNote' => 'job #215'],
            ['text' => 'Start command 2', 'key' => '2', 'status' => $owesOpenItems ? TaskPlanItem::STATUS_OPEN : TaskPlanItem::STATUS_DONE, 'statusNote' => $owesOpenItems ? null : 'job #216'],
        ], 'highestItemKeyNumber' => 2]);
        $taskPlan->updatedAtTurnInitiatorMessageIndex = $touchedThisTurn ? self::CURRENT_TURN_INITIATOR_MESSAGE_INDEX : 3;
        return $taskPlan;
    }

    public function testEveryCombinationOfTheInputs(): void
    {
        $inputNames = ['touchedThisTurn', 'turnInitiatedByWorkSignal', 'owesOpenItems', 'handsTheTurnToTheOwner', 'kickoffBeforeTheOwnerSpoke', 'bounceUsed', 'workThatWakesIsUnfinished'];
        $combinationCount = 2 ** count($inputNames);
        $bouncedCombinations = 0;
        for ($combination = 0; $combination < $combinationCount; $combination++) {
            $inputs = [];
            foreach ($inputNames as $position => $inputName) {
                $inputs[$inputName] = (bool)($combination & (1 << $position));
            }
            $expectedBounce = ($inputs['touchedThisTurn'] || $inputs['turnInitiatedByWorkSignal'])
                && $inputs['owesOpenItems']
                && !$inputs['handsTheTurnToTheOwner']
                && !$inputs['kickoffBeforeTheOwnerSpoke']
                && !$inputs['bounceUsed']
                && !$inputs['workThatWakesIsUnfinished'];
            $taskPlan = $this->buildTaskPlan($inputs['touchedThisTurn'], $inputs['owesOpenItems']);
            $actualBounce = AgentCheckedStopPolicy::shouldBounceCheckedStop(
                taskPlan: $taskPlan,
                currentTurnInitiatorMessageIndex: self::CURRENT_TURN_INITIATOR_MESSAGE_INDEX,
                bounceSignalsInCurrentChunk: $inputs['bounceUsed'] ? AgentCheckedStopPolicy::MAX_BOUNCES_PER_CHUNK : 0,
                turnInitiatedByWorkSignal: $inputs['turnInitiatedByWorkSignal'],
                finalTextHandsTheTurnToTheOwner: $inputs['handsTheTurnToTheOwner'],
                candidateTextEvidence: null,
                answersKickoffBeforeTheOwnerSpoke: $inputs['kickoffBeforeTheOwnerSpoke'],
                workThatWakesTheConversationIsUnfinished: $inputs['workThatWakesIsUnfinished']
            );
            self::assertSame($expectedBounce, $actualBounce, (string)json_encode($inputs));
            $bouncedCombinations += $actualBounce ? 1 : 0;
            // the rule only reads the plan: it stays active whatever the verdict
            self::assertSame($inputs['owesOpenItems'], $taskPlan->items->hasOwedOpenItems());
        }
        self::assertSame(3, $bouncedCombinations, 'touched, work signal or both — each with owed items and nothing else holding the bounce back');
    }

    public function testNoPlanIsNeverBouncedAndTheDefaultIsTheRuleWithoutWakingWork(): void
    {
        self::assertFalse(AgentCheckedStopPolicy::shouldBounceCheckedStop(null, self::CURRENT_TURN_INITIATOR_MESSAGE_INDEX, 0, true, false, null, false, false));
        self::assertTrue(AgentCheckedStopPolicy::shouldBounceCheckedStop($this->buildTaskPlan(true, true), self::CURRENT_TURN_INITIATOR_MESSAGE_INDEX, 0, false, false));
    }

    public function testTheTurnClosingDecisionIsNotAskedWhileWorkThatWakesRuns(): void
    {
        $taskPlan = $this->buildTaskPlan(false, true);
        $taskPlan->items->getItemByKey('2')->doneRequiresToolCall = 'shell';
        self::assertTrue(AgentCheckedStopPolicy::shouldAskTurnClosingDecision($taskPlan, self::CURRENT_TURN_INITIATOR_MESSAGE_INDEX, 0, false, false, 'Command 2 starts next.'));
        self::assertTrue(AgentCheckedStopPolicy::shouldAskTurnClosingDecision($taskPlan, self::CURRENT_TURN_INITIATOR_MESSAGE_INDEX, 0, false, false, 'Command 2 starts next.', false));
        self::assertFalse(AgentCheckedStopPolicy::shouldAskTurnClosingDecision($taskPlan, self::CURRENT_TURN_INITIATOR_MESSAGE_INDEX, 0, false, false, 'Command 2 starts next.', true));
    }
}
