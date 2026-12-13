<?php

declare(strict_types=1);

namespace DDD\Tests\Agents\Domain\AI\Entities\Conversations;

use DDD\Domain\AI\Entities\Conversations\Agent\AgentRun;
use DDD\Domain\AI\Entities\Conversations\AIConversation;
use DDD\Domain\AI\Services\AIModelsService;
use DDD\Domain\AI\Services\Conversations\Agent\AgentDelegationModelTiersService;
use DDD\Tests\Agents\Support\IntegrationTestCase;
use ReflectionClass;

/**
 * Whether the model can see is judged by the model the run actually runs on, in the advisor's order: the run's
 * override, else the conversation's, else the agent default; fail-open for an unknown or unresolvable model.
 */
class ModelVisionFollowsTheRunTest extends IntegrationTestCase
{
    protected DefaultAgentModelTiersServiceDouble $agentDelegationModelTiersService;

    protected function setUp(): void
    {
        parent::setUp();
        $this->agentDelegationModelTiersService = new DefaultAgentModelTiersServiceDouble();
        $this->replaceService(AgentDelegationModelTiersService::class, $this->agentDelegationModelTiersService);
        $this->replaceService(AIModelsService::class, new BlindModelCatalogDouble());
    }

    public function testTheRunsModelDecidesBeforeTheConversationsModel(): void
    {
        $conversation = AIConversation::newInstance();
        $conversation->aiModelNameOverride = 'TEST.SEEING';

        self::assertTrue($conversation->findEffectiveModelHasVision());
        self::assertFalse($conversation->findEffectiveModelHasVisionOfRun($this->runOnModel('TEST.BLIND')), 'a run on a blind model is blind');
        self::assertFalse($conversation->buildAISkillOfferRestrictions($this->runOnModel('TEST.BLIND'))->modelHasVision);
        self::assertTrue($conversation->findEffectiveModelHasVisionOfRun($this->runOnModel(null)), 'no run model: the conversation\'s');

        $conversation->aiModelNameOverride = 'TEST.BLIND';
        self::assertFalse($conversation->findEffectiveModelHasVisionOfRun(null));
        self::assertTrue($conversation->findEffectiveModelHasVisionOfRun($this->runOnModel('TEST.SEEING')), 'a seeing run model on a blind conversation sees');
    }

    public function testWithoutAnOverrideTheAgentDefaultDecidesAndAnUnknownModelSees(): void
    {
        $conversation = AIConversation::newInstance();

        self::assertTrue($conversation->findEffectiveModelHasVision(), 'no model resolves: fail-open');
        $this->agentDelegationModelTiersService->defaultAgentModelName = 'TEST.BLIND';
        self::assertFalse($conversation->findEffectiveModelHasVision(), 'the agent default is blind');
        self::assertTrue($conversation->findEffectiveModelHasVisionOfRun($this->runOnModel('TEST.SEEING')));
        self::assertTrue($conversation->findEffectiveModelHasVisionOfRun($this->runOnModel('Some.Unknown')), 'a model the catalog does not know sees');
    }

    protected function runOnModel(?string $modelNameOverride): AgentRun
    {
        /** @var AgentRun $agentRun */
        $agentRun = (new ReflectionClass(AgentRun::class))->newInstanceWithoutConstructor();
        $agentRun->modelNameOverride = $modelNameOverride;
        return $agentRun;
    }
}
