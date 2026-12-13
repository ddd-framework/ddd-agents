<?php

declare(strict_types=1);

namespace DDD\Tests\Agents\Domain\AI\Services\Conversations\Agent\OptimisationGoals;

use DDD\Domain\AI\Entities\Conversations\Agent\AgentModelInput;
use DDD\Domain\AI\Entities\Conversations\Agent\Context\AgentModelInputTailEntry;
use DDD\Domain\AI\Entities\Conversations\Agent\Delegation\AgentDelegationModelTier;
use DDD\Domain\AI\Entities\Conversations\Agent\OptimisationGoals\AgentOptimisationGoal;
use DDD\Domain\AI\Entities\Conversations\Agent\OptimisationGoals\AgentOptimisationGoals;
use DDD\Domain\AI\Entities\Conversations\Agent\OptimisationGoals\AgentOptimisationGoalSettings;
use DDD\Domain\AI\Entities\Conversations\AIConversation;
use DDD\Domain\AI\Entities\Conversations\Messages\AIConversationMessage;
use DDD\Domain\AI\Entities\Conversations\Messages\RunSettings;
use DDD\Domain\AI\Entities\Evals\AgentEvalCase;
use DDD\Domain\AI\Services\Conversations\Agent\AgentOptimisationGoalsService;
use DDD\Tests\Agents\Support\UnitTestCase;

/**
 * The optimisation goals of a conversation: the list as written (known goals, each once, in order), the host's default
 * when the conversation sets none, the defaults each goal picks (the most important goal a map covers decides), the
 * fact line and rule the model reads with the picture prices, the inheritance by a sub-agent, and an evaluation case
 * that sets them.
 */
class AgentOptimisationGoalsServiceTest extends UnitTestCase
{
    public function testTheListKeepsKnownGoalsOnceInTheirOrder(): void
    {
        $agentOptimisationGoals = AgentOptimisationGoals::fromList([' speed', 'COST', 'turbo', 'Speed', 7, null]);

        self::assertSame([AgentOptimisationGoal::SPEED, AgentOptimisationGoal::COST], $agentOptimisationGoals->goals);
        self::assertSame('speed, then cost', $agentOptimisationGoals->describeInWords());
        self::assertSame('[SIGNAL:optimisation-goal] Optimise this conversation for: speed, then cost.', $agentOptimisationGoals->buildFactLine());
        self::assertNull(AgentOptimisationGoals::fromList('COST')->buildFactLine(), 'no list, no goal');
        self::assertSame(['turbo', '7'], AgentOptimisationGoals::findUnknownGoalNames(['cost', 'turbo', 7]));
    }

    public function testTheMostImportantGoalAMapCoversDecides(): void
    {
        $agentOptimisationGoals = AgentOptimisationGoals::fromList(['QUALITY', 'COST']);

        self::assertSame('high', $agentOptimisationGoals->pickValueFromGoalMap(['COST' => 'low', 'QUALITY' => 'high']));
        self::assertSame('FAST', $agentOptimisationGoals->pickValueFromGoalMap(['COST' => 'FAST']), 'a goal the map leaves out falls through');
        self::assertNull($agentOptimisationGoals->pickValueFromGoalMap(['SPEED' => 'FAST']));
    }

    public function testTheSettingsKeepOnlyUsableEntries(): void
    {
        $agentOptimisationGoalSettings = AgentOptimisationGoalSettings::fromSettingValues(
            'QUALITY',
            ['cost' => ' LOW ', 'TURBO' => 'high', 'SPEED' => ''],
            ['COST' => '2', 'SPEED' => 0],
            ['speed' => 'fast']
        );

        self::assertTrue($agentOptimisationGoalSettings->defaultGoals->isEmpty(), 'a default that is no list sets no goal');
        self::assertSame(['COST' => 'low'], $agentOptimisationGoalSettings->pictureQualityByGoal);
        self::assertSame(['COST' => 2], $agentOptimisationGoalSettings->contactSheetAboveByGoal);
        self::assertSame(['SPEED' => 'FAST'], $agentOptimisationGoalSettings->delegationDefaultTierByGoal);
    }

