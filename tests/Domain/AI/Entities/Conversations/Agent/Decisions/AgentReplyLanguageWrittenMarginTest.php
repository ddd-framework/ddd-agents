<?php

declare(strict_types=1);

namespace DDD\Tests\Agents\Domain\AI\Entities\Conversations\Agent\Decisions;

use DDD\Domain\AI\Entities\Conversations\Agent\Decisions\AgentDecisionAnswerProbabilities;
use DDD\Domain\AI\Entities\Conversations\Agent\Decisions\AgentReplyLanguageDecision;
use DDD\Domain\AI\Entities\Conversations\Agent\Decisions\AgentReplyLanguageResolution;
use DDD\Domain\AI\Entities\Conversations\Agent\Decisions\AgentReplyLanguageSettings;
use DDD\Infrastructure\Libs\Config;
use DDD\Tests\Agents\Support\TemporaryApplicationConfigDirectory;
use DDD\Tests\Agents\Support\UnitTestCase;

/**
 * The margin rule of the written answer: a written language below the confidence floor still decides when it leads
 * the next language of the reported distribution by a wide margin (two neighbour languages share the mass of a clear
 * answer); a close split stays no answer, and without settings or a distribution the plain floor holds.
 */
class AgentReplyLanguageWrittenMarginTest extends UnitTestCase
{
    protected const array CODES = ['de', 'en', 'fr', 'lb'];

    protected function tearDown(): void
    {
        Config::resetSettingOverridesForTest();
        parent::tearDown();
    }

    /** @param array<string, float> $reportedProbabilities */
    protected function resolveWritten(string $written, float $writtenConfidence, array $reportedProbabilities, ?AgentReplyLanguageSettings $agentReplyLanguageSettings): AgentReplyLanguageResolution
    {
        return AgentReplyLanguageDecision::resolveByRecency(
            'none', 0.98, $written, $writtenConfidence,
            null, null, null, 0.0, null,
            'en', self::CODES,
            AgentReplyLanguageDecision::MINIMUM_CONFIDENCE,
            false,
            AgentDecisionAnswerProbabilities::fromReported(
                $reportedProbabilities,
                array_merge(self::CODES, [AgentReplyLanguageDecision::ANSWER_NONE, AgentReplyLanguageDecision::ANSWER_UNDECIDABLE, AgentReplyLanguageDecision::ANSWER_OTHER, AgentReplyLanguageDecision::ANSWER_CONFLICTING])
            ),
            $agentReplyLanguageSettings
        );
    }

    public function testAClearLeaderBelowTheFloorDecidesWithTheDefaultSettings(): void
    {
        // the recorded case: de 0.89 / lb 0.11, confidence 0.88, configured en
        $replyLanguageResolution = $this->resolveWritten('de', 0.88, ['de' => 0.89, 'lb' => 0.11], AgentReplyLanguageSettings::current());

        self::assertSame('de', $replyLanguageResolution->languageCode);
        self::assertSame(AgentReplyLanguageDecision::SOURCE_WRITTEN, $replyLanguageResolution->source);
    }

    public function testWithoutSettingsOrWithoutADistributionThePlainFloorHolds(): void
    {
        self::assertSame(AgentReplyLanguageDecision::SOURCE_CONFIG, $this->resolveWritten('de', 0.88, ['de' => 0.89, 'lb' => 0.11], null)->source);
        self::assertSame(AgentReplyLanguageDecision::SOURCE_CONFIG, $this->resolveWritten('de', 0.88, [], AgentReplyLanguageSettings::current())->source);
    }

    public function testALeaderBelowTheMinimumProbabilityStaysNoAnswer(): void
    {
        $replyLanguageResolution = $this->resolveWritten('de', 0.7, ['de' => 0.7, 'lb' => 0.3], AgentReplyLanguageSettings::current());

        self::assertSame('en', $replyLanguageResolution->languageCode);
        self::assertSame(AgentReplyLanguageDecision::SOURCE_CONFIG, $replyLanguageResolution->source);
    }

    public function testACloseCallStaysNoAnswerEvenWhenTheProbabilityFloorIsLow(): void
    {
        $lowProbabilityFloor = AgentReplyLanguageSettings::forThresholds(0.5, 0.5);

        self::assertSame(AgentReplyLanguageDecision::SOURCE_CONFIG, $this->resolveWritten('de', 0.6, ['de' => 0.6, 'lb' => 0.4], $lowProbabilityFloor)->source, 'a lead of 0.2 is no clear lead');
        self::assertSame(AgentReplyLanguageDecision::SOURCE_WRITTEN, $this->resolveWritten('de', 0.76, ['de' => 0.76, 'lb' => 0.24], $lowProbabilityFloor)->source, 'a lead of 0.52 is');
    }

    public function testTheAbstentionMassDoesNotCountAsTheSecondLanguage(): void
    {
        $replyLanguageResolution = $this->resolveWritten('de', 0.82, ['de' => 0.82, 'undecidable' => 0.1, 'lb' => 0.08], AgentReplyLanguageSettings::current());

        self::assertSame('de', $replyLanguageResolution->languageCode);
    }

