<?php

declare(strict_types=1);

namespace DDD\Tests\Agents\Domain\AI\Services\Conversations\ControlPanel;

use DDD\Domain\AI\Entities\Conversations\AIConversation;
use DDD\Domain\AI\Entities\Conversations\ControlPanel\AgentAIUsagePerBucket;
use DDD\Domain\AI\Entities\Conversations\ControlPanel\AgentBudgetMeter;
use DDD\Domain\AI\Entities\Conversations\ControlPanel\AgentBudgetMeters;
use DDD\Domain\AI\Entities\Conversations\ControlPanel\AgentControlPanelPeriodTotals;
use DDD\Domain\AI\Entities\Conversations\ControlPanel\AgentControlPanelRange;
use DDD\Domain\AI\Entities\Conversations\ControlPanel\AgentControlPanelStatistics;
use DDD\Domain\AI\Entities\Conversations\ControlPanel\AgentConversationPopulation;
use DDD\Domain\AI\Entities\Conversations\ControlPanel\AgentConversationStat;
use DDD\Domain\AI\Entities\Conversations\ControlPanel\AgentConversationStats;
use DDD\Domain\AI\Entities\Conversations\ControlPanel\AgentCostPerBucketByOrigin;
use DDD\Domain\AI\Entities\Conversations\ControlPanel\AgentToolResponseStat;
use DDD\Domain\AI\Entities\Conversations\ControlPanel\AgentToolResponseStats;
use DDD\Domain\AI\Entities\Conversations\Quality\AgentQualityPeriodFigures;
use DDD\Domain\AI\Entities\Conversations\TurnEvents\AIConversationTurnEvent;
use DDD\Domain\AI\Repo\DB\Conversations\Messages\DBAIConversationMessage;
use DDD\Domain\AI\Services\Conversations\AIConversationsService;
use DDD\Domain\AI\Services\Conversations\ControlPanel\AgentControlPanelStatisticsService;
use DDD\Infrastructure\Base\DateTime\Date;
use DDD\Infrastructure\Exceptions\BadRequestException;
use DDD\Infrastructure\Services\AuthService;
use DDD\Domain\Common\Entities\Accounts\Account;
use DDD\Tests\Agents\Support\IntegrationTestCase;
use PHPUnit\Framework\Attributes\DataProvider;

/**
 * The assembly of the control panel statistics from its reads
 * ({@see AgentControlPanelStatisticsService::buildStatistics()}) with every read scripted, and the pure parts beside
 * it: the range, the error rate (errored turns per turn, the rule of the quality figures), the totals of the range and
 * of the range before, the one population, the one cost source, the 95th percentile, the cost by origin, the budget
 * meters.
 */