    public function testAConversationWithoutGoalsRunsUnderTheHostsDefault(): void
    {
        $agentOptimisationGoalsService = new AgentOptimisationGoalsServiceDouble();
        $conversation = AIConversation::newInstance();

        self::assertSame(['QUALITY'], $agentOptimisationGoalsService->findGoalsOfConversation($conversation)->goals);
        self::assertSame('high', $agentOptimisationGoalsService->findPictureQualityOfConversation($conversation));
        self::assertSame(6, $agentOptimisationGoalsService->findContactSheetAboveOfConversation($conversation, 6), 'QUALITY has no threshold: the configured one');
        self::assertNull($agentOptimisationGoalsService->findDelegationDefaultTierOfConversation($conversation));

        $agentOptimisationGoalsService->agentOptimisationGoalSettings = AgentOptimisationGoalSettings::fromSettingValues([], [], [], []);
        self::assertNull($agentOptimisationGoalsService->buildGoalsTailText($agentOptimisationGoalsService->findGoalsOfConversation($conversation)), 'no default, no fact: today\'s behaviour');
        self::assertNull($agentOptimisationGoalsService->findPictureQualityOfConversation($conversation));
    }

    public function testTheConversationsOwnGoalsPickTheDefaults(): void
    {
        $agentOptimisationGoalsService = new AgentOptimisationGoalsServiceDouble();
        $conversation = AIConversation::newInstance();
        $agentOptimisationGoalsService->applyGoalsToConversation($conversation, AgentOptimisationGoals::fromList(['COST', 'SPEED']), 42);

        self::assertSame(['COST', 'SPEED'], $conversation->runSettings->optimisationGoals);
        self::assertSame(42, $conversation->runSettings->optimisationGoalsSetByAccountId);
        self::assertNotNull($conversation->runSettings->optimisationGoalsSetAt);
        self::assertSame('low', $agentOptimisationGoalsService->findPictureQualityOfConversation($conversation));
        self::assertSame(2, $agentOptimisationGoalsService->findContactSheetAboveOfConversation($conversation, 6));
        self::assertSame('FAST', $agentOptimisationGoalsService->findDelegationDefaultTierOfConversation($conversation));

        $agentOptimisationGoalsService->applyGoalsToConversation($conversation, AgentOptimisationGoals::fromList([]), 42);
        self::assertSame(['QUALITY'], $agentOptimisationGoalsService->findGoalsOfConversation($conversation)->goals, 'an empty list goes back to the default');
    }

    public function testAWholeWriteKeepsGoalsStoredLater(): void
    {
        $runSettings = RunSettings::newInstance();
        $runSettings->optimisationGoals = ['QUALITY'];
        $runSettings->optimisationGoalsSetAt = '2026-12-13 10:00:00';

        self::assertTrue($runSettings->takeNewerOptimisationGoalsFrom(['optimisationGoals' => ['COST'], 'optimisationGoalsSetByAccountId' => '7', 'optimisationGoalsSetAt' => '2026-12-13 10:00:00.250000']));
        self::assertSame(['COST'], $runSettings->optimisationGoals);
        self::assertSame(7, $runSettings->optimisationGoalsSetByAccountId);
        self::assertFalse($runSettings->takeNewerOptimisationGoalsFrom(['optimisationGoals' => ['SPEED'], 'optimisationGoalsSetAt' => '2026-12-13 09:59:59']), 'older stored goals do not win');
        self::assertFalse($runSettings->takeNewerOptimisationGoalsFrom(null));
        self::assertSame(['COST'], $runSettings->optimisationGoals);
    }