    public function testTheLeaderMustBeTheWrittenAnswerAndALanguageOfTheClosedSet(): void
    {
        self::assertFalse(AgentReplyLanguageDecision::isClearWrittenLeaderByMargin(
            'lb',
            AgentDecisionAnswerProbabilities::fromReported(['de' => 0.89, 'lb' => 0.11], self::CODES),
            self::CODES,
            AgentReplyLanguageSettings::current()
        ));
        self::assertFalse(AgentReplyLanguageDecision::isClearWrittenLeaderByMargin(
            'de',
            AgentDecisionAnswerProbabilities::fromReported(['de' => 0.89, 'lb' => 0.11], self::CODES),
            ['en', 'lb'],
            AgentReplyLanguageSettings::current()
        ));
    }

    public function testTheThresholdsAreSettingsWithPackageDefaults(): void
    {
        $agentReplyLanguageSettings = AgentReplyLanguageSettings::current();
        self::assertSame(0.8, $agentReplyLanguageSettings->minimumWrittenProbabilityWithMargin);
        self::assertSame(0.5, $agentReplyLanguageSettings->minimumWrittenMarginOverSecondLanguage);

        Config::overrideSettingForTest(AgentReplyLanguageSettings::SETTING_MINIMUM_WRITTEN_PROBABILITY_WITH_MARGIN, 0.85);
        Config::overrideSettingForTest(AgentReplyLanguageSettings::SETTING_MINIMUM_WRITTEN_MARGIN_OVER_SECOND_LANGUAGE, 1.0);
        $agentReplyLanguageSettings = AgentReplyLanguageSettings::current();
        self::assertSame(0.85, $agentReplyLanguageSettings->minimumWrittenProbabilityWithMargin);
        self::assertSame(1.0, $agentReplyLanguageSettings->minimumWrittenMarginOverSecondLanguage);
        self::assertSame(AgentReplyLanguageDecision::SOURCE_CONFIG, $this->resolveWritten('de', 0.88, ['de' => 0.89, 'lb' => 0.11], $agentReplyLanguageSettings)->source, 'a margin of 1.0 switches the rule off');

        Config::overrideSettingForTest(AgentReplyLanguageSettings::SETTING_MINIMUM_WRITTEN_PROBABILITY_WITH_MARGIN, 'high');
        Config::overrideSettingForTest(AgentReplyLanguageSettings::SETTING_MINIMUM_WRITTEN_MARGIN_OVER_SECOND_LANGUAGE, 1.5);
        $agentReplyLanguageSettings = AgentReplyLanguageSettings::current();
        self::assertSame(AgentReplyLanguageSettings::DEFAULT_MINIMUM_WRITTEN_PROBABILITY_WITH_MARGIN, $agentReplyLanguageSettings->minimumWrittenProbabilityWithMargin, 'no number: the default');
        self::assertSame(AgentReplyLanguageSettings::DEFAULT_MINIMUM_WRITTEN_MARGIN_OVER_SECOND_LANGUAGE, $agentReplyLanguageSettings->minimumWrittenMarginOverSecondLanguage, 'outside 0 … 1: the default');
    }

    public function testAMarginOfOneSwitchesTheRuleOffAlsoForAOneAnswerDistribution(): void
    {
        // {"de": 1.0} leads by exactly 1.0: the switch must still hold when the stated confidence is below the floor
        $switchedOff = AgentReplyLanguageSettings::forThresholds(0.8, 1.0);

        self::assertSame(AgentReplyLanguageDecision::SOURCE_CONFIG, $this->resolveWritten('de', 0.85, ['de' => 1.0], $switchedOff)->source);
        self::assertSame(AgentReplyLanguageDecision::SOURCE_WRITTEN, $this->resolveWritten('de', 0.85, ['de' => 1.0], AgentReplyLanguageSettings::current())->source);
    }

    public function testAnApplicationFileWithOneKeyKeepsThePackageValueOfTheOther(): void
    {
        $temporaryApplicationConfigDirectory = TemporaryApplicationConfigDirectory::create(['AI/replyLanguage' => ['minimumWrittenProbabilityWithMargin' => 0.85]]);
        try {
            $agentReplyLanguageSettings = AgentReplyLanguageSettings::current();
            self::assertSame(0.85, $agentReplyLanguageSettings->minimumWrittenProbabilityWithMargin, 'the application key is read');
            self::assertSame(
                AgentReplyLanguageSettings::DEFAULT_MINIMUM_WRITTEN_MARGIN_OVER_SECOND_LANGUAGE,
                $agentReplyLanguageSettings->minimumWrittenMarginOverSecondLanguage,
                'the key the application leaves out keeps the package value'
            );
        } finally {
            $temporaryApplicationConfigDirectory->remove();
        }
    }
}
