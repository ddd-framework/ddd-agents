<?php

declare(strict_types=1);

namespace DDD\Tests\Agents\Domain\AI\Services\Decisions\SiteOutcomes;

use DDD\Domain\AI\Entities\Conversations\Agent\Decisions\AgentDecisionAnswerProbabilities;
use DDD\Domain\AI\Entities\Conversations\Agent\Decisions\AgentDecisionModelSettings;
use DDD\Domain\AI\Entities\Conversations\Agent\Decisions\AgentSkillPreloadDecision;
use DDD\Domain\AI\Entities\Conversations\Agent\Decisions\AgentSkillPreloadDecisionQuestion;
use DDD\Domain\AI\Entities\Skills\AISkill;
use DDD\Domain\AI\Repo\Argus\Conversations\Decisions\ArgusAgentTurnStartDecision;
use DDD\Domain\AI\Services\Conversations\Agent\AgentSkillPreloadDecisionsService;
use DDD\Infrastructure\Libs\Config;

/**
 * The roots pass picks `Agent.Memory` for "we don't do that topic, note it": the skill that manages the topic list is
 * loaded beside it when the same distribution names it as the unique runner-up at or above the floor
 * (`AI.decisionModel.skillPreloadSecondRootBesideMemory*`). Any other pick and the setting off keep the single pick.
 */
class SkillPreloadSecondRootBesideMemoryTest extends DecisionSiteOutcomeTestCase
{
    protected function onTearDown(): void
    {
        Config::resetSettingOverridesForTest();
        parent::onTearDown();
    }

    public function testAMemoryPickLoadsTheRunnerUpRootAboveTheFloorBesideIt(): void
    {
        $decision = $this->applyRootsPassWithProbabilities([strtolower(AISkill::AGENT_MEMORY) => 0.97, strtolower(self::ROOT_SKILL) => 0.02, strtolower(self::OTHER_ROOT_SKILL) => 0.01, 'none' => 0.0]);

        self::assertSame(AISkill::AGENT_MEMORY, $decision->pickedSkillName);
        self::assertSame(self::ROOT_SKILL, $decision->secondRootSkillName);
        self::assertSame([AISkill::AGENT_MEMORY, self::ROOT_SKILL], $decision->admittedSkillNames);
        self::assertContains('site admission ' . json_encode([AISkill::AGENT_MEMORY, self::ROOT_SKILL]) . ' source=decisionModel dryRun=false assumeLoaded=[]', $this->worldLog->lines);
    }

    public function testAMemoryPickWithoutARunnerUpAboveTheFloorLoadsTheMemorySkillAlone(): void
    {
        $decision = $this->applyRootsPassWithProbabilities([strtolower(AISkill::AGENT_MEMORY) => 1.0, strtolower(self::ROOT_SKILL) => 0.0, strtolower(self::OTHER_ROOT_SKILL) => 0.0, 'none' => 0.0]);

        self::assertSame(AISkill::AGENT_MEMORY, $decision->pickedSkillName);
        self::assertNull($decision->secondRootSkillName);
        self::assertSame([AISkill::AGENT_MEMORY], $decision->admittedSkillNames);
    }

    public function testAMemoryPickWithTiedRunnersUpLoadsTheMemorySkillAlone(): void
    {
        $decision = $this->applyRootsPassWithProbabilities([strtolower(AISkill::AGENT_MEMORY) => 0.96, strtolower(self::ROOT_SKILL) => 0.02, strtolower(self::OTHER_ROOT_SKILL) => 0.02, 'none' => 0.0]);

        self::assertNull($decision->secondRootSkillName);
        self::assertSame([AISkill::AGENT_MEMORY], $decision->admittedSkillNames);
    }

    public function testADomainPickIsUnchanged(): void
    {
        $decision = $this->applyRootsPassWithProbabilities([strtolower(self::ROOT_SKILL) => 0.8, strtolower(AISkill::AGENT_MEMORY) => 0.15, strtolower(self::OTHER_ROOT_SKILL) => 0.05, 'none' => 0.0]);

        self::assertSame(self::ROOT_SKILL, $decision->pickedSkillName);
        self::assertNull($decision->secondRootSkillName);
        self::assertSame([self::ROOT_SKILL], $decision->admittedSkillNames);
    }