    public function testTheGoalsDecideTheFastTierAndTheCacheLifetime(): void
    {
        $agentOptimisationGoalsService = new AgentOptimisationGoalsServiceDouble();
        $conversation = AIConversation::newInstance();

        self::assertNull($agentOptimisationGoalsService->findFastModeOfConversation($conversation), 'QUALITY maps no bool: as without goals');
        self::assertNull($agentOptimisationGoalsService->findOneHourPromptCacheOfConversation($conversation));

        $agentOptimisationGoalsService->applyGoalsToConversation($conversation, AgentOptimisationGoals::fromList(['COST', 'SPEED']), 42);
        self::assertFalse($agentOptimisationGoalsService->findFastModeOfConversation($conversation), 'cost first: no fast tier');
        self::assertFalse($agentOptimisationGoalsService->findOneHourPromptCacheOfConversation($conversation), 'cost first: 5-minute cache');

        $agentOptimisationGoalsService->applyGoalsToConversation($conversation, AgentOptimisationGoals::fromList(['SPEED', 'COST']), 42);
        self::assertTrue($agentOptimisationGoalsService->findFastModeOfConversation($conversation));
        self::assertFalse($agentOptimisationGoalsService->findOneHourPromptCacheOfConversation($conversation), 'speed maps no cache value, cost below it does');
    }

    public function testTheGoalsAndTiersShareTheVocabularyOfModelSelection(): void
    {
        self::assertSame(['QUALITY', 'COST'], AgentOptimisationGoals::fromList(['capability', 'COST'])->goals);
        self::assertSame('FAST', AgentDelegationModelTier::normalizeTierName('cheap'));
        self::assertSame('STRONG', AgentDelegationModelTier::normalizeTierName('PREMIUM'));
        self::assertSame('BALANCED', AgentDelegationModelTier::normalizeTierName('Balanced'));
    }

    public function testTheModelReadsTheGoalsTheRuleAndThePicturePrices(): void
    {
        $agentOptimisationGoalsService = new AgentOptimisationGoalsServiceDouble();
        $agentOptimisationGoalsService->picturePricesByQuality = ['low' => 0.011, 'medium' => 0.042, 'high' => 0.167];

        $goalsTailText = (string)$agentOptimisationGoalsService->buildGoalsTailText(AgentOptimisationGoals::fromList(['SPEED', 'COST']));

        self::assertStringStartsWith('[SIGNAL:optimisation-goal] Optimise this conversation for: speed, then cost. The goals steer how you work', $goalsTailText);
        self::assertStringContainsString('Cost: pictures usually cost more than the model, so first the picture `quality`', $goalsTailText);
        self::assertLessThan(strpos($goalsTailText, '`tier`'), strpos($goalsTailText, 'number of pictures'), 'for cost, the pictures come before the tier');
        self::assertStringEndsWith('A new picture costs about $0.011 (low), $0.042 (medium), $0.167 (high); at many pictures this outweighs the model.', $goalsTailText);

        $agentOptimisationGoalsService->picturePricesByQuality = [];
        self::assertNull($agentOptimisationGoalsService->buildPicturePricesFactLine(), 'no priced picture model, no price line');
        self::assertStringEndsWith(AgentOptimisationGoalsService::COST_FIGURES_RULE, (string)$agentOptimisationGoalsService->buildGoalsTailText(AgentOptimisationGoals::fromList(['COST'])));
    }

    public function testUnderTheCostGoalTheModelNamesOnlyCostFiguresItRead(): void
    {
        $agentOptimisationGoalsService = new AgentOptimisationGoalsServiceDouble();
        $agentOptimisationGoalsService->picturePricesByQuality = ['low' => 0.011];

        $speedThenCostTail = (string)$agentOptimisationGoalsService->buildGoalsTailText(AgentOptimisationGoals::fromList(['SPEED', 'COST']));
        self::assertStringContainsString(AgentOptimisationGoalsService::COST_FIGURES_RULE, $speedThenCostTail, 'cost at any rank');
        self::assertLessThan(strpos($speedThenCostTail, 'A new picture costs about'), strpos($speedThenCostTail, 'Cost figures:'), 'the rule comes before the prices it fences');
        self::assertStringContainsString('never add costs up', AgentOptimisationGoalsService::COST_FIGURES_RULE);

        self::assertStringNotContainsString('Cost figures:', (string)$agentOptimisationGoalsService->buildGoalsTailText(AgentOptimisationGoals::fromList(['QUALITY', 'SPEED'])), 'no cost goal, no cost-figures rule');
        self::assertNull($agentOptimisationGoalsService->buildCostFiguresRuleLine(AgentOptimisationGoals::fromList(['SPEED'])));
    }

