<?php

declare(strict_types=1);

namespace DDD\Tests\Agents\Domain\AI\Services\Conversations\Agent\ModelTiers;

use DDD\Domain\AI\Entities\Conversations\Agent\Delegation\AgentDelegationModelTierSettings;
use DDD\Domain\AI\Services\Conversations\Agent\AgentDelegationModelTiersService;
use DDD\Tests\Agents\Support\UnitTestCase;

/**
 * The model of a sub-agent from its requested tier: the mapped model, never above the parent (capped to the parent's
 * model with a note), an unmapped or unknown tier on the parent's model with a note, the host's default tier, a blind
 * model refused for a task whose skills need pictures; the facts the model reads about the tiers; and the check of the
 * host's mapping.
 */
class AgentDelegationModelTiersServiceTest extends UnitTestCase
{
    public function testWithoutATierTheSubAgentRunsOnItsParentsModel(): void
    {
        $agentDelegationModelChoice = (new AgentDelegationModelTiersServiceDouble())->chooseModelOfSubAgent(null, 'TEST.STRONG', []);

        self::assertNull($agentDelegationModelChoice->pinnedModelName);
        self::assertSame('TEST.STRONG', $agentDelegationModelChoice->modelName);
        self::assertSame('STRONG', $agentDelegationModelChoice->tier);
        self::assertNull($agentDelegationModelChoice->note);
    }

    public function testAMappedTierBelowTheParentPinsItsModel(): void
    {
        $agentDelegationModelChoice = (new AgentDelegationModelTiersServiceDouble())->chooseModelOfSubAgent('fast', 'TEST.STRONG', ['Documents.Build']);

        self::assertSame('TEST.FAST', $agentDelegationModelChoice->pinnedModelName);
        self::assertSame('FAST', $agentDelegationModelChoice->tier);
        self::assertSame('FAST', $agentDelegationModelChoice->requestedTier);
        self::assertNull($agentDelegationModelChoice->note);
    }

    public function testATierAboveTheParentIsCappedToTheParentsModel(): void
    {
        $agentDelegationModelChoice = (new AgentDelegationModelTiersServiceDouble())->chooseModelOfSubAgent('STRONG', 'TEST.BALANCED', []);

        self::assertNull($agentDelegationModelChoice->pinnedModelName);
        self::assertSame('TEST.BALANCED', $agentDelegationModelChoice->modelName);
        self::assertSame('BALANCED', $agentDelegationModelChoice->tier);
        self::assertSame('Tier STRONG is above your tier (BALANCED); a sub-agent never runs above you, it runs on your model.', $agentDelegationModelChoice->note);
    }

    public function testAParentOnAnUnmappedModelIsComparedByPrice(): void
    {
        $agentDelegationModelTiersService = new AgentDelegationModelTiersServiceDouble();

        $samePriceChoice = $agentDelegationModelTiersService->chooseModelOfSubAgent('FAST', 'TEST.BLIND', []);
        self::assertSame('TEST.FAST', $samePriceChoice->pinnedModelName, 'the same price is not above the parent');
        self::assertSame('FAST', $samePriceChoice->tier);
        self::assertNull($samePriceChoice->note);

        $dearerChoice = $agentDelegationModelTiersService->chooseModelOfSubAgent('STRONG', 'TEST.BLIND', []);
        self::assertNull($dearerChoice->pinnedModelName);
        self::assertSame('Tier STRONG is above your model; a sub-agent never runs above you, it runs on your model.', $dearerChoice->note);

        $unknownParentChoice = $agentDelegationModelTiersService->chooseModelOfSubAgent('FAST', 'TEST.UNKNOWN', []);
        self::assertNull($unknownParentChoice->pinnedModelName, 'a price that cannot be compared counts as above');
    }

    public function testAnUnmappedTierRunsOnTheParentsModelWithANote(): void
    {
        $agentDelegationModelTiersService = new AgentDelegationModelTiersServiceDouble();
        $agentDelegationModelTiersService->agentDelegationModelTierSettings = AgentDelegationModelTierSettings::fromSettingValues(['STRONG' => 'TEST.STRONG'], null, null);

        $agentDelegationModelChoice = $agentDelegationModelTiersService->chooseModelOfSubAgent('FAST', 'TEST.STRONG', []);

        self::assertNull($agentDelegationModelChoice->pinnedModelName);
        self::assertSame('TEST.STRONG', $agentDelegationModelChoice->modelName);
        self::assertSame('Tier FAST is not mapped here; the sub-agent runs on your model.', $agentDelegationModelChoice->note);
    }