    public function testTheSettingOffKeepsTheMemorySkillAlone(): void
    {
        Config::overrideSettingForTest(AgentSkillPreloadDecisionsService::SETTING_SECOND_ROOT_BESIDE_MEMORY, false);

        $decision = $this->applyRootsPassWithProbabilities([strtolower(AISkill::AGENT_MEMORY) => 0.97, strtolower(self::ROOT_SKILL) => 0.03, strtolower(self::OTHER_ROOT_SKILL) => 0.0, 'none' => 0.0]);

        self::assertNull($decision->secondRootSkillName);
        self::assertSame([AISkill::AGENT_MEMORY], $decision->admittedSkillNames);
    }

    public function testARaisedFloorRefusesAWeakRunnerUp(): void
    {
        Config::overrideSettingForTest(AgentSkillPreloadDecisionsService::SETTING_SECOND_ROOT_BESIDE_MEMORY_MINIMUM_PROBABILITY, 0.2);

        $decision = $this->applyRootsPassWithProbabilities([strtolower(AISkill::AGENT_MEMORY) => 0.9, strtolower(self::ROOT_SKILL) => 0.1, strtolower(self::OTHER_ROOT_SKILL) => 0.0, 'none' => 0.0]);

        self::assertNull($decision->secondRootSkillName);
        self::assertSame([AISkill::AGENT_MEMORY], $decision->admittedSkillNames);
    }

    public function testTheRunnerUpIsNeverTheAbstentionOrThePickItself(): void
    {
        $distribution = AgentDecisionAnswerProbabilities::fromReported(['a' => 0.7, 'none' => 0.3], ['a', 'b', 'none']);
        self::assertNull(AgentSkillPreloadDecision::resolveRunnerUpTokenBesidePick($distribution, 'a', 0.01));
        self::assertNull(AgentSkillPreloadDecision::resolveRunnerUpTokenBesidePick(null, 'a', 0.01));
        $withRunnerUp = AgentDecisionAnswerProbabilities::fromReported(['a' => 0.7, 'b' => 0.2, 'none' => 0.1], ['a', 'b', 'none']);
        self::assertSame('b', AgentSkillPreloadDecision::resolveRunnerUpTokenBesidePick($withRunnerUp, 'a', 0.01));
    }

    /**
     * Applies an answered roots pass over the memory skill and the two fixture roots.
     *
     * @param array<string, float> $probabilities the reported distribution of the `skill` answer
     */
    protected function applyRootsPassWithProbabilities(array $probabilities): AgentSkillPreloadDecision
    {
        $rootsQuestion = $this->skillPreloadRootsQuestionWithMemory();
        $argusDecision = new ArgusAgentTurnStartDecision();
        $argusDecision->fillSkillPreloadQuestions($rootsQuestion);
        arsort($probabilities);
        $argusDecision->preloadPickedToken = (string)array_key_first($probabilities);
        $argusDecision->preloadPickConfidence = (float)reset($probabilities);
        $argusDecision->preloadProbabilities = $probabilities;
        $skillPreloadServiceDouble = new SkillPreloadServiceWithScriptedInputsDouble($this->worldLog);
        $conversation = $this->ownerTurnConversation();
        $skillPreloadServiceDouble->applySkillPreloadDecision($conversation, $rootsQuestion, $argusDecision, null, AgentDecisionModelSettings::current(), null, 'request-1', 12, null);
        $decision = $conversation->getOrCreateAgentWorkingState()->skillPreloadDecision;
        self::assertInstanceOf(AgentSkillPreloadDecision::class, $decision);
        return $decision;
    }

    protected function skillPreloadRootsQuestionWithMemory(): AgentSkillPreloadDecisionQuestion
    {
        $rootsQuestion = $this->skillPreloadRootsQuestion();
        $rootsQuestion->ownerMessage = 'The topic of product tests we do not do, we never test products. Note it so it is not proposed again.';
        $rootsQuestion->catalogTokens[strtolower(AISkill::AGENT_MEMORY)] = AISkill::AGENT_MEMORY;
        $rootsQuestion->catalogCriteria[AISkill::AGENT_MEMORY] = 'Durable facts, rules or approaches the assistant remembers';
        return $rootsQuestion;
    }
}
