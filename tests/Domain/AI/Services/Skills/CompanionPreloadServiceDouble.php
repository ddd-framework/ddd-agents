<?php

declare(strict_types=1);

namespace DDD\Tests\Agents\Domain\AI\Services\Skills;

use DDD\Domain\AI\Entities\Conversations\AIConversation;
use DDD\Domain\AI\Entities\Conversations\Agent\AgentRun;
use DDD\Domain\AI\Entities\Conversations\Agent\Decisions\AgentDecisionModelSettings;
use DDD\Domain\AI\Entities\Conversations\Agent\Decisions\AgentSkillPreloadDecision;
use DDD\Domain\AI\Entities\Conversations\Agent\Decisions\AgentSkillPreloadDecisionQuestion;
use DDD\Domain\AI\Entities\Conversations\Agent\Decisions\AgentSkillPreloadTurnInputs;
use DDD\Domain\AI\Entities\Conversations\Agent\OfferedSkillCatalog;
use DDD\Domain\AI\Services\Conversations\Agent\AgentSkillPreloadDecisionsService;

/**
 * The preload service with the companion pass reachable from outside: the turn inputs carry a prepared offer, the
 * question over the companions and the asked follow-up are recorded instead of built and sent.
 */
class CompanionPreloadServiceDouble extends AgentSkillPreloadDecisionsService
{
    public ?OfferedSkillCatalog $offeredSkillCatalog = null;

    /** @var array<int, string[]> the skills assumed loaded per built turn input */
    public array $turnInputBuildsAssuming = [];

    /** @var array<int, array{0: string[], 1: string[], 2: ?string, 3: int, 4: ?string}> companions, assumed, host, pass, subject */
    public array $questionsBuilt = [];

    /** @var AgentSkillPreloadDecisionQuestion[] the follow-up questions asked */
    public array $questionsAsked = [];

    public function __construct()
    {
    }

    public function decideCompanionPass(AIConversation $conversation, AgentSkillPreloadDecisionQuestion $skillPreloadQuestion, AgentSkillPreloadDecision $decision): void
    {
        $this->decideCompanionSkillPreload($conversation, $skillPreloadQuestion, $decision, AgentDecisionModelSettings::current(), null, null);
    }

    public function buildSkillPreloadTurnInputs(AIConversation $conversation, AgentDecisionModelSettings $decisionModelSettings, array $assumeLoadedSkillNames = [], ?AgentRun $agentRun = null): ?AgentSkillPreloadTurnInputs
    {
        $this->turnInputBuildsAssuming[] = $assumeLoadedSkillNames;
        $skillPreloadTurnInputs = new AgentSkillPreloadTurnInputs();
        $skillPreloadTurnInputs->offeredSkillCatalog = $this->offeredSkillCatalog;
        return $skillPreloadTurnInputs;
    }

    protected function buildSkillPreloadQuestionOverSkillNames(AIConversation $conversation, AgentSkillPreloadTurnInputs $skillPreloadTurnInputs, array $skillNames, array $assumeLoadedSkillNames, ?string $unlockedByRootSkillName, int $pass, ?string $subSkillPassSubject): AgentSkillPreloadDecisionQuestion
    {
        $this->questionsBuilt[] = [$skillNames, $assumeLoadedSkillNames, $unlockedByRootSkillName, $pass, $subSkillPassSubject];
        $companionQuestion = new AgentSkillPreloadDecisionQuestion();
        $companionQuestion->pass = $pass;
        $companionQuestion->unlockedByRootSkillName = $unlockedByRootSkillName;
        $companionQuestion->subSkillPassSubject = $subSkillPassSubject;
        return $companionQuestion;
    }

    protected function askAndApplySkillPreloadFollowUpQuestion(AIConversation $conversation, AgentSkillPreloadDecisionQuestion $followUpQuestion, AgentDecisionModelSettings $decisionModelSettings, ?string $runToken, ?AgentRun $agentRun): void
    {
        $this->questionsAsked[] = $followUpQuestion;
    }
}