class AgentControlPanelStatisticsAssemblyTest extends IntegrationTestCase
{
    public function testTheStatisticsCarryWhatEachReadAnswers(): void
    {
        $statisticsService = new ControlPanelStatisticsServiceWithScriptedReadsDouble();
        $statisticsService->scriptedDistinctAccountsByWindowStart = ['2026-11-22' => 4, '2026-10-30' => 9, '2026-11-01' => 8, '2026-10-04' => 5];
        $statisticsService->scriptedTopConversations = new AgentConversationStats();
        foreach ([71, 72] as $conversationId) {
            $agentConversationStat = $this->buildConversationStat($conversationId);
            $statisticsService->scriptedTopConversations->add($agentConversationStat);
        }
        $statisticsService->scriptedTitlesByConversationId = [71 => 'Yearly report draft'];
        $statisticsService->scriptedToolResponseStats = new AgentToolResponseStats();
        foreach (['listRecords', 'readRecord'] as $toolName) {
            $agentToolResponseStat = $this->buildToolResponseStat($toolName);
            $statisticsService->scriptedToolResponseStats->add($agentToolResponseStat);
        }
        $statisticsService->scriptedFailedCallCountsByToolName = ['listRecords' => 3];
        $statisticsService->scriptedResultCharsPercentileByToolName = ['listRecords' => 380];
        $statisticsService->scriptedScheduledRunCount = 5;
        // 9 failed rows, but only 6 of the 40 turns ended in an error: the rate counts turns, not rows
        $statisticsService->scriptedFailedMessageCount = 9;
        $statisticsService->scriptedTurnCountsByOutcomeByPeriodStart = ['2026-11-01' => [
            AIConversationTurnEvent::OUTCOME_ANSWERED => 31,
            AIConversationTurnEvent::OUTCOME_FAILED => 3,
            AIConversationTurnEvent::OUTCOME_GAVE_UP => 2,
            AIConversationTurnEvent::OUTCOME_EXPIRED => 1,
            AIConversationTurnEvent::OUTCOME_CANCELLED => 3,
        ]];
        $statisticsService->scriptedConversationCountsByPeriodStart = ['2026-11-01' => 20];
        $statisticsService->scriptedMessageCostByPeriodStart = ['2026-11-01' => 5.0];

        $statistics = $statisticsService->buildStatistics(
            AgentControlPanelRange::forDays('2026-11-01', '2026-11-28'),
            AgentControlPanelStatistics::GRANULARITY_WEEK,
            true,
            new AgentAIUsagePerBucket(),
            null,
            'messageCount'
        );

        self::assertSame('2026-11-01', $statistics->rangeFrom->format('Y-m-d'));
        self::assertSame('2026-11-28', $statistics->rangeTo->format('Y-m-d'));
        self::assertSame(AgentControlPanelStatistics::GRANULARITY_WEEK, $statistics->granularity);
        self::assertSame([true, true, false], $statisticsService->byWeekArgumentsRead, 'the range before is read as one sum, not per week');
        self::assertSame(4, $statistics->weeklyActiveAccounts, 'the 7 days that end with the range');
        self::assertSame(9, $statistics->monthlyActiveAccounts, 'the 30 days that end with the range');
        self::assertSame('messageCount', $statisticsService->topConversationsOrderingRead);
        self::assertSame(['Yearly report draft', null], array_map(static fn(AgentConversationStat $stat): ?string => $stat->title, $statistics->topConversations->getElements()));
        self::assertTrue($statistics->toolResponseDataAvailable);
        self::assertSame(
            ['listRecords' => 3, 'readRecord' => 0],
            array_column(array_map(static fn(AgentToolResponseStat $stat): array => [$stat->toolName, $stat->failedCallCount], $statistics->toolResponseStats->getElements()), 1, 0)
        );
        self::assertSame(
            ['listRecords' => 380, 'readRecord' => null],
            array_column(array_map(static fn(AgentToolResponseStat $stat): array => [$stat->toolName, $stat->p95ResultChars], $statistics->toolResponseStats->getElements()), 1, 0),
            'a tool the percentile read does not name keeps none'
        );
        self::assertSame(5, $statistics->scheduledRunCount);
        self::assertSame(9, $statistics->failedMessageCount);
        self::assertSame(40, $statistics->turnCount);
        self::assertSame(6, $statistics->erroredTurnCount, 'failed, given up and expired; a cancelled turn is no error');
        self::assertSame(0.15, $statistics->errorRate);
        self::assertSame(1, $statisticsService->messageCostByOriginReads, 'no cost by origin from the application: the message rows are read');
        self::assertNotNull($statistics->costInUSDPerBucketByOrigin);
        self::assertSame(AgentControlPanelStatistics::COST_SOURCE_MESSAGE_ROWS, $statistics->costSource, 'no usage from the application: the message rows of the population');
        self::assertSame(5.0, $statistics->aiUsagePerBucket->getTotalCostInUSD());
        self::assertSame([20, 8, 5.0, 0.25, 0.15, 5], [
            $statistics->totals->conversationCount,
            $statistics->totals->activeAccountCount,
            $statistics->totals->costInUSD,
            $statistics->totals->costPerConversationInUSD,
            $statistics->totals->errorRate,
            $statistics->totals->scheduledRunCount,
        ]);
        self::assertSame([], $statisticsService->degradedParts);
    }

    public function testAReaderWithoutOversightSeesNoTitleAccountOrSpaceOfAConversationItCannotRead(): void
    {
        $accountBefore = AuthService::instance()->getAccount();
        $readerAccount = new Account();
        $readerAccount->id = 2;
        AuthService::instance()->setAccount($readerAccount);
        try {
            $statisticsService = new ControlPanelStatisticsServiceWithScriptedReadsDouble();
            $statisticsService->scriptedIsReaderOfOtherAccountsConversationDetails = false;
            $statisticsService->scriptedTopConversations = new AgentConversationStats();
            foreach ([71 => 1, 72 => 2, 73 => 3] as $conversationId => $accountId) {
                $agentConversationStat = $this->buildConversationStat($conversationId);
                $agentConversationStat->accountId = $accountId;
                $agentConversationStat->agentSpaceId = 90 + $accountId;
                $statisticsService->scriptedTopConversations->add($agentConversationStat);
            }
            $statisticsService->scriptedTitlesByConversationId = [71 => 'Other account', 72 => 'Own', 73 => 'Shared space'];
            $statisticsService->scriptedReadableConversationIds = [72, 73];

            $readable = $this->buildTopConversationDetails($statisticsService);
            self::assertSame([71 => [null, null, null], 72 => ['Own', 2, 92], 73 => ['Shared space', 3, 93]], $readable, 'the figures stay, the details only where the reader can read');

            $statisticsService->scriptedReadableConversationIds = null;
            self::assertSame(
                [71 => [null, null, null], 72 => ['Own', 2, 92], 73 => [null, null, null]],
                $this->buildTopConversationDetails($statisticsService),
                'a failing rights read keeps only the reader\'s own details'
            );

            $statisticsService->scriptedIsReaderOfOtherAccountsConversationDetails = true;
            self::assertSame(['Other account', 1, 91], $this->buildTopConversationDetails($statisticsService)[71], 'the hook answers for a reader of all rows');
        } finally {
            AuthService::instance()->setAccount($accountBefore);
        }
    }

