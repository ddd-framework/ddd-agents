<?php

declare(strict_types=1);

namespace DDD\Tests\Agents\Symfony\Commands\Agents\DecisionFixtures;

use DDD\Domain\AI\Repo\Argus\Conversations\Decisions\ArgusAgentTurnStartDecision;
use DDD\Symfony\Commands\Agents\AgentDecisionFixturesCommand;
use DDD\Symfony\Commands\Agents\DecisionFixtures\AgentDecisionFixture;
use DDD\Symfony\Commands\Agents\DecisionFixtures\AgentDecisionFixtureCase;
use DDD\Symfony\Commands\Agents\DecisionFixtures\AgentDecisionFixtureScore;
use PHPUnit\Framework\TestCase;
use ReflectionClass;

/**
 * The plan-dynamics fixture site: the probability is scored against the case's bounds; the question counts
 * deliverables (a list of things to make, a document built from generated parts) and the package's regression fixture
 * holds such cases at P ≥ 0.80.
 */
class PlanDynamicsFixtureScoreTest extends TestCase
{
    public function testTheProbabilityIsScoredAgainstTheBounds(): void
    {
        /** @var AgentDecisionFixturesCommand $agentDecisionFixturesCommand */
        $agentDecisionFixturesCommand = (new ReflectionClass(AgentDecisionFixturesCommand::class))->newInstanceWithoutConstructor();
        $agentDecisionFixtureScore = AgentDecisionFixtureScore::newInstance();
        $requiredCase = AgentDecisionFixtureCase::fromArray(['id' => 'required', 'minProbability' => 0.8]);
        $directCase = AgentDecisionFixtureCase::fromArray(['id' => 'direct', 'maxProbability' => 0.1]);

        $agentDecisionFixturesCommand->scorePlanDynamicsAnswer(0.91, $requiredCase, 120, $agentDecisionFixtureScore);
        $agentDecisionFixturesCommand->scorePlanDynamicsAnswer(0.55, $requiredCase, 120, $agentDecisionFixtureScore);
        $agentDecisionFixturesCommand->scorePlanDynamicsAnswer(0.04, $directCase, 120, $agentDecisionFixtureScore);
        $agentDecisionFixturesCommand->scorePlanDynamicsAnswer(null, $directCase, 120, $agentDecisionFixtureScore);

        self::assertSame(4, $agentDecisionFixtureScore->scoredCount);
        self::assertSame(2, $agentDecisionFixtureScore->pickHitCount);
    }

    public function testTheQuestionCountsDeliverablesAndTheFixtureHoldsThem(): void
    {
        $question = ArgusAgentTurnStartDecision::buildPlanDynamicsQuestions()[ArgusAgentTurnStartDecision::QUESTION_NEEDS_WORKING_PLAN];
        self::assertStringContainsString('count the deliverables, not the files', $question['criteria']['true']);
        self::assertStringContainsString('ONE document BUILT FROM many generated parts', $question['criteria']['true']);
        self::assertStringContainsString('not a document built from many separately made parts', $question['criteria']['false']);

        $agentDecisionFixture = AgentDecisionFixture::fromJson((string)file_get_contents(dirname(__DIR__, 4) . '/Fixtures/Decisions/PlanDynamics.Deliverables.json'));
        self::assertSame('planDynamics', $agentDecisionFixture->getSite());
        $requiredCaseIds = [];
        foreach ($agentDecisionFixture->getCases()->getElements() as $agentDecisionFixtureCase) {
            if ($agentDecisionFixtureCase->getNullableText('minProbability') === '0.8') {
                $requiredCaseIds[] = $agentDecisionFixtureCase->getId();
            }
        }
        self::assertContains('deliverables.flashcards-pdf', $requiredCaseIds);
    }
}
