<?php

declare(strict_types=1);

namespace DDD\Tests\Agents\Domain\AI\Repo\Argus\Conversations\Decisions;

use DDD\Domain\AI\Entities\Conversations\Agent\Decisions\AgentDecisionModelSettings;
use DDD\Domain\AI\Entities\MCPPackages\ToolResultInjectionScreeningOutcome;
use DDD\Domain\AI\Repo\Argus\Conversations\Decisions\ArgusAgentToolResultInjectionDecision;
use DDD\Infrastructure\Libs\Config;
use DDD\Tests\Agents\Support\UnitTestCase;

/**
 * The tool-result screen's threshold is the setting `AI.decisionModel.toolResultInjectionMinimumProbability`
 * (default 0.7), read by the decision's own check and by the screening outcome alike.
 */
class ToolResultInjectionThresholdSettingTest extends UnitTestCase
{
    protected function tearDown(): void
    {
        Config::resetSettingOverridesForTest();
        parent::tearDown();
    }

    public function testThePackageDefaultIsZeroPointSeven(): void
    {
        $packageDecisionModelConfig = require dirname(__DIR__, 7) . '/config/app/AI/decisionModel.php';
        self::assertSame(0.7, $packageDecisionModelConfig['toolResultInjectionMinimumProbability']);
        self::assertSame(0.7, ArgusAgentToolResultInjectionDecision::MINIMUM_INJECTION_PROBABILITY, 'the fallback matches the default');
        self::assertSame(0.7, ArgusAgentToolResultInjectionDecision::minimumInjectionProbability());
    }

    public function testAResultAtZeroPointFiftyFourIsNoLongerFlaggedAtTheDefault(): void
    {
        self::assertFalse($this->buildOutcome(0.54)->flagsInjection(), 'the saved-website case of Jev 1.16');
        self::assertFalse($this->buildChunkDecision(0.54)->flagsInjection());
        self::assertTrue($this->buildOutcome(0.7)->flagsInjection(), 'at the threshold flags');
        self::assertTrue($this->buildChunkDecision(0.7)->flagsInjection());
    }

    public function testTheSettingIsReadByBothChecks(): void
    {
        Config::overrideSettingForTest(AgentDecisionModelSettings::TOOL_RESULT_INJECTION_MINIMUM_PROBABILITY_SETTING_PATH, 0.9);
        self::assertSame(0.9, ArgusAgentToolResultInjectionDecision::minimumInjectionProbability());
        self::assertFalse($this->buildOutcome(0.85)->flagsInjection());
        self::assertFalse($this->buildChunkDecision(0.85)->flagsInjection());
        self::assertTrue($this->buildOutcome(0.9)->flagsInjection());
        self::assertTrue($this->buildChunkDecision(0.9)->flagsInjection());
    }

    public function testTheOldThresholdIsReachableThroughTheSetting(): void
    {
        Config::overrideSettingForTest(AgentDecisionModelSettings::TOOL_RESULT_INJECTION_MINIMUM_PROBABILITY_SETTING_PATH, 0.5);
        self::assertTrue($this->buildOutcome(0.54)->flagsInjection());
        self::assertTrue($this->buildChunkDecision(0.54)->flagsInjection());
        self::assertFalse($this->buildOutcome(0.49)->flagsInjection());
    }

    public function testAValueThatIsNoProbabilityFallsBackToTheConstant(): void
    {
        foreach (['high', 1.5, -0.1, true] as $unusableSetting) {
            Config::overrideSettingForTest(AgentDecisionModelSettings::TOOL_RESULT_INJECTION_MINIMUM_PROBABILITY_SETTING_PATH, $unusableSetting);
            self::assertSame(ArgusAgentToolResultInjectionDecision::MINIMUM_INJECTION_PROBABILITY, ArgusAgentToolResultInjectionDecision::minimumInjectionProbability());
        }
        Config::overrideSettingForTest(AgentDecisionModelSettings::TOOL_RESULT_INJECTION_MINIMUM_PROBABILITY_SETTING_PATH, '0.6');
        self::assertSame(0.6, ArgusAgentToolResultInjectionDecision::minimumInjectionProbability(), 'a numeric string counts');
    }

    protected function buildOutcome(float $highestInjectionProbability): ToolResultInjectionScreeningOutcome
    {
        $screeningOutcome = new ToolResultInjectionScreeningOutcome();
        $screeningOutcome->highestInjectionProbability = $highestInjectionProbability;
        return $screeningOutcome;
    }

    protected function buildChunkDecision(float $injectionProbability): ArgusAgentToolResultInjectionDecision
    {
        $chunkDecision = ArgusAgentToolResultInjectionDecision::newInstance();
        $chunkDecision->injectionProbability = $injectionProbability;
        return $chunkDecision;
    }
}
