<?php

declare(strict_types=1);

namespace DDD\Tests\Agents\Domain\AI\Entities\Conversations\Agent\Tools;

use DDD\Domain\AI\Entities\Conversations\Agent\Delegation\AgentDelegationModelChoice;
use DDD\Domain\AI\Entities\Conversations\Agent\Delegation\AgentDelegationModelTierSettings;
use DDD\Domain\AI\Entities\Conversations\Agent\Delegation\AgentSubAgentRequest;
use DDD\Domain\AI\Entities\Conversations\Agent\Tools\DelegateTool;
use DDD\Domain\AI\Entities\Conversations\Agent\Tools\DelegateToolArguments;
use DDD\Domain\AI\Entities\Conversations\Messages\Delegation\DelegationSubAgentRecord;
use DDD\Domain\AI\Entities\Skills\AISkills;
use DDD\Infrastructure\Base\DateTime\DateTime;
use DDD\Tests\Agents\Support\UnitTestCase;

/**
 * `delegate` with the host's model tiers: the `tier` argument exists only when tiers are mapped (an enum of the mapped
 * tiers, on the call and on every item), the description carries the division-of-work rule always and the facts and
 * the tier sentence only with tiers; the call's `tier` is read (an item without one takes the call's); the record of
 * the spawned sub-agent keeps its model, tier and note.
 */
class DelegateToolModelTiersTest extends UnitTestCase
{
    public function testWithoutTiersTheSchemaHasNoTierAndTheDescriptionCarriesTheRuleOnly(): void
    {
        $function = DelegateTool::forCatalog(new AISkills())->withModelTiers([], 'facts')->toOpenAiToolSchema()['function'];

        self::assertArrayNotHasKey(DelegateToolArguments::MODEL_TIER_ARGUMENT, $function['parameters']['properties']);
        self::assertStringContainsString(DelegateTool::DIVISION_OF_WORK_RULE, $function['description']);
        self::assertStringNotContainsString(DelegateTool::TIER_RULE, $function['description']);
        self::assertStringNotContainsString('facts', $function['description']);
    }

    public function testWithTiersTheCallAndEveryItemOfferTheMappedTiers(): void
    {
        $function = DelegateTool::forCatalog(new AISkills())
            ->withModelTiers(['FAST', 'STRONG'], "Sub-agent tiers:\nYour tier: STRONG.")
            ->toOpenAiToolSchema()['function'];
        $properties = $function['parameters']['properties'];

        self::assertSame(['FAST', 'STRONG'], $properties[DelegateToolArguments::MODEL_TIER_ARGUMENT]['enum']);
        self::assertSame('boolean', $properties[DelegateToolArguments::FINAL_CHECK_ARGUMENT]['type']);
        self::assertSame(['FAST', 'STRONG'], $properties[DelegateToolArguments::PARALLEL_TASKS_ARGUMENT]['items']['properties'][DelegateToolArguments::MODEL_TIER_ARGUMENT]['enum']);
        self::assertStringEndsWith(DelegateTool::DIVISION_OF_WORK_RULE . ' ' . DelegateTool::TIER_RULE . "\nSub-agent tiers:\nYour tier: STRONG.", $function['description']);
    }

    public function testTheTierOfTheCallIsReadAndAnItemWithoutOneTakesTheCalls(): void
    {
        self::assertSame('FAST', DelegateToolArguments::fromToolCallArguments(['task' => 'Write it', 'skill_names' => ['A.B'], 'tier' => ' fast '])->modelTier);
        self::assertNull(DelegateToolArguments::fromToolCallArguments(['task' => 'Write it', 'skill_names' => ['A.B']])->modelTier);

        $delegateToolArguments = DelegateToolArguments::fromToolCallArguments([
            'tier' => 'FAST',
            'parallelTasks' => [
                ['task' => 'One', 'skill_names' => ['A.B']],
                ['task' => 'Two', 'skill_names' => ['A.B'], 'tier' => 'BALANCED'],
            ],
        ]);
        $itemTiers = [];
        foreach ($delegateToolArguments->parallelTaskArguments->getElements() as $itemArguments) {
            $itemTiers[] = $itemArguments->modelTier;
        }
        self::assertSame(['FAST', 'BALANCED'], $itemTiers);
        self::assertSame('FAST', DelegateToolArguments::fromToolCallArguments(['tier' => 'FAST', 'parallelTasks' => [['task' => 'One']]])->modelTier, 'one item is the call');
    }

    public function testTheRecordKeepsTheModelTierAndNoteAndTheAnswerCarriesTheNote(): void
    {
        $agentSubAgentRequest = AgentSubAgentRequest::forModelCall(DelegateToolArguments::fromToolCallArguments(['task' => 'Write it', 'skill_names' => ['A.B'], 'tier' => 'STRONG']));
        self::assertSame('STRONG', $agentSubAgentRequest->requestedModelTier);
        self::assertSame('STRONG', $agentSubAgentRequest->buildDelegateCallArguments()['tier']);
        $agentSubAgentRequest->modelChoice = AgentDelegationModelChoice::onParentModel('STRONG', 'TEST.BALANCED', 'BALANCED', 'Tier STRONG is above your tier (BALANCED).');

        $delegationSubAgentRecord = DelegationSubAgentRecord::queued(3, $agentSubAgentRequest, 77, new DateTime('2026-12-13 10:00:00'));
        $storedRecord = $delegationSubAgentRecord->mapToRepository();
        self::assertSame('TEST.BALANCED', $storedRecord['modelName']);
        self::assertSame('BALANCED', $storedRecord['modelTier']);
        $readRecord = DelegationSubAgentRecord::fromStoredArray($storedRecord);
        self::assertSame('Tier STRONG is above your tier (BALANCED).', $readRecord->modelTierNote);
        self::assertStringEndsWith('when it ends. Tier STRONG is above your tier (BALANCED).', $readRecord->buildSpawnAnswerText(null));
        self::assertStringContainsString('model TEST.BALANCED (tier BALANCED)', $readRecord->buildOperatorHeadLine());

        $recordWithoutChoice = DelegationSubAgentRecord::queued(4, AgentSubAgentRequest::forModelCall(DelegateToolArguments::fromToolCallArguments(['task' => 'X'])), 78, new DateTime('2026-12-13 10:00:00'));
        self::assertArrayNotHasKey('modelName', $recordWithoutChoice->mapToRepository(), 'a record without a choice stores what it stored before');
    }

    public function testTheSettingsKeepOnlyKnownTiersInTheirOrder(): void
    {
        $agentDelegationModelTierSettings = AgentDelegationModelTierSettings::fromSettingValues(
            ['strong' => 'TEST.STRONG', 'FAST' => ' TEST.FAST ', 'TURBO' => 'TEST.X', 'BALANCED' => ''],
            'nonsense',
            '5'
        );

        self::assertSame(['FAST' => 'TEST.FAST', 'STRONG' => 'TEST.STRONG'], $agentDelegationModelTierSettings->modelNamesByTier);
        self::assertNull($agentDelegationModelTierSettings->defaultTier);
        self::assertSame(5, $agentDelegationModelTierSettings->subAgentStartSeconds);
        self::assertSame('STRONG', $agentDelegationModelTierSettings->findTierOfModelName('TEST.STRONG'));
        self::assertNull($agentDelegationModelTierSettings->findTierOfModelName('TEST.OTHER'));
        self::assertFalse(AgentDelegationModelTierSettings::fromSettingValues(null, null, null)->hasMappedTiers());
    }
}