    public function testAnUnknownTierNameRunsOnTheParentsModelWithANote(): void
    {
        $agentDelegationModelChoice = (new AgentDelegationModelTiersServiceDouble())->chooseModelOfSubAgent('TURBO', 'TEST.STRONG', []);

        self::assertNull($agentDelegationModelChoice->pinnedModelName);
        self::assertSame('Tier TURBO does not exist (tiers: FAST, BALANCED, STRONG); the sub-agent runs on your model.', $agentDelegationModelChoice->note);
    }

    public function testTheDefaultTierAppliesWhenTheRequestNamesNone(): void
    {
        $agentDelegationModelTiersService = new AgentDelegationModelTiersServiceDouble();
        $agentDelegationModelTiersService->agentDelegationModelTierSettings = AgentDelegationModelTierSettings::fromSettingValues(
            ['FAST' => 'TEST.FAST', 'STRONG' => 'TEST.STRONG'],
            'fast',
            null
        );

        self::assertSame('TEST.FAST', $agentDelegationModelTiersService->chooseModelOfSubAgent(null, 'TEST.STRONG', [])->pinnedModelName);
        self::assertNull($agentDelegationModelTiersService->chooseModelOfSubAgent('STRONG', 'TEST.STRONG', [])->pinnedModelName, 'the own tier keeps the parent\'s model');
    }

    public function testABlindModelIsNotPinnedForSkillsThatNeedPictures(): void
    {
        $agentDelegationModelTiersService = new AgentDelegationModelTiersServiceDouble();
        $agentDelegationModelTiersService->agentDelegationModelTierSettings = AgentDelegationModelTierSettings::fromSettingValues(
            ['FAST' => 'TEST.BLIND', 'STRONG' => 'TEST.STRONG'],
            null,
            null
        );

        $visionChoice = $agentDelegationModelTiersService->chooseModelOfSubAgent('FAST', 'TEST.STRONG', ['Image.Analysis', 'Documents.Build']);
        self::assertNull($visionChoice->pinnedModelName);
        self::assertSame('The model of tier FAST cannot see pictures, which Image.Analysis needs; the sub-agent runs on your model.', $visionChoice->note);
        self::assertSame('TEST.BLIND', $agentDelegationModelTiersService->chooseModelOfSubAgent('FAST', 'TEST.STRONG', ['Documents.Build'])->pinnedModelName);
    }

    public function testAModelOfferedToNoAgentIsNotPinned(): void
    {
        $agentDelegationModelTiersService = new AgentDelegationModelTiersServiceDouble();
        $agentDelegationModelTiersService->agentDelegationModelTierSettings = AgentDelegationModelTierSettings::fromSettingValues(
            ['FAST' => 'TEST.NOT_FOR_AGENTS', 'STRONG' => 'TEST.STRONG'],
            null,
            null
        );

        $agentDelegationModelChoice = $agentDelegationModelTiersService->chooseModelOfSubAgent('FAST', 'TEST.STRONG', []);
        self::assertNull($agentDelegationModelChoice->pinnedModelName);
        self::assertSame('The model of tier FAST is not available to agents here; the sub-agent runs on your model.', $agentDelegationModelChoice->note);
    }

    public function testTheFactsNameTheOwnTierAndEachTiersPriceAndSpeed(): void
    {
        $agentDelegationModelTiersService = new AgentDelegationModelTiersServiceDouble();

        self::assertSame(
            "Sub-agent tiers (prices per token against your model): \n"
            . "Your tier: STRONG.\n"
            . "- FAST: ≈ 1/40 of your price, ≈ 3× your speed\n"
            . "- BALANCED: ≈ 1/2 of your price\n"
            . "- STRONG: your model\n"
            . 'Without `tier` a sub-agent runs on your model; a tier above yours runs on your model. Starting a sub-agent costs about 8 s before its first step.',
            $agentDelegationModelTiersService->buildModelTierFactsText('TEST.STRONG')
        );
        self::assertStringContainsString("Your tier: BALANCED.\n- FAST: ≈ 1/20 of your price\n- BALANCED: your model\n- STRONG: above your tier (runs on your model)", (string)$agentDelegationModelTiersService->buildModelTierFactsText('TEST.BALANCED'));
        self::assertStringContainsString('Your tier: none (your model is mapped to no tier).', (string)$agentDelegationModelTiersService->buildModelTierFactsText('TEST.BLIND'));

        $agentDelegationModelTiersService->agentDelegationModelTierSettings = AgentDelegationModelTierSettings::fromSettingValues([], null, null);
        self::assertNull($agentDelegationModelTiersService->buildModelTierFactsText('TEST.STRONG'), 'no tiers, no facts');
    }

