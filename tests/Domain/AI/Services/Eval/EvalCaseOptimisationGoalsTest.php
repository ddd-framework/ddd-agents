<?php

declare(strict_types=1);

namespace DDD\Tests\Agents\Domain\AI\Services\Eval;

use DDD\Domain\AI\Entities\Conversations\Agent\OptimisationGoals\AgentOptimisationGoals;
use DDD\Domain\AI\Entities\Conversations\AIConversation;
use DDD\Domain\AI\Entities\Conversations\Messages\AIConversationMessages;
use DDD\Domain\AI\Entities\Evals\AgentEvalCase;
use DDD\Domain\AI\Entities\Evals\AgentEvalCaseRow;
use DDD\Domain\AI\Entities\Evals\AgentEvalJudgedCaseTexts;
use DDD\Domain\AI\Entities\Evals\AgentEvalSimCase;
use DDD\Tests\Agents\Support\UnitTestCase;

/**
 * A case's `optimisationGoals` reach the conversation row in both flavors (before 2.18.2 the judged flavor ran every
 * goal case under the host's default), stamped as the evaluation's; the result row names the goals the conversation
 * ran under, read from its row, and flags a difference to the case's.
 */
class EvalCaseOptimisationGoalsTest extends UnitTestCase
{
    public function testAJudgedCaseStoresItsGoalsInTheConversationRow(): void
    {
        $agentEvalJudgedRunService = $this->buildService();

        $conversation = $agentEvalJudgedRunService->prepareSimConversation(AgentEvalSimCase::fromArray([
            'goal' => 'Make the PDF',
            'openingPrompt' => 'Make a PDF of the cards',
            'optimisationGoals' => ['COST', 'QUALITY'],
        ]));

        self::assertSame([['COST', 'QUALITY']], $agentEvalJudgedRunService->storedOptimisationGoals, 'stored with the run identity');
        self::assertSame([null], $agentEvalJudgedRunService->storedGoalsSetByAccountIds, 'set by the evaluation, no account');
        self::assertNotNull($agentEvalJudgedRunService->storedGoalsSetAts[0]);
        self::assertSame(['COST', 'QUALITY'], $conversation->getOwnOptimisationGoals()->goals);
    }

    public function testATestsCaseRunJudgedKeepsItsGoals(): void
    {
        $agentEvalCase = AgentEvalCase::fromArray(['id' => 'goals', 'prompt' => 'Make the PDF', 'optimisationGoals' => ['SPEED']]);
        $agentEvalSimCase = AgentEvalSimCase::fromEvaluatedCase($agentEvalCase, AgentEvalJudgedCaseTexts::forCase($agentEvalCase));

        self::assertSame(['SPEED'], $agentEvalSimCase->getOptimisationGoals()->goals);
        $agentEvalJudgedRunService = $this->buildService();
        $agentEvalJudgedRunService->prepareSimConversation($agentEvalSimCase);
        self::assertSame([['SPEED']], $agentEvalJudgedRunService->storedOptimisationGoals);
    }

    public function testAJudgedCaseWithoutGoalsRunsOnTheDefault(): void
    {
        $agentEvalJudgedRunService = $this->buildService();
        $agentEvalJudgedRunService->prepareSimConversation(AgentEvalSimCase::fromArray(['goal' => 'x', 'openingPrompt' => 'y']));

        self::assertSame([[]], $agentEvalJudgedRunService->storedOptimisationGoals);
    }

    public function testAPlainCaseStoresItsGoalsTheSameWay(): void
    {
        $agentEvalJudgedRunService = $this->buildService();
        $conversation = AIConversation::newInstance();
        $conversation->messages = new AIConversationMessages();

        $agentEvalJudgedRunService->applyRunIdentityOfPlainCase($conversation, AgentEvalCase::fromArray(['id' => 'goals', 'prompt' => 'Make the PDF', 'optimisationGoals' => ['COST']]));

        self::assertSame([['COST']], $agentEvalJudgedRunService->storedOptimisationGoals);
        self::assertSame([null], $agentEvalJudgedRunService->storedGoalsSetByAccountIds);
        self::assertNotNull($agentEvalJudgedRunService->storedGoalsSetAts[0]);
    }

    public function testTheResultRowNamesTheGoalsOfTheRowAndFlagsADifference(): void
    {
        $agentEvalJudgedRunService = $this->buildService();
        $conversation = AIConversation::newInstance();
        $conversation->id = 4711;
        $agentEvalJudgedRunService->storedRunSettings = ['optimisationGoals' => []];
        $goalsRanUnder = $agentEvalJudgedRunService->findOptimisationGoalsConversationRanUnder($conversation);
        self::assertSame([], $goalsRanUnder->goals, 'read from the row');

        $agentEvalCaseRow = AgentEvalCaseRow::fromArray(['case' => 'goals', 'passed' => true]);
        $agentEvalCaseRow->recordOptimisationGoalsOfRun($goalsRanUnder, AgentOptimisationGoals::fromList(['COST']));
        self::assertSame([], $agentEvalCaseRow->getValue('optimisationGoals'));
        self::assertSame(['COST'], $agentEvalCaseRow->getValue('optimisationGoalsOfCase'));
        self::assertSame("the case names the optimisation goals [COST], but the conversation ran under none (the host's default)", $agentEvalCaseRow->findOptimisationGoalsMismatch());

        $agentEvalJudgedRunService->storedRunSettings = ['optimisationGoals' => ['COST']];
        $matchingRow = AgentEvalCaseRow::fromArray(['case' => 'goals']);
        $matchingRow->recordOptimisationGoalsOfRun($agentEvalJudgedRunService->findOptimisationGoalsConversationRanUnder($conversation), AgentOptimisationGoals::fromList(['COST']));
        self::assertSame(['COST'], $matchingRow->getValue('optimisationGoals'));
        self::assertNull($matchingRow->findOptimisationGoalsMismatch());
        self::assertFalse($matchingRow->hasKey('optimisationGoalsOfCase'));
    }

    protected function buildService(): AgentEvalJudgedRunServiceRecordingRunIdentityDouble
    {
        /** @var AgentEvalJudgedRunServiceRecordingRunIdentityDouble $agentEvalJudgedRunService */
        $agentEvalJudgedRunService = self::instantiateWithoutConstructor(AgentEvalJudgedRunServiceRecordingRunIdentityDouble::class);
        return $agentEvalJudgedRunService;
    }
}
