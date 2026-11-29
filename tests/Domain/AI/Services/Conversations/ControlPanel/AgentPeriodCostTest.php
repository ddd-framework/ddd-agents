<?php

declare(strict_types=1);

namespace DDD\Tests\Agents\Domain\AI\Services\Conversations\ControlPanel;

use DDD\Domain\AI\Entities\Conversations\ControlPanel\AgentAIUsagePerBucket;
use DDD\Domain\AI\Entities\Conversations\ControlPanel\AgentControlPanelRange;
use DDD\Domain\AI\Entities\Conversations\ControlPanel\AgentControlPanelStatistics;
use DDD\Domain\AI\Entities\Conversations\ControlPanel\AgentConversationPopulation;
use DDD\Domain\Common\Entities\Charts\DateValue;
use DDD\Infrastructure\Base\DateTime\Date;
use DDD\Infrastructure\Base\DateTime\DateTime;
use DDD\Tests\Agents\Support\IntegrationTestCase;

/**
 * The one cost figure of a period ({@see \DDD\Domain\AI\Services\Conversations\ControlPanel\AgentControlPanelStatisticsService::findPeriodCost()}):
 * the source rule, the covered-since day, and that the control-panel totals answer the same figure for the same window.
 */
class AgentPeriodCostTest extends IntegrationTestCase
{
    public function testTheUsageLogOfTheApplicationIsTheSourceWhenSupplied(): void
    {
        $statisticsService = new ControlPanelStatisticsServiceWithScriptedReadsDouble();
        $statisticsService->scriptedMessageCostByPeriodStart = ['2026-11-22' => 24.5];

        $periodCost = $statisticsService->findPeriodCost(
            DateTime::fromString('2026-11-22 00:00:00'),
            DateTime::fromString('2026-11-28 23:59:59'),
            AgentConversationPopulation::of('prod'),
            $this->buildUsageLog(6.13, '2026-11-25')
        );

        self::assertSame(6.13, $periodCost->costInUSD);
        self::assertSame(AgentControlPanelStatistics::COST_SOURCE_USAGE_LOG, $periodCost->costSource);
        self::assertSame('2026-11-25', $periodCost->costDataAvailableFrom?->format('Y-m-d'), 'the day the usage log starts');
        self::assertSame(0, $statisticsService->messageUsageReads, 'no message rows are read when the log answers');
    }

    public function testWithoutAUsageLogTheMessageRowsOfThePopulationAnswer(): void
    {
        $statisticsService = new ControlPanelStatisticsServiceWithScriptedReadsDouble();
        $statisticsService->scriptedMessageCostByPeriodStart = ['2026-11-22' => 24.541696];
        $statisticsService->scriptedEarliestConversationDate = Date::fromString('2026-09-01');

        $periodCost = $statisticsService->findPeriodCost(
            DateTime::fromString('2026-11-22 00:00:00'),
            DateTime::fromString('2026-11-28 23:59:59'),
            AgentConversationPopulation::of('staging'),
            new AgentAIUsagePerBucket()
        );

        self::assertSame(24.541696, $periodCost->costInUSD);
        self::assertSame(AgentControlPanelStatistics::COST_SOURCE_MESSAGE_ROWS, $periodCost->costSource);
        self::assertSame('2026-09-01', $periodCost->costDataAvailableFrom?->format('Y-m-d'));
        self::assertSame('staging', $statisticsService->populationsResolved[0]->environment, 'the rows of the given population');
        self::assertNotNull($statisticsService->scopesByRead['messageUsage'] ?? null);
    }

    public function testTheControlPanelTotalsAnswerThePeriodCostOfTheSameWindow(): void
    {
        foreach ([$this->buildUsageLog(6.13, '2026-11-25'), new AgentAIUsagePerBucket()] as $applicationUsage) {
            $statisticsService = new ControlPanelStatisticsServiceWithScriptedReadsDouble();
            $statisticsService->scriptedMessageCostByPeriodStart = ['2026-11-22' => 24.541696];
            $agentControlPanelRange = AgentControlPanelRange::forDays('2026-11-22', '2026-11-28');

            $statistics = $statisticsService->buildStatistics(
                $agentControlPanelRange,
                AgentControlPanelStatistics::GRANULARITY_DAY,
                false,
                $applicationUsage
            );
            $periodCost = $statisticsService->findPeriodCost($agentControlPanelRange->from, $agentControlPanelRange->to, null, $applicationUsage);

            self::assertSame($periodCost->costInUSD, $statistics->totals->costInUSD);
            self::assertSame($periodCost->costSource, $statistics->totals->costSource);
            self::assertSame($periodCost->costSource, $statistics->costSource);
            self::assertSame($periodCost->costDataAvailableFrom?->format('Y-m-d'), $statistics->costDataAvailableFrom?->format('Y-m-d'));
        }
    }

    protected function buildUsageLog(float $costInUSD, string $dataAvailableFrom): AgentAIUsagePerBucket
    {
        $agentAIUsagePerBucket = new AgentAIUsagePerBucket();
        $agentAIUsagePerBucket->isFromUsageLog = true;
        $agentAIUsagePerBucket->dataAvailableFrom = Date::fromString($dataAvailableFrom);
        $dateValue = new DateValue();
        $dateValue->x = Date::fromString('2026-11-26');
        $dateValue->y = $costInUSD;
        $agentAIUsagePerBucket->costInUSDPerBucket->add($dateValue);
        return $agentAIUsagePerBucket;
    }
}
