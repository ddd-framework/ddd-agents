<?php

declare(strict_types=1);

namespace DDD\Tests\Agents\Domain\AI\Services\Decisions;

use DDD\Domain\AI\Entities\Conversations\AIConversation;
use DDD\Domain\AI\Entities\Conversations\Agent\Decisions\AgentDecision;
use DDD\Domain\AI\Entities\Conversations\Agent\Decisions\AgentSkillPreloadDecision;
use DDD\Domain\AI\Entities\Conversations\Messages\LoadedCapabilities;
use DDD\Domain\AI\Entities\Conversations\Messages\LoadedCapability;
use DDD\Domain\AI\Services\Decisions\AgentPreloadOutcomeRecorderService;
use PHPUnit\Framework\TestCase;

/**
 * The preload outcome row of a turn: `used` when the turn called a tool of a preloaded skill, `unused` when not,
 * nothing for a decision that was not applied for the turn's initiator.
 */
class AgentPreloadOutcomeRecorderServiceTest extends TestCase
{
    public function testATurnThatCallsAToolOfThePreloadedSkillIsUsed(): void
    {
        $preloadOutcome = (new AgentPreloadOutcomeRecorderService())->buildPreloadOutcome($this->buildAppliedDecision(7), 7, $this->buildCapabilities(), ['findWorlds', 'getCampaign']);

        self::assertSame(AgentPreloadOutcomeRecorderService::OUTCOME_USED, $preloadOutcome->outcome);
        self::assertSame(['Challenges.Campaigns'], $preloadOutcome->preloadedSkillNames);
        self::assertSame(['getCampaign'], $preloadOutcome->usedToolNames);
        self::assertSame(2, $preloadOutcome->calledToolCount);
    }

    public function testATurnWithoutAToolOfThePreloadedSkillIsUnused(): void
    {
        $preloadOutcome = (new AgentPreloadOutcomeRecorderService())->buildPreloadOutcome($this->buildAppliedDecision(7), 7, $this->buildCapabilities(), ['findWorlds']);

        self::assertSame(AgentPreloadOutcomeRecorderService::OUTCOME_UNUSED, $preloadOutcome->outcome);
        self::assertSame([], $preloadOutcome->usedToolNames);
    }

    /**
     * Conversation 31765, turn 3: pass 1 admitted Support.Tickets, pass 2 over its sub-skills abstained; the working
     * state holds the pass-2 decision (admitted nothing), and its root still counts as preloaded.
     */
    public function testAnAbstainedFollowUpPassCountsTheRootItWasUnlockedBy(): void
    {
        $decision = $this->buildAppliedDecision(6);
        $decision->pass = 2;
        $decision->unlockedByRootSkillName = 'Challenges.Campaigns';
        $decision->wouldPreload = false;
        $decision->pickedSkillName = null;
        $decision->admittedSkillNames = [];
        $decision->skipReason = AgentSkillPreloadDecision::SKIP_ABSTAINED;

        $preloadOutcome = (new AgentPreloadOutcomeRecorderService())->buildPreloadOutcome($decision, 6, $this->buildCapabilities(), ['getCampaign']);

        self::assertSame(AgentPreloadOutcomeRecorderService::OUTCOME_USED, $preloadOutcome->outcome);
        self::assertSame(['Challenges.Campaigns'], $preloadOutcome->preloadedSkillNames);
        self::assertSame(2, $preloadOutcome->pass);
    }

    public function testADecisionOfAnotherTurnOrAShadowDecisionWritesNothing(): void
    {
        $agentPreloadOutcomeRecorderService = new AgentPreloadOutcomeRecorderService();
        self::assertNull($agentPreloadOutcomeRecorderService->buildPreloadOutcome($this->buildAppliedDecision(7), 9, $this->buildCapabilities(), ['getCampaign']));

        $shadowDecision = $this->buildAppliedDecision(7);
        $shadowDecision->decidedBy = null;
        self::assertNull($agentPreloadOutcomeRecorderService->buildPreloadOutcome($shadowDecision, 7, $this->buildCapabilities(), ['getCampaign']));
    }

    /** A release whose conversation carries no loaded messages writes nothing and never throws into the loop. */
    public function testAReleaseWithoutLoadedMessagesWritesNothing(): void
    {
        $conversation = new AIConversation();
        $conversation->id = 31765;

        (new AgentPreloadOutcomeRecorderService())->recordPreloadOutcomeOfCurrentTurn($conversation, 'run-token');

        $this->addToAssertionCount(1);
    }

    protected function buildAppliedDecision(int $ownerMessageIndex): AgentSkillPreloadDecision
    {
        $decision = new AgentSkillPreloadDecision();
        $decision->ownerMessageIndex = $ownerMessageIndex;
        $decision->decidedBy = AgentDecision::DECIDED_BY_DECISION_MODEL;
        $decision->wouldPreload = true;
        $decision->pickedSkillName = 'Challenges.Campaigns';
        $decision->admittedSkillNames = ['Challenges.Campaigns'];
        return $decision;
    }

    protected function buildCapabilities(): LoadedCapabilities
    {
        $loadedCapabilities = new LoadedCapabilities();
        foreach ([['getCampaign', 'Challenges.Campaigns'], ['findWorlds', 'Records.Finder']] as [$toolName, $skillName]) {
            $loadedCapability = new LoadedCapability();
            $loadedCapability->name = $toolName;
            $loadedCapability->type = LoadedCapability::TYPE_TOOL;
            $loadedCapability->parentSkillNames = [$skillName];
            $loadedCapabilities->add($loadedCapability);
        }
        return $loadedCapabilities;
    }
}
