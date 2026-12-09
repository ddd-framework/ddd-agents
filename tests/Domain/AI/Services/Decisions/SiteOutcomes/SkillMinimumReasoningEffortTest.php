<?php

declare(strict_types=1);

namespace DDD\Tests\Agents\Domain\AI\Services\Decisions\SiteOutcomes;

use DDD\Domain\AI\Entities\Conversations\Agent\AgentWorkingState;
use DDD\Domain\AI\Entities\Conversations\Agent\Decisions\AgentDecisionModelSettings;
use DDD\Domain\AI\Entities\Conversations\Agent\Decisions\AgentReasoningEffortDecision;
use DDD\Domain\AI\Entities\Conversations\Messages\RunSettings;

/**
 * A loaded skill's `minReasoningEffort` is a floor of the effort the model call is sent with: it raises the effort the
 * other layers resolve (the catalog's when they send nothing), never lowers one that is higher, is clamped to the
 * model's ceiling, never changes a fixed effort, and applies with the site off too.
 */
class SkillMinimumReasoningEffortTest extends DecisionSiteOutcomeTestCase
{
    public function testTheSkillFloorRaisesTheEffortToSendAndNeverLowersIt(): void
    {
        $this->useSiteMode('on');
        $cases = [
            'no floor' => [null, 'low', 'high', null],
            'floor medium over the site default low' => ['medium', 'low', 'high', null],
            'floor low under the catalog medium' => ['low', 'medium', 'high', null],
            'floor high under a medium ceiling' => ['high', 'low', 'medium', null],
            'floor medium beside a fixed effort low' => ['medium', 'low', 'high', 'low'],
        ];
        $sentEfforts = [];
        foreach ($cases as $caseName => [$skillMinimum, $catalogEffort, $ceilingEffort, $fixedEffort]) {
            $effortService = new ReasoningEffortServiceWithScriptedReadsDouble($this->worldLog);
            $effortService->catalogConfiguredEffort = $catalogEffort;
            $effortService->catalogCeilingEffort = $ceilingEffort;
            $effortService->loadedSkillsMinimumEffort = $skillMinimum;
            $conversation = $this->ownerTurnConversation(new AgentWorkingState());
            if ($fixedEffort !== null) {
                $conversation->runSettings = new RunSettings();
                $conversation->runSettings->fixedReasoningEffort = $fixedEffort;
            }
            $sentEfforts[$caseName] = $effortService->resolveDecidedReasoningEffortForCurrentTurn($conversation, false);
        }
        self::assertSame([
            'no floor' => 'low',
            'floor medium over the site default low' => 'medium',
            'floor low under the catalog medium' => 'medium',
            'floor high under a medium ceiling' => 'medium',
            'floor medium beside a fixed effort low' => 'low',
        ], $sentEfforts);
    }

    public function testTheSkillFloorAppliesWithTheSiteOffAndKeepsAHigherDecidedEffort(): void
    {
        $this->useSiteMode('off');
        $effortService = new ReasoningEffortServiceWithScriptedReadsDouble($this->worldLog);
        $effortService->catalogConfiguredEffort = 'low';
        $effortService->loadedSkillsMinimumEffort = 'medium';
        self::assertSame('medium', $effortService->resolveDecidedReasoningEffortForCurrentTurn($this->ownerTurnConversation(new AgentWorkingState()), false), 'the site off sends nothing of its own; the floor still raises the catalog effort');
        $effortService->catalogConfiguredEffort = 'medium';
        self::assertNull($effortService->resolveDecidedReasoningEffortForCurrentTurn($this->ownerTurnConversation(new AgentWorkingState()), false), 'a floor at the catalog effort sends nothing: the catalog value stays');

        $this->useSiteMode('on');
        $agentWorkingState = new AgentWorkingState();
        $reasoningEffortDecision = new AgentReasoningEffortDecision();
        $reasoningEffortDecision->ownerMessageIndex = 2;
        $reasoningEffortDecision->decidedBy = AgentReasoningEffortDecision::DECIDED_BY_DECISION_MODEL;
        $reasoningEffortDecision->effectiveEffort = AgentDecisionModelSettings::REASONING_EFFORT_HIGH;
        $agentWorkingState->reasoningEffortDecision = $reasoningEffortDecision;
        $effortService->catalogConfiguredEffort = 'low';
        self::assertSame('high', $effortService->resolveDecidedReasoningEffortForCurrentTurn($this->ownerTurnConversation($agentWorkingState), false), 'a decided high stays above the floor');
    }

    protected function useSiteMode(string $siteMode): void
    {
        AgentDecisionModelSettings::useForCurrentProcess(AgentDecisionModelSettings::fromConfigured(['mode' => 'on', 'sites' => [AgentDecisionModelSettings::SITE_REASONING_EFFORT => $siteMode]]));
    }
}