    public function testTheFactsNameTheDefaultTierAndTheConfiguredStartCost(): void
    {
        $agentDelegationModelTiersService = new AgentDelegationModelTiersServiceDouble();
        $agentDelegationModelTiersService->agentDelegationModelTierSettings = AgentDelegationModelTierSettings::fromSettingValues(
            ['FAST' => 'TEST.FAST', 'STRONG' => 'TEST.STRONG'],
            'FAST',
            12
        );

        self::assertStringEndsWith(
            'Without `tier` a sub-agent runs on FAST; a tier above yours runs on your model. Starting a sub-agent costs about 12 s before its first step.',
            (string)$agentDelegationModelTiersService->buildModelTierFactsText('TEST.STRONG')
        );
    }

    public function testAModelBelowTheHighestTierIsToldTheAdvisorIsThereWhenUnsure(): void
    {
        $agentDelegationModelTiersService = new AgentDelegationModelTiersServiceDouble();

        self::assertStringContainsString(AgentDelegationModelTiersService::ADVISOR_WHEN_UNSURE_FACT, (string)$agentDelegationModelTiersService->buildModelTierFactsText('TEST.FAST'));
        self::assertStringNotContainsString(AgentDelegationModelTiersService::ADVISOR_WHEN_UNSURE_FACT, (string)$agentDelegationModelTiersService->buildModelTierFactsText('TEST.STRONG'));
        self::assertSame('TEST.FAST', $agentDelegationModelTiersService->chooseModelOfSubAgent('STRONG', 'TEST.FAST', [])->modelName, 'a sub-agent stays capped: up is the advisor');
        $agentDelegationModelTiersService->advisorAvailable = false;
        self::assertStringNotContainsString(AgentDelegationModelTiersService::ADVISOR_WHEN_UNSURE_FACT, (string)$agentDelegationModelTiersService->buildModelTierFactsText('TEST.FAST'), 'no advisor, no pointer to it');
    }

    public function testTheFactsNameThePicturePricesBesideTheTierPrices(): void
    {
        $agentDelegationModelTiersService = new AgentDelegationModelTiersServiceDouble();
        $agentDelegationModelTiersService->picturePricesFactLine = 'A new picture costs about $0.011 (low), $0.042 (medium); at many pictures this outweighs the model.';

        self::assertStringEndsWith(
            "before its first step.\nA new picture costs about $0.011 (low), $0.042 (medium); at many pictures this outweighs the model.",
            (string)$agentDelegationModelTiersService->buildModelTierFactsText('TEST.STRONG')
        );
    }

    public function testTheCheckNamesEveryProblemOfTheMapping(): void
    {
        $problems = (new AgentDelegationModelTiersServiceDouble())->findModelTierConfigurationProblems(
            ['FAST' => 'TEST.STRONG', 'STRONG' => 'TEST.FAST', 'BALANCED' => 'TEST.MISSING', 'TURBO' => 'TEST.FAST'],
            'BALANCED'
        );

        self::assertSame([
            'Tier BALANCED names TEST.MISSING, which the model catalog does not know; its sub-agents run on their parent\'s model.',
            "Tier 'TURBO' of AI.delegation.modelTiers does not exist (tiers: FAST, BALANCED, STRONG); the entry is ignored.",
            'Tier FAST costs more per token than tier STRONG: a model asking for the cheaper tier gets the dearer model.',
        ], $problems);
        self::assertSame([], (new AgentDelegationModelTiersServiceDouble())->findModelTierConfigurationProblems([], null), 'no tiers is fine');
        self::assertSame(
            ['AI.delegation.defaultTier names FAST, which is not mapped; sub-agents run on their parent\'s model.'],
            (new AgentDelegationModelTiersServiceDouble())->findModelTierConfigurationProblems(['STRONG' => 'TEST.STRONG'], 'fast')
        );
    }
}