    /** @return array<int, array{0: ?string, 1: ?int, 2: ?int}> */
    protected function buildTopConversationDetails(ControlPanelStatisticsServiceWithScriptedReadsDouble $statisticsService): array
    {
        foreach ($statisticsService->scriptedTopConversations->getElements() as $agentConversationStat) {
            $agentConversationStat->accountId ??= $agentConversationStat->conversationId - 70;
            $agentConversationStat->agentSpaceId ??= 90 + $agentConversationStat->accountId;
        }
        $statistics = $statisticsService->buildStatistics(AgentControlPanelRange::forDays('2026-11-01', '2026-11-28'), AgentControlPanelStatistics::GRANULARITY_DAY, false, new AgentAIUsagePerBucket());
        $detailsByConversationId = [];
        foreach ($statistics->topConversations->getElements() as $agentConversationStat) {
            $detailsByConversationId[$agentConversationStat->conversationId] = [$agentConversationStat->title, $agentConversationStat->accountId, $agentConversationStat->agentSpaceId];
        }
        return $detailsByConversationId;
    }

    public function testThePreviousTotalsAreTheFiguresOfTheRangeOfEqualLengthRightBefore(): void
    {
        $statisticsService = new ControlPanelStatisticsServiceWithScriptedReadsDouble();
        $statisticsService->scriptedToolResponseStats = new AgentToolResponseStats();
        // the range 2026-11-22 … 2026-11-28 and the 7 days before it, 2026-11-15 … 2026-11-21
        $statisticsService->scriptedConversationCountsByPeriodStart = ['2026-11-22' => 12, '2026-11-15' => 8];
        $statisticsService->scriptedDistinctAccountsByWindowStart = ['2026-11-22' => 6, '2026-11-15' => 3, '2026-10-30' => 10];
        $statisticsService->scriptedScheduledRunCountsByPeriodStart = ['2026-11-22' => 4, '2026-11-15' => 1];
        $statisticsService->scriptedTurnCountsByOutcomeByPeriodStart = [
            '2026-11-22' => [AIConversationTurnEvent::OUTCOME_ANSWERED => 18, AIConversationTurnEvent::OUTCOME_FAILED => 2],
            '2026-11-15' => [AIConversationTurnEvent::OUTCOME_ANSWERED => 5, AIConversationTurnEvent::OUTCOME_EXPIRED => 5],
        ];
        $statisticsService->scriptedMessageCostByPeriodStart = ['2026-11-22' => 6.0, '2026-11-15' => 2.0];

        $statistics = $statisticsService->buildStatistics(
            AgentControlPanelRange::forDays('2026-11-22', '2026-11-28'),
            AgentControlPanelStatistics::GRANULARITY_DAY,
            false,
            new AgentAIUsagePerBucket()
        );

        self::assertSame(['2026-11-22', '2026-11-28'], [$statistics->totals->fromDay->format('Y-m-d'), $statistics->totals->toDay->format('Y-m-d')]);
        self::assertSame(['2026-11-15', '2026-11-21'], [$statistics->previousTotals->fromDay->format('Y-m-d'), $statistics->previousTotals->toDay->format('Y-m-d')]);
        self::assertSame([12, 6, 6.0, 0.5, 20, 2, 0.1, 4], $this->readTotals($statistics->totals));
        self::assertSame([8, 3, 2.0, 0.25, 10, 5, 0.5, 1], $this->readTotals($statistics->previousTotals));
        self::assertSame(
            [AgentControlPanelStatistics::COST_SOURCE_MESSAGE_ROWS, AgentControlPanelStatistics::COST_SOURCE_MESSAGE_ROWS],
            [$statistics->totals->costSource, $statistics->previousTotals->costSource],
            'both periods take their cost from the same source'
        );
        self::assertSame(2, $statisticsService->messageUsageReads);
    }