    public function testTheAdvisorUseFollowsTheMostImportantGoal(): void
    {
        $agentOptimisationGoalsService = new AgentOptimisationGoalsServiceDouble();
        self::assertNull($agentOptimisationGoalsService->buildAdvisorUseFactLine(AgentOptimisationGoals::fromList(['COST'])), 'no advisor model, no advisor line');
        $agentOptimisationGoalsService->advisorConfigured = true;

        $speedThenCostTail = (string)$agentOptimisationGoalsService->buildGoalsTailText(AgentOptimisationGoals::fromList(['SPEED', 'COST']));
        self::assertStringContainsString(AgentOptimisationGoalsService::ADVISOR_USE_FACTS_BY_GOAL['SPEED'], $speedThenCostTail);
        self::assertStringNotContainsString(AgentOptimisationGoalsService::ADVISOR_USE_FACTS_BY_GOAL['COST'], $speedThenCostTail, 'the first goal wins');
        self::assertStringContainsString('your own look', $speedThenCostTail);
        self::assertStringContainsString('ONE `consultAdvisor` call per turn', (string)$agentOptimisationGoalsService->buildAdvisorUseFactLine(AgentOptimisationGoals::fromList(['COST', 'QUALITY'])));
        self::assertStringContainsString('checked by `consultAdvisor` before you call it done', (string)$agentOptimisationGoalsService->buildAdvisorUseFactLine(AgentOptimisationGoals::fromList(['QUALITY'])));
        self::assertNull($agentOptimisationGoalsService->buildGoalsTailText(new AgentOptimisationGoals()), 'no goals, no tail');
    }

    public function testTheGoalsRideInTheTailOfEveryCall(): void
    {
        $agentModelInput = new AgentModelInput();
        $agentModelInput->optimisationGoalsTailText = '[SIGNAL:optimisation-goal] Optimise this conversation for: cost.';
        $tailKinds = [];
        foreach ($agentModelInput->buildTailEntries(null, false)->getElements() as $agentModelInputTailEntry) {
            $tailKinds[] = $agentModelInputTailEntry->kind;
        }
        self::assertContains(AgentModelInputTailEntry::KIND_OPTIMISATION_GOALS, $tailKinds);

        $agentModelInputWithoutGoals = new AgentModelInput();
        $tailKindsWithoutGoals = [];
        foreach ($agentModelInputWithoutGoals->buildTailEntries(null, false)->getElements() as $agentModelInputTailEntry) {
            $tailKindsWithoutGoals[] = $agentModelInputTailEntry->kind;
        }
        self::assertNotContains(AgentModelInputTailEntry::KIND_OPTIMISATION_GOALS, $tailKindsWithoutGoals);
    }

    public function testASubAgentWorksForTheGoalsOfItsParent(): void
    {
        $parentConversation = AIConversation::newInstance();
        $parentConversation->id = 4711;
        $parentConversation->runSettings = RunSettings::newInstance();
        $parentConversation->runSettings->optimisationGoals = ['SPEED'];
        $delegationCallMessage = new AIConversationMessage();
        $delegationCallMessage->id = 9001;

        $childConversation = AIConversation::newInstance();
        $childConversation->inheritDelegationScopeFrom($parentConversation, $delegationCallMessage);

        self::assertSame(['SPEED'], $childConversation->getOwnOptimisationGoals()->goals);
    }

    public function testAnEvaluationCaseSetsTheGoals(): void
    {
        self::assertSame(['COST'], AgentEvalCase::fromArray(['id' => 'x', 'prompt' => 'p', 'optimisationGoals' => ['cost', 'nope']])->getOptimisationGoals()->goals);
        self::assertTrue(AgentEvalCase::fromArray(['id' => 'x', 'prompt' => 'p'])->getOptimisationGoals()->isEmpty());
    }
}
