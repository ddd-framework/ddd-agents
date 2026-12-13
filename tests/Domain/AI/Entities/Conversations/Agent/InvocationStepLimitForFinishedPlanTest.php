<?php

declare(strict_types=1);

namespace DDD\Tests\Agents\Domain\AI\Entities\Conversations\Agent;

use DDD\Domain\AI\Entities\Conversations\Agent\AIConversationTurnBudget;
use DDD\Domain\AI\Entities\Conversations\AIConversation;
use DDD\Tests\Agents\Support\UnitTestCase;

/**
 * A worker invocation whose chunk is used up while the task plan of the turn has no open item takes ONE step more for
 * the final text instead of yielding: the yield only added a checkpoint signal and one model call before that text.
 */
class InvocationStepLimitForFinishedPlanTest extends UnitTestCase
{
    protected function tearDown(): void
    {
        FinishedPlanTurnBudgetDouble::$taskPlanFinished = false;
        parent::tearDown();
    }

    public function testAFinishedPlanGetsOneStepMoreAtTheEndOfTheChunk(): void
    {
        $turnBudget = $this->buildTurnBudget(60);
        FinishedPlanTurnBudgetDouble::$taskPlanFinished = true;
        $chunk = AIConversationTurnBudget::MAX_STEPS;

        self::assertSame($chunk, $turnBudget->deriveInvocationStepLimitForFinishedPlan(new AIConversation(), 0, true, $chunk - 1), 'inside the chunk nothing changes');
        self::assertSame($chunk + 1, $turnBudget->deriveInvocationStepLimitForFinishedPlan(new AIConversation(), 0, true, $chunk));
        self::assertSame($chunk + 1, $turnBudget->deriveInvocationStepLimitForFinishedPlan(new AIConversation(), 0, true, $chunk + 1), 'one step only');
    }

    public function testAnOpenPlanTheLastStepsOfTheTurnAndASyncRunYieldOrEndAsBefore(): void
    {
        $chunk = AIConversationTurnBudget::MAX_STEPS;
        self::assertSame($chunk, $this->buildTurnBudget(60)->deriveInvocationStepLimitForFinishedPlan(new AIConversation(), 0, true, $chunk), 'an open plan yields');
        FinishedPlanTurnBudgetDouble::$taskPlanFinished = true;
        self::assertSame($chunk, $this->buildTurnBudget($chunk)->deriveInvocationStepLimitForFinishedPlan(new AIConversation(), 0, true, $chunk), 'no step past the turn budget');
        self::assertSame(60, $this->buildTurnBudget(60)->deriveInvocationStepLimitForFinishedPlan(new AIConversation(), 0, false, 60), 'a sync run runs the whole budget');
    }

    protected function buildTurnBudget(int $totalMaxSteps): FinishedPlanTurnBudgetDouble
    {
        /** @var FinishedPlanTurnBudgetDouble $turnBudget */
        $turnBudget = self::instantiateWithoutConstructor(FinishedPlanTurnBudgetDouble::class);
        $turnBudget->totalMaxSteps = $totalMaxSteps;
        return $turnBudget;
    }
}