    public function testEveryReadOfTheStatisticsCountsTheSamePopulation(): void
    {
        $statisticsService = new ControlPanelStatisticsServiceWithScriptedReadsDouble();
        $statisticsService->scriptedToolResponseStats = new AgentToolResponseStats();
        $agentToolResponseStat = $this->buildToolResponseStat('listRecords');
        $statisticsService->scriptedToolResponseStats->add($agentToolResponseStat);

        $statistics = $statisticsService->buildStatistics(
            AgentControlPanelRange::forDays('2026-11-22', '2026-11-28'),
            AgentControlPanelStatistics::GRANULARITY_DAY,
            false,
            new AgentAIUsagePerBucket()
        );

        self::assertCount(1, $statisticsService->populationsResolved, 'the population is resolved once for the whole read');
        $population = $statisticsService->populationsResolved[0];
        self::assertSame(AIConversationsService::currentEnvironment(), $population->environment, 'the environment of the process by default');
        self::assertFalse($population->includesEvalRuns, 'evaluation runs are left out by default');
        self::assertSame([$population->environment, false], [$statistics->environment, $statistics->includesEvalRuns], 'the statistics say what they count');
        self::assertSame(
            ['2026-10-30..2026-11-28'],
            $statisticsService->scopeWindowsResolved,
            'one window from the earliest moment a statement covers (the 30 days of the monthly accounts, the range before) to the end of the range'
        );
        $readsWithoutTheScope = [];
        foreach ($statisticsService->scopesByRead as $read => $populationScope) {
            if ($populationScope === null || $populationScope->conversationIds !== [11, 12]) {
                $readsWithoutTheScope[] = $read;
            }
        }
        self::assertSame([], $readsWithoutTheScope);
        self::assertEqualsCanonicalizing(
            [
                'conversationCounts', 'activeAccountCounts', 'distinctActiveAccounts', 'topConversations', 'toolResponseStats', 'toolResultCharsPercentile',
                'failedCallCounts', 'scheduledRuns', 'failedMessages', 'turnCountsByOutcome', 'messageCostByOrigin', 'messageUsage',
            ],
            array_keys($statisticsService->scopesByRead)
        );
    }

    public function testAnotherPopulationIsHandedToTheScopeAndNamedOnTheStatistics(): void
    {
        $statisticsService = new ControlPanelStatisticsServiceWithScriptedReadsDouble();
        $statisticsService->scriptedToolResponseStats = new AgentToolResponseStats();

        $statistics = $statisticsService->buildStatistics(
            AgentControlPanelRange::forDays('2026-11-22', '2026-11-28'),
            AgentControlPanelStatistics::GRANULARITY_DAY,
            false,
            new AgentAIUsagePerBucket(),
            null,
            'totalCostInUSD',
            AgentConversationPopulation::of('staging', true)
        );

        self::assertSame(['staging', true], [$statistics->environment, $statistics->includesEvalRuns]);
        self::assertSame('staging', $statisticsService->populationsResolved[0]->environment);
    }

    public function testTheUsageLogOfTheApplicationIsTheOneSourceOfTheCost(): void
    {
        $statisticsService = new ControlPanelStatisticsServiceWithScriptedReadsDouble();
        $statisticsService->scriptedToolResponseStats = new AgentToolResponseStats();
        $statisticsService->scriptedConversationCountsByPeriodStart = ['2026-11-22' => 4, '2026-11-15' => 2];
        // the message rows would say something else: they are not read
        $statisticsService->scriptedMessageCostByPeriodStart = ['2026-11-22' => 99.0, '2026-11-15' => 99.0];
        $usageOfTheRange = AgentControlPanelStatisticsService::buildUsagePerBucketFromRows([
            ['bucket' => '2026-11-22', 'inputTokens' => 1000, 'outputTokens' => 100, 'costInUSD' => 1.5],
            ['bucket' => '2026-11-23', 'inputTokens' => 1000, 'outputTokens' => 100, 'costInUSD' => 0.5],
        ]);
        $usageOfTheRange->isFromUsageLog = true;
        $usageOfTheRange->dataAvailableFrom = Date::fromString('2026-11-20');
        $usageOfTheRangeBefore = AgentControlPanelStatisticsService::buildUsagePerBucketFromRows([
            ['bucket' => '2026-11-20', 'inputTokens' => 10, 'outputTokens' => 1, 'costInUSD' => 0.5],
        ]);
        $usageOfTheRangeBefore->isFromUsageLog = true;

        $statistics = $statisticsService->buildStatistics(
            AgentControlPanelRange::forDays('2026-11-22', '2026-11-28'),
            AgentControlPanelStatistics::GRANULARITY_DAY,
            false,
            $usageOfTheRange,
            null,
            'totalCostInUSD',
            null,
            $usageOfTheRangeBefore
        );

        self::assertSame($usageOfTheRange, $statistics->aiUsagePerBucket);
        self::assertSame(0, $statisticsService->messageUsageReads);
        self::assertSame(AgentControlPanelStatistics::COST_SOURCE_USAGE_LOG, $statistics->costSource);
        self::assertSame('2026-11-20', $statistics->costDataAvailableFrom?->format('Y-m-d'));
        self::assertSame([2.0, 0.5, AgentControlPanelStatistics::COST_SOURCE_USAGE_LOG], [$statistics->totals->costInUSD, $statistics->totals->costPerConversationInUSD, $statistics->totals->costSource]);
        self::assertSame([0.5, 0.25], [$statistics->previousTotals->costInUSD, $statistics->previousTotals->costPerConversationInUSD]);
    }

