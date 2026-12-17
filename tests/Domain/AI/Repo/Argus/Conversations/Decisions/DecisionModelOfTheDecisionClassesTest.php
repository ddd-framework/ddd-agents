<?php

declare(strict_types=1);

namespace DDD\Tests\Agents\Domain\AI\Repo\Argus\Conversations\Decisions;

use DDD\Domain\AI\Entities\Conversations\Agent\Decisions\AgentDecisionModelSettings;
use DDD\Domain\AI\Entities\Models\AIModel;
use DDD\Domain\AI\Repo\Argus\Attributes\ArgusLanguageModel;
use DDD\Domain\AI\Repo\Argus\Conversations\Decisions\ArgusAgentProbeDecision;
use DDD\Infrastructure\Libs\Config;
use DDD\Tests\Agents\Support\UnitTestCase;
use ReflectionClass;

/**
 * Every decision class runs on ONE model: `AIModel::DEFAULT_DECISION_MODEL`, replaceable by the host setting
 * `AI.decisionModel.model` ({@see AgentDecisionModelSettings::MODEL_SETTING_PATH}); no class names a version of its own.
 */
class DecisionModelOfTheDecisionClassesTest extends UnitTestCase
{
    protected function tearDown(): void
    {
        Config::resetSettingOverridesForTest();
        parent::tearDown();
    }

    public function testEveryDecisionClassNamesTheOneDecisionModelAndTheSetting(): void
    {
        $decisionClassFiles = glob(dirname(__DIR__, 7) . '/src/Domain/AI/Repo/Argus/Conversations/Decisions/*.php') ?: [];
        $checkedClasses = [];
        foreach ($decisionClassFiles as $decisionClassFile) {
            $className = 'DDD\\Domain\\AI\\Repo\\Argus\\Conversations\\Decisions\\' . basename($decisionClassFile, '.php');
            if (!class_exists($className)) {
                continue;
            }
            $argusLanguageModelAttributes = (new ReflectionClass($className))->getAttributes(ArgusLanguageModel::class);
            if ($argusLanguageModelAttributes === []) {
                continue;
            }
            $argusLanguageModel = $argusLanguageModelAttributes[0]->newInstance();
            self::assertSame(AIModel::DEFAULT_DECISION_MODEL, $argusLanguageModel->defaultAIModelName, $className);
            self::assertSame(AgentDecisionModelSettings::MODEL_SETTING_PATH, $argusLanguageModel->modelNameSettingPath, $className);
            $checkedClasses[] = $className;
        }
        self::assertGreaterThanOrEqual(8, count($checkedClasses), 'the decision classes were found');
    }

    public function testWithoutTheSettingADecisionRunsOnTheDefaultDecisionModel(): void
    {
        self::assertSame(AIModel::MODEL_TYPESAFE_JEV_1_16, AIModel::DEFAULT_DECISION_MODEL);
        self::assertSame(AIModel::DEFAULT_DECISION_MODEL, (new ArgusAgentProbeDecision())->getAIModel()?->name);
        self::assertSame(AIModel::DEFAULT_DECISION_MODEL, AgentDecisionModelSettings::currentDecisionModelName());
        self::assertNull(Config::getSetting(AgentDecisionModelSettings::MODEL_SETTING_PATH), 'the package default names no model');
    }

    public function testTheHostSettingMovesEveryDecisionToItsModel(): void
    {
        Config::overrideSettingForTest(AgentDecisionModelSettings::MODEL_SETTING_PATH, AIModel::MODEL_TYPESAFE_JEV_1_13);

        self::assertSame(AIModel::MODEL_TYPESAFE_JEV_1_13, (new ArgusAgentProbeDecision())->getAIModel()?->name);
        self::assertSame(AIModel::MODEL_TYPESAFE_JEV_1_13, AgentDecisionModelSettings::currentDecisionModelName());
    }

    public function testAnUnknownModelInTheSettingKeepsTheDefault(): void
    {
        Config::overrideSettingForTest(AgentDecisionModelSettings::MODEL_SETTING_PATH, 'TYPESAFE.NO_SUCH_MODEL');

        self::assertSame(AIModel::DEFAULT_DECISION_MODEL, (new ArgusAgentProbeDecision())->getAIModel()?->name);
        self::assertSame(AIModel::DEFAULT_DECISION_MODEL, AgentDecisionModelSettings::currentDecisionModelName());
    }
}