    public function testAUsageLogWithoutTheRangeBeforeLeavesThePreviousCostEmpty(): void
    {
        $statisticsService = new ControlPanelStatisticsServiceWithScriptedReadsDouble();
        $statisticsService->scriptedToolResponseStats = new AgentToolResponseStats();
        $usageOfTheRange = new AgentAIUsagePerBucket();
        $usageOfTheRange->isFromUsageLog = true;

        $statistics = $statisticsService->buildStatistics(AgentControlPanelRange::forDays('2026-11-22', '2026-11-28'), AgentControlPanelStatistics::GRANULARITY_DAY, false, $usageOfTheRange);

        self::assertSame(0.0, $statistics->totals->costInUSD, 'a usage log without a booking in the range: no cost, and no read of the message rows');
        self::assertNull($statistics->previousTotals->costInUSD);
        self::assertNull($statistics->previousTotals->costSource);
        self::assertSame(0, $statisticsService->messageUsageReads);
    }

    public function testTheCostByOriginOfTheApplicationReplacesTheReadOfTheMessageRows(): void
    {
        $statisticsService = new ControlPanelStatisticsServiceWithScriptedReadsDouble();
        $statisticsService->scriptedToolResponseStats = new AgentToolResponseStats();
        $costByOriginOfTheApplication = new AgentCostPerBucketByOrigin();

        $statistics = $statisticsService->buildStatistics(
            AgentControlPanelRange::forDays('2026-11-01', '2026-11-28'),
            AgentControlPanelStatistics::GRANULARITY_DAY,
            false,
            new AgentAIUsagePerBucket(),
            $costByOriginOfTheApplication
        );

        self::assertSame($costByOriginOfTheApplication, $statistics->costInUSDPerBucketByOrigin);
        self::assertSame(0, $statisticsService->messageCostByOriginReads);
        self::assertSame([false, false, false], $statisticsService->byWeekArgumentsRead);
    }

    public function testAFailedPartLeavesTheRestOfTheStatistics(): void
    {
        $statisticsService = new ControlPanelStatisticsServiceWithScriptedReadsDouble();
        // the tool statistics fail (no generated columns) and so do the counts of both periods
        $statisticsService->scriptedToolResponseStats = null;
        $statisticsService->doCountReadsFail = true;
        $statisticsService->scriptedDistinctAccountsByWindowStart = ['2026-11-22' => 2, '2026-10-30' => 3];

        $statistics = $statisticsService->buildStatistics(
            AgentControlPanelRange::forDays('2026-11-01', '2026-11-28'),
            'not a granularity',
            false,
            new AgentAIUsagePerBucket(),
            null,
            'not an ordering'
        );

        self::assertSame(AgentControlPanelStatistics::GRANULARITY_DAY, $statistics->granularity);
        self::assertSame(AgentControlPanelStatisticsService::TOP_CONVERSATIONS_ORDERINGS[0], $statisticsService->topConversationsOrderingRead);
        self::assertFalse($statistics->toolResponseDataAvailable);
        self::assertSame(0, $statistics->toolResponseStats->count());
        self::assertNull($statistics->scheduledRunCount);
        self::assertNull($statistics->errorRate);
        self::assertNull($statistics->totals->errorRate);
        self::assertNull($statistics->previousTotals->scheduledRunCount);
        self::assertSame(2, $statistics->weeklyActiveAccounts);
        self::assertSame(
            ['the tool response statistics', 'the scheduled runs of a period', 'the turns of a period', 'the scheduled runs of a period', 'the turns of a period'],
            $statisticsService->degradedParts
        );
    }

    public function testAnEngineWithoutThePercentileReadKeepsTheOtherToolFigures(): void
    {
        $statisticsService = new ControlPanelStatisticsServiceWithScriptedReadsDouble();
        $statisticsService->scriptedToolResponseStats = new AgentToolResponseStats();
        $agentToolResponseStat = $this->buildToolResponseStat('listRecords');
        $statisticsService->scriptedToolResponseStats->add($agentToolResponseStat);
        $statisticsService->doesThePercentileReadFail = true;

        $statistics = $statisticsService->buildStatistics(AgentControlPanelRange::forDays('2026-11-22', '2026-11-28'), AgentControlPanelStatistics::GRANULARITY_DAY, false, new AgentAIUsagePerBucket());

        self::assertTrue($statistics->toolResponseDataAvailable);
        self::assertSame(400, $statistics->toolResponseStats->getElements()[0]->maxResultChars);
        self::assertNull($statistics->toolResponseStats->getElements()[0]->p95ResultChars);
        self::assertSame(['the 95th percentile of the tool responses'], $statisticsService->degradedParts);
    }

    public function testAPeriodWithoutATurnGivesNoErrorRate(): void
    {
        $statisticsService = new ControlPanelStatisticsServiceWithScriptedReadsDouble();
        $statisticsService->scriptedToolResponseStats = new AgentToolResponseStats();
        $statisticsService->scriptedFailedMessageCount = 2;

        $statistics = $statisticsService->buildStatistics(AgentControlPanelRange::forDays(null, '2026-11-28'), AgentControlPanelStatistics::GRANULARITY_DAY, false, new AgentAIUsagePerBucket());

        self::assertNull($statistics->turnCount);
        self::assertNull($statistics->erroredTurnCount);
        self::assertNull($statistics->errorRate, 'failed rows without a turn give no rate');
        self::assertSame(2, $statistics->failedMessageCount);
    }

    /** @return array<string, array{0: int|null, 1: int|null, 2: float|null}> */
    public static function errorRates(): array
    {
        return [
            'errored turns per turn' => [3, 12, 0.25],
            'never above one' => [30, 12, 1.0],
            'no errored turn' => [0, 12, 0.0],
            'no turn' => [3, 0, null],
            'turns unknown' => [3, null, null],
            'errored turns unknown' => [null, 12, null],
        ];
    }

    #[DataProvider('errorRates')]
    public function testTheErrorRateIsErroredTurnsPerTurn(?int $erroredTurnCount, ?int $turnCount, ?float $expectedErrorRate): void
    {
        self::assertSame($expectedErrorRate, AgentControlPanelStatisticsService::calculateErrorRate($erroredTurnCount, $turnCount));
        self::assertSame($expectedErrorRate, AgentQualityPeriodFigures::calculateErrorRate($erroredTurnCount, $turnCount), 'the quality figures and the control panel share the rule');
    }

    /** @return array<string, array{0: array<string, int>, 1: int, 2: int, 3: float|null}> */
    public static function turnCountsByOutcome(): array
    {
        return [
            'failed, given up and expired are errors' => [
                [AIConversationTurnEvent::OUTCOME_ANSWERED => 6, AIConversationTurnEvent::OUTCOME_FAILED => 1, AIConversationTurnEvent::OUTCOME_GAVE_UP => 1, AIConversationTurnEvent::OUTCOME_EXPIRED => 2],
                10, 4, 0.4,
            ],
            'a cancelled turn counts as a turn and is no error' => [
                [AIConversationTurnEvent::OUTCOME_ANSWERED => 3, AIConversationTurnEvent::OUTCOME_CANCELLED => 1],
                4, 0, 0.0,
            ],
            'an outcome the rule does not name counts as a turn only' => [
                [AIConversationTurnEvent::OUTCOME_ANSWERED => 1, 'somethingNew' => 1],
                2, 0, 0.0,
            ],
            'no terminal record' => [[], 0, 0, null],
        ];
    }

    /** @param array<string, int> $turnCountsByOutcome */
    #[DataProvider('turnCountsByOutcome')]
    public function testTheQualityFiguresAndThePeriodTotalsCountTheSameErroredTurns(array $turnCountsByOutcome, int $expectedTurnCount, int $expectedErroredTurnCount, ?float $expectedErrorRate): void
    {
        $agentQualityPeriodFigures = new AgentQualityPeriodFigures();
        $agentQualityPeriodFigures->applyTurnCountsByOutcome($turnCountsByOutcome);
        self::assertSame([$expectedTurnCount, $expectedErroredTurnCount, $expectedErrorRate], [$agentQualityPeriodFigures->turnCount, $agentQualityPeriodFigures->erroredTurnCount, $agentQualityPeriodFigures->errorRate]);

        $agentControlPanelPeriodTotals = AgentControlPanelPeriodTotals::forRange(AgentControlPanelRange::forDays('2026-11-22', '2026-11-28'));
        $agentControlPanelPeriodTotals->applyTurnCountsByOutcome($turnCountsByOutcome);
        if ($expectedTurnCount === 0) {
            self::assertSame([null, null, null], [$agentControlPanelPeriodTotals->turnCount, $agentControlPanelPeriodTotals->erroredTurnCount, $agentControlPanelPeriodTotals->errorRate], 'a period without a turn has no rate to show');
            return;
        }
        self::assertSame([$expectedTurnCount, $expectedErroredTurnCount, $expectedErrorRate], [$agentControlPanelPeriodTotals->turnCount, $agentControlPanelPeriodTotals->erroredTurnCount, $agentControlPanelPeriodTotals->errorRate]);
    }

    public function testTheCostPerConversationNeedsACostAndAConversation(): void
    {
        $agentControlPanelPeriodTotals = AgentControlPanelPeriodTotals::forRange(AgentControlPanelRange::forDays('2026-11-22', '2026-11-28'));
        $agentControlPanelPeriodTotals->conversationCount = 0;
        $agentControlPanelPeriodTotals->applyCost(3.0, AgentControlPanelStatistics::COST_SOURCE_USAGE_LOG);
        self::assertSame([3.0, null], [$agentControlPanelPeriodTotals->costInUSD, $agentControlPanelPeriodTotals->costPerConversationInUSD]);

        $agentControlPanelPeriodTotals->conversationCount = 4;
        $agentControlPanelPeriodTotals->applyCost(3.0, AgentControlPanelStatistics::COST_SOURCE_USAGE_LOG);
        self::assertSame(0.75, $agentControlPanelPeriodTotals->costPerConversationInUSD);

        $agentControlPanelPeriodTotals->applyCost(null, AgentControlPanelStatistics::COST_SOURCE_USAGE_LOG);
        self::assertSame([null, null, null], [$agentControlPanelPeriodTotals->costInUSD, $agentControlPanelPeriodTotals->costPerConversationInUSD, $agentControlPanelPeriodTotals->costSource]);
    }

    /** @return array<string, array{0: int[], 1: int, 2: int|null}> */
    public static function nearestRankPercentiles(): array
    {
        return [
            'twenty values: rank 19' => [range(1, 20), 95, 19],
            'unsorted values are ranked ascending' => [[500, 10, 300, 20], 95, 500],
            'ten values: rank ceil(9.5) = 10' => [[10, 20, 30, 40, 50, 60, 70, 80, 90, 100], 95, 100],
            'a hundred values: rank 95' => [range(1, 100), 95, 95],
            'one value' => [[42], 95, 42],
            'the median by the same rule' => [[1, 2, 3, 4], 50, 2],
            'no value' => [[], 95, null],
        ];
    }

    /** @param int[] $values */
    #[DataProvider('nearestRankPercentiles')]
    public function testThe95thPercentileIsTheNearestRank(array $values, int $percentile, ?int $expectedValue): void
    {
        self::assertSame($expectedValue, DBAIConversationMessage::calculateNearestRankPercentile($values, $percentile));
    }

    public function testTheCostRowsAreSplitByTheWayAConversationStarted(): void
    {
        $costByOrigin = AgentControlPanelStatisticsService::buildCostPerBucketByOriginFromRows([
            ['bucket' => '2026-11-02 00:00:00', 'initiatorType' => null, 'hasSchedule' => 0, 'costInUSD' => '0.40'],
            ['bucket' => '2026-11-01', 'initiatorType' => null, 'hasSchedule' => '0', 'costInUSD' => 0.10],
            ['bucket' => '2026-11-01', 'initiatorType' => 'SOMETHING_ELSE', 'hasSchedule' => false, 'costInUSD' => 0.05],
            ['bucket' => '2026-11-01', 'initiatorType' => null, 'hasSchedule' => 1, 'costInUSD' => 1.25],
            ['bucket' => '2026-11-01', 'initiatorType' => AIConversation::INITIATOR_TYPE_SCHEDULE, 'hasSchedule' => 0, 'costInUSD' => 0.25],
            ['bucket' => '2026-11-01', 'initiatorType' => AIConversation::INITIATOR_TYPE_PHONE_CALL, 'hasSchedule' => 1, 'costInUSD' => 2.0],
        ]);

        self::assertTrue($costByOrigin->isFromMessageRows);
        self::assertSame(['2026-11-01' => 0.15, '2026-11-02' => 0.4], $this->readSequence($costByOrigin->chatCostInUSDPerBucket->getElements()));
        self::assertSame(['2026-11-01' => 1.5], $this->readSequence($costByOrigin->scheduledRunCostInUSDPerBucket->getElements()));
        self::assertSame(['2026-11-01' => 2.0], $this->readSequence($costByOrigin->voiceCostInUSDPerBucket->getElements()), 'a call counts as voice, also the call of a schedule');
    }

    public function testARangeWithoutDaysEndsTodayAndCoversTheDefaultDays(): void
    {
        $range = AgentControlPanelRange::forDays(null, null, 7);

        self::assertSame(date('Y-m-d'), $range->toDay->format('Y-m-d'));
        self::assertSame(6, (int)$range->fromDay->diff($range->toDay)->days);
        self::assertSame('00:00:00', $range->from->format('H:i:s'));
        self::assertSame('23:59:59', $range->to->format('H:i:s'));
    }

    public function testTheRangeBeforeARangeHasTheSameLengthAndEndsTheDayBefore(): void
    {
        $precedingRange = AgentControlPanelRange::forDays('2026-11-22', '2026-11-28')->buildPrecedingRange();

        self::assertSame('2026-11-15', $precedingRange->fromDay->format('Y-m-d'));
        self::assertSame('2026-11-21', $precedingRange->toDay->format('Y-m-d'));
        self::assertSame('2026-11-15 00:00:00', $precedingRange->from->format('Y-m-d H:i:s'));
        self::assertSame('2026-11-21 23:59:59', $precedingRange->to->format('Y-m-d H:i:s'));
    }

    /** @return array<string, array{0: string|null, 1: string|null}> */
    public static function refusedRanges(): array
    {
        return [
            'a first day after the last' => ['2026-11-28', '2026-11-01'],
            'a day that is none' => ['yesterday-ish', '2026-11-01'],
            'longer than a year' => ['2025-01-01', '2026-11-01'],
        ];
    }

    #[DataProvider('refusedRanges')]
    public function testARangeThatCannotBeReadIsRefused(?string $fromDay, ?string $toDay): void
    {
        $this->expectException(BadRequestException::class);
        AgentControlPanelRange::forDays($fromDay, $toDay);
    }

    public function testTheMetersOfTheApplicationCarryTheCapsOverThePackagesSpend(): void
    {
        $budgetMeters = new AgentBudgetMeters();
        $budgetMeters->addMeter(AgentBudgetMeter::forKind(AgentBudgetMeter::KIND_TOTAL, 12.5));
        $budgetMeters->addMeter(AgentBudgetMeter::forKind(AgentBudgetMeter::KIND_ACCOUNT, 4.0, null, 7, 'Account 7'));
        self::assertFalse($budgetMeters->hasCaps);

        $metersOfTheApplication = new AgentBudgetMeters();
        $metersOfTheApplication->addMeter(AgentBudgetMeter::forKind(AgentBudgetMeter::KIND_TOTAL, null, 100.0));
        $metersOfTheApplication->addMeter(AgentBudgetMeter::forKind(AgentBudgetMeter::KIND_ACCOUNT, 4.4, 20.0, 7));
        $metersOfTheApplication->addMeter(AgentBudgetMeter::forKind(AgentBudgetMeter::KIND_SCHEDULED_RUNS, 1.0, 5.0));
        $budgetMeters->mergeMetersOfTheApplication($metersOfTheApplication);

        self::assertTrue($budgetMeters->hasCaps);
        self::assertCount(3, $budgetMeters->getElements());
        [$totalMeter, $accountMeter, $scheduledRunsMeter] = $budgetMeters->getElements();
        self::assertSame([12.5, 100.0], [$totalMeter->spentInUSD, $totalMeter->capInUSD], 'the package spend stays where the application names none');
        self::assertSame([4.4, 20.0, 'Account 7'], [$accountMeter->spentInUSD, $accountMeter->capInUSD, $accountMeter->label], 'the spend the application names wins, the label stays');
        self::assertSame(AgentBudgetMeter::KIND_SCHEDULED_RUNS, $scheduledRunsMeter->kind);
    }

    public function testNoMeterOfTheApplicationLeavesThePackagesMetersWithoutCaps(): void
    {
        $budgetMeters = new AgentBudgetMeters();
        $budgetMeters->addMeter(AgentBudgetMeter::forKind(AgentBudgetMeter::KIND_TOTAL, 12.5));
        $budgetMeters->mergeMetersOfTheApplication(new AgentBudgetMeters());

        self::assertFalse($budgetMeters->hasCaps);
        self::assertCount(1, $budgetMeters->getElements());
        self::assertNull($budgetMeters->getElements()[0]->capInUSD);
    }

    /**
     * @param AgentControlPanelPeriodTotals $agentControlPanelPeriodTotals
     * @return array<int, int|float|null> conversations, active accounts, cost, cost per conversation, turns, errored turns, error rate, scheduled runs
     */
    protected function readTotals(AgentControlPanelPeriodTotals $agentControlPanelPeriodTotals): array
    {
        return [
            $agentControlPanelPeriodTotals->conversationCount,
            $agentControlPanelPeriodTotals->activeAccountCount,
            $agentControlPanelPeriodTotals->costInUSD,
            $agentControlPanelPeriodTotals->costPerConversationInUSD,
            $agentControlPanelPeriodTotals->turnCount,
            $agentControlPanelPeriodTotals->erroredTurnCount,
            $agentControlPanelPeriodTotals->errorRate,
            $agentControlPanelPeriodTotals->scheduledRunCount,
        ];
    }

    protected function buildConversationStat(int $conversationId): AgentConversationStat
    {
        $agentConversationStat = new AgentConversationStat();
        $agentConversationStat->conversationId = $conversationId;
        $agentConversationStat->accountId = 1;
        $agentConversationStat->messageCount = 10;
        $agentConversationStat->totalTokens = 1000;
        $agentConversationStat->totalCostInUSD = 0.5;
        return $agentConversationStat;
    }

    protected function buildToolResponseStat(string $toolName): AgentToolResponseStat
    {
        $agentToolResponseStat = new AgentToolResponseStat();
        $agentToolResponseStat->toolName = $toolName;
        $agentToolResponseStat->callCount = 10;
        $agentToolResponseStat->sumResultChars = 1000;
        $agentToolResponseStat->avgResultChars = 100;
        $agentToolResponseStat->maxResultChars = 400;
        return $agentToolResponseStat;
    }

    /**
     * @param array<int, \DDD\Domain\Common\Entities\Charts\DateValue> $dateValues
     * @return array<string, float|null> day => value
     */
    protected function readSequence(array $dateValues): array
    {
        $valuesByDay = [];
        foreach ($dateValues as $dateValue) {
            $valuesByDay[$dateValue->x->format('Y-m-d')] = $dateValue->y;
        }
        return $valuesByDay;
    }
}
