<?php

declare(strict_types=1);

namespace DDD\Domain\AI\Services\Conversations\ControlPanel;

use DDD\Domain\AI\Entities\Conversations\AIConversation;
use DDD\Domain\AI\Entities\Conversations\ControlPanel\AgentAIUsagePerBucket;
use DDD\Domain\AI\Entities\Conversations\ControlPanel\AgentControlPanelPeriodTotals;
use DDD\Domain\AI\Entities\Conversations\ControlPanel\AgentControlPanelRange;
use DDD\Domain\AI\Entities\Conversations\ControlPanel\AgentControlPanelStatistics;
use DDD\Domain\AI\Entities\Conversations\ControlPanel\AgentPeriodCost;
use DDD\Domain\AI\Entities\Conversations\ControlPanel\AgentConversationPopulation;
use DDD\Domain\AI\Entities\Conversations\ControlPanel\AgentConversationPopulationScope;
use DDD\Domain\AI\Entities\Conversations\ControlPanel\AgentConversationStats;
use DDD\Domain\AI\Entities\Conversations\ControlPanel\AgentCostPerBucketByOrigin;
use DDD\Domain\AI\Entities\Conversations\ControlPanel\AgentToolResponseSamples;
use DDD\Domain\AI\Entities\Conversations\ControlPanel\AgentToolResponseStats;
use DDD\Domain\AI\Entities\Conversations\Messages\AIConversationMessage;
use DDD\Domain\AI\Entities\Conversations\Metrics\AIConversationMetrics;
use DDD\Domain\AI\Entities\Conversations\Quality\AgentQualityPeriodFigures;
use DDD\Domain\AI\Repo\DB\Conversations\DBAIConversation;
use DDD\Domain\AI\Repo\DB\Conversations\DBAIConversationModel;
use DDD\Domain\AI\Repo\DB\Conversations\DBAIConversations;
use DDD\Domain\AI\Repo\DB\Conversations\Messages\DBAIConversationMessage;
use DDD\Domain\AI\Repo\DB\Conversations\Messages\DBAIConversationMessageModel;
use DDD\Domain\AI\Services\Conversations\AIConversationMessagesService;
use DDD\Domain\AI\Services\Conversations\AIConversationsService;
use DDD\Domain\AI\Services\Conversations\Quality\AgentQualityService;
use DDD\Domain\AI\Services\Conversations\Rights\AgentAccountRightsService;
use DDD\Domain\Base\Repo\DB\Doctrine\EntityManagerFactory;
use DDD\Domain\Common\Entities\Charts\DateValue;
use DDD\Domain\Common\Entities\Charts\DateValueSequence;
use DDD\Infrastructure\Base\DateTime\Date;
use DDD\Infrastructure\Base\DateTime\DateTime;
use DDD\Infrastructure\Exceptions\InternalErrorException;
use DDD\Infrastructure\Services\AuthService;
use DDD\Infrastructure\Services\DDDService;
use DDD\Infrastructure\Services\Service;
use Doctrine\DBAL\ArrayParameterType;
use Throwable;

/**
 * Assembles the statistics of the agent control panel ({@see AgentControlPanelStatistics}) for one range from the
 * finders of the conversation and message services, and adds what those finders do not hold: the runs of schedules,
 * the error rate, the cost apart by the way a conversation started, the titles of the costliest conversations, and
 * the totals of the range and of the range before it.
 *
 * WHOSE CONVERSATIONS. Every figure counts one population ({@see AgentConversationPopulation}): by default the
 * conversations of the environment of the process, evaluation runs left out. Its members are resolved once per read
 * ({@see AgentConversationPopulationService}) for the window that holds the range, the range before it and the
 * 30-day window of the monthly active accounts, and every statement is restricted to them.
 *
 * WHERE THE COST COMES FROM. One source for every cost figure of a read ({@see AgentControlPanelStatistics::$costSource}):
 * the application's usage log when the caller hands one in ({@see AgentAIUsagePerBucket::isSuppliedByTheApplication()}),
 * which books every call of the agent; else the message rows of the population (each model step plus what its tool
 * call booked while it ran), which miss the cost booked outside the rows. The costliest conversations are always
 * read from the message rows plus the overhead stored on the conversation: the usage log is not read per
 * conversation here.
 *
 * Every part that reads an optional column or table degrades on its own — it is logged and left empty — instead of
 * failing the whole panel. Who may see the statistics is the caller's check; what of another account's conversation the
 * top list shows is this service's ({@see isReaderOfOtherAccountsConversationDetails()}: title, account and space only
 * for a reader of all agent rows or of that conversation).
 */
class AgentControlPanelStatisticsService extends Service
{
    /** @var int Days of the rolling window of the weekly active accounts */
    public const int WEEKLY_ACTIVE_WINDOW_DAYS = 7;

    /** @var int Days of the rolling window of the monthly active accounts */
    public const int MONTHLY_ACTIVE_WINDOW_DAYS = 30;

    /** @var string The reader partition of the cache shared by every reader of other accounts' conversation details */
    public const string READER_PARTITION_ALL = 'all';

    /** @var string[] The orderings of the top conversations */
    public const array TOP_CONVERSATIONS_ORDERINGS = ['totalCostInUSD', 'totalTokens', 'messageCount'];

    /**
     * The statistics of one range.
     *
     * @param AgentControlPanelRange $agentControlPanelRange
     * @param string $granularity {@see AgentControlPanelStatistics::GRANULARITY_DAY} or {@see AgentControlPanelStatistics::GRANULARITY_WEEK}
     * @param bool $excludeTestUsers leave the application's test accounts out of the conversation and account counts
     *                               per bucket and of the conversation totals
     * @param AgentAIUsagePerBucket $aiUsagePerBucket the AI usage of the range from the application's usage log; one
     *                                                the application did not supply is filled from the message rows
     * @param AgentCostPerBucketByOrigin|null $costInUSDPerBucketByOrigin the application's cost by origin; null = the
     *                                                                    sums of the message rows are read
     * @param string $topConversationsOrderBy one of {@see self::TOP_CONVERSATIONS_ORDERINGS}
     * @param AgentConversationPopulation|null $agentConversationPopulation whose conversations count; null = the
     *                                                                      environment of the process without
     *                                                                      evaluation runs
     * @param AgentAIUsagePerBucket|null $aiUsagePerBucketOfPrecedingRange the application's AI usage of the range of
     *                                                                     equal length right before
     *                                                                     ({@see AgentControlPanelRange::buildPrecedingRange()}),
     *                                                                     for the cost of the previous totals
     * @return AgentControlPanelStatistics
     * @throws \Doctrine\DBAL\Exception
     */
    public function buildStatistics(
        AgentControlPanelRange $agentControlPanelRange,
        string $granularity,
        bool $excludeTestUsers,
        AgentAIUsagePerBucket $aiUsagePerBucket,
        ?AgentCostPerBucketByOrigin $costInUSDPerBucketByOrigin = null,
        string $topConversationsOrderBy = 'totalCostInUSD',
        ?AgentConversationPopulation $agentConversationPopulation = null,
        ?AgentAIUsagePerBucket $aiUsagePerBucketOfPrecedingRange = null
    ): AgentControlPanelStatistics {
        $byWeek = $granularity === AgentControlPanelStatistics::GRANULARITY_WEEK;
        $from = $agentControlPanelRange->from;
        $to = $agentControlPanelRange->to;
        if (!in_array($topConversationsOrderBy, static::TOP_CONVERSATIONS_ORDERINGS, true)) {
            $topConversationsOrderBy = static::TOP_CONVERSATIONS_ORDERINGS[0];
        }
        $agentConversationPopulation ??= AgentConversationPopulation::ofCurrentEnvironment();
        $precedingRange = $agentControlPanelRange->buildPrecedingRange();
        $weeklyWindowFrom = $agentControlPanelRange->getStartOfWindowEndingWithRange(static::WEEKLY_ACTIVE_WINDOW_DAYS);
        $monthlyWindowFrom = $agentControlPanelRange->getStartOfWindowEndingWithRange(static::MONTHLY_ACTIVE_WINDOW_DAYS);
        // one scope for every statement of the read: the window from the earliest moment any of them covers
        $populationScope = $this->resolvePopulationScope(
            $agentConversationPopulation,
            $precedingRange->from < $monthlyWindowFrom ? $precedingRange->from : $monthlyWindowFrom,
            $to
        );

        $agentControlPanelStatistics = new AgentControlPanelStatistics();
        $agentControlPanelStatistics->rangeFrom = $agentControlPanelRange->fromDay;
        $agentControlPanelStatistics->rangeTo = $agentControlPanelRange->toDay;
        $agentControlPanelStatistics->granularity = $byWeek ? AgentControlPanelStatistics::GRANULARITY_WEEK : AgentControlPanelStatistics::GRANULARITY_DAY;
        $agentControlPanelStatistics->environment = $agentConversationPopulation->environment;
        $agentControlPanelStatistics->includesEvalRuns = $agentConversationPopulation->includesEvalRuns;
        $agentControlPanelStatistics->conversationsPerBucket = $this->findConversationCountsPerBucket($from, $to, $byWeek, $excludeTestUsers, $populationScope);
        $agentControlPanelStatistics->activeAccountsPerBucket = $this->findActiveAccountCountsPerBucket($from, $to, $byWeek, $excludeTestUsers, $populationScope);
        $agentControlPanelStatistics->weeklyActiveAccounts = $this->countDistinctActiveAccounts($weeklyWindowFrom, $to, $populationScope);
        $agentControlPanelStatistics->monthlyActiveAccounts = $this->countDistinctActiveAccounts($monthlyWindowFrom, $to, $populationScope);

        $topConversations = $this->findTopConversationStats($from, $to, $topConversationsOrderBy, $populationScope);
        try {
            $this->applyTitlesToConversationStats($topConversations);
        } catch (Throwable $titlesError) {
            $this->logDegradedPart('the titles of the top conversations', $titlesError);
        }
        $this->omitConversationDetailsTheReaderMayNotSee($topConversations);
        $agentControlPanelStatistics->topConversations = $topConversations;

        // The tool-size columns are generated columns an application applies with its DDL; without them the
        // aggregation throws and the panel shows the tool section as unavailable.
        try {
            $agentControlPanelStatistics->toolResponseStats = $this->findToolResponseStats($from, $to, $populationScope);
            $agentControlPanelStatistics->toolResponseDataAvailable = true;
            $this->applyFailedCallCountsToToolResponseStats($agentControlPanelStatistics->toolResponseStats, $from, $to, $populationScope);
        } catch (Throwable $toolResponseStatsError) {
            $this->logDegradedPart('the tool response statistics', $toolResponseStatsError);
            $agentControlPanelStatistics->toolResponseStats = new AgentToolResponseStats();
            $agentControlPanelStatistics->toolResponseDataAvailable = false;
        }
        try {
            $this->applyResultCharsPercentileToToolResponseStats($agentControlPanelStatistics->toolResponseStats, $from, $to, $populationScope);
        } catch (Throwable $percentileError) {
            // an engine without window functions: the rows keep their other figures
            $this->logDegradedPart('the 95th percentile of the tool responses', $percentileError);
        }

        $totals = AgentControlPanelPeriodTotals::forRange($agentControlPanelRange);
        $totals->conversationCount = static::sumOfSequence($agentControlPanelStatistics->conversationsPerBucket);
        $totals->weeklyActiveAccounts = $agentControlPanelStatistics->weeklyActiveAccounts;
        $totals->monthlyActiveAccounts = $agentControlPanelStatistics->monthlyActiveAccounts;
        $this->applyCountsToPeriodTotals($totals, $agentControlPanelRange, $populationScope);
        $agentControlPanelStatistics->scheduledRunCount = $totals->scheduledRunCount;
        $agentControlPanelStatistics->turnCount = $totals->turnCount;
        $agentControlPanelStatistics->erroredTurnCount = $totals->erroredTurnCount;
        $agentControlPanelStatistics->errorRate = $totals->errorRate;
        try {
            $agentControlPanelStatistics->failedMessageCount = $this->countFailedMessages($from, $to, $populationScope);
        } catch (Throwable $failedMessagesError) {
            $this->logDegradedPart('the failed message rows', $failedMessagesError);
        }

        $previousTotals = AgentControlPanelPeriodTotals::forRange($precedingRange);
        try {
            $previousTotals->conversationCount = static::sumOfSequence(
                $this->findConversationCountsPerBucket($precedingRange->from, $precedingRange->to, false, $excludeTestUsers, $populationScope)
            );
        } catch (Throwable $previousConversationsError) {
            $this->logDegradedPart('the conversations of the range before', $previousConversationsError);
        }
        $this->applyCountsToPeriodTotals($previousTotals, $precedingRange, $populationScope);

        // the cost: one source for the range, its buckets and the range before
        $isUsageOfTheApplication = $aiUsagePerBucket->isSuppliedByTheApplication();
        if ($costInUSDPerBucketByOrigin === null) {
            try {
                $costInUSDPerBucketByOrigin = $this->findMessageCostPerBucketByOrigin($from, $to, $byWeek, $populationScope);
            } catch (Throwable $costByOriginError) {
                $this->logDegradedPart('the cost by origin', $costByOriginError);
            }
        }
        $agentControlPanelStatistics->costInUSDPerBucketByOrigin = $costInUSDPerBucketByOrigin;
        // the totals take the one cost figure of a period (findPeriodCost(), also read by the conversations metrics)
        $messageUsagePerBucket = null;
        if (!$isUsageOfTheApplication) {
            try {
                // the buckets of the charts from the same rows as the totals; their sum is the cost of the range
                $messageUsagePerBucket = $this->findMessageUsagePerBucket($from, $to, $byWeek, $populationScope);
                $aiUsagePerBucket = $messageUsagePerBucket;
            } catch (Throwable $messageUsageError) {
                $this->logDegradedPart('the usage of the message rows', $messageUsageError);
            }
        }
        $periodCost = $isUsageOfTheApplication || $messageUsagePerBucket !== null
            ? $this->buildPeriodCost($isUsageOfTheApplication, $aiUsagePerBucket, $from, $to, $populationScope, $messageUsagePerBucket)
            : AgentPeriodCost::of(null, null, null);
        $previousPeriodCost = $periodCost->costSource === null
            ? AgentPeriodCost::of(null, null, null)
            : $this->buildPeriodCost($isUsageOfTheApplication, $aiUsagePerBucketOfPrecedingRange, $precedingRange->from, $precedingRange->to, $populationScope);
        $agentControlPanelStatistics->costSource = $periodCost->costSource;
        $agentControlPanelStatistics->costDataAvailableFrom = $periodCost->costDataAvailableFrom;
        $totals->applyCost($periodCost->costInUSD, $periodCost->costSource);
        $previousTotals->applyCost($previousPeriodCost->costInUSD, $previousPeriodCost->costSource);
        $agentControlPanelStatistics->aiUsagePerBucket = $aiUsagePerBucket;
        $agentControlPanelStatistics->totals = $totals;
        $agentControlPanelStatistics->previousTotals = $previousTotals;
        return $agentControlPanelStatistics;
    }

    /**
     * The largest responses of one tool in a range ({@see AIConversationMessagesService::findLargestToolResponseSamples()}).
     *
     * @param string $toolName
     * @param AgentControlPanelRange $agentControlPanelRange
     * @param int $limit
     * @return AgentToolResponseSamples
     * @throws \Doctrine\DBAL\Exception
     */
    public function findLargestToolResponseSamples(string $toolName, AgentControlPanelRange $agentControlPanelRange, int $limit = 20): AgentToolResponseSamples
    {
        return $this->getMessagesService()->findLargestToolResponseSamples($toolName, $agentControlPanelRange->from, $agentControlPanelRange->to, max(1, min(100, $limit)));
    }

    /**
     * The share of the turns that ended in an error: the rule of the quality figures
     * ({@see AgentQualityPeriodFigures::calculateErrorRate()}), so the control panel and the quality view answer the
     * same for one period.
     *
     * @param int|null $erroredTurnCount turns that ended failed, given up or expired
     * @param int|null $turnCount turns that ended, the errored ones included
     * @return float|null 0–1; null without a turn
     */
    public static function calculateErrorRate(?int $erroredTurnCount, ?int $turnCount): ?float
    {
        return AgentQualityPeriodFigures::calculateErrorRate($erroredTurnCount, $turnCount);
    }

    /**
     * The sum of the values of a sequence, as a whole number.
     *
     * @param DateValueSequence $dateValueSequence
     * @return int
     */
    public static function sumOfSequence(DateValueSequence $dateValueSequence): int
    {
        $sum = 0.0;
        foreach ($dateValueSequence->getElements() as $dateValue) {
            $sum += (float)($dateValue->y ?? 0);
        }
        return (int)round($sum);
    }

    /**
     * Sets the counted figures of one period on its totals: the active accounts, the runs of schedules and the turn
     * figures. A figure whose read fails stays null and is logged.
     *
     * @param AgentControlPanelPeriodTotals $agentControlPanelPeriodTotals
     * @param AgentControlPanelRange $agentControlPanelRange the period
     * @param AgentConversationPopulationScope $populationScope
     * @return void
     */
    protected function applyCountsToPeriodTotals(
        AgentControlPanelPeriodTotals $agentControlPanelPeriodTotals,
        AgentControlPanelRange $agentControlPanelRange,
        AgentConversationPopulationScope $populationScope
    ): void {
        try {
            $agentControlPanelPeriodTotals->activeAccountCount = $this->countDistinctActiveAccounts($agentControlPanelRange->from, $agentControlPanelRange->to, $populationScope);
        } catch (Throwable $activeAccountsError) {
            $this->logDegradedPart('the active accounts of a period', $activeAccountsError);
        }
        try {
            $agentControlPanelPeriodTotals->scheduledRunCount = $this->countScheduledRuns($agentControlPanelRange->from, $agentControlPanelRange->to, $populationScope);
        } catch (Throwable $scheduledRunsError) {
            $this->logDegradedPart('the scheduled runs of a period', $scheduledRunsError);
        }
        try {
            $agentControlPanelPeriodTotals->applyTurnCountsByOutcome($this->findTurnCountsByOutcome($agentControlPanelRange, $populationScope));
        } catch (Throwable $turnCountsError) {
            $this->logDegradedPart('the turns of a period', $turnCountsError);
        }
    }

    /**
     * The way a conversation started, of the three the cost is shown apart for.
     *
     * @param string|null $initiatorType the conversation's initiator type
     * @param bool $hasSchedule whether the conversation belongs to a schedule
     * @return string a metric name of {@see AgentCostPerBucketByOrigin}
     */
    public static function resolveCostOrigin(?string $initiatorType, bool $hasSchedule): string
    {
        if ($initiatorType === AIConversation::INITIATOR_TYPE_PHONE_CALL) {
            return AgentCostPerBucketByOrigin::METRIC_VOICE_COST_IN_USD;
        }
        if ($hasSchedule || $initiatorType === AIConversation::INITIATOR_TYPE_SCHEDULE) {
            return AgentCostPerBucketByOrigin::METRIC_SCHEDULED_RUN_COST_IN_USD;
        }
        return AgentCostPerBucketByOrigin::METRIC_CHAT_COST_IN_USD;
    }

    /**
     * The cost by origin from rows of bucket, initiator type, schedule flag and cost.
     *
     * @param array<int, array<string, mixed>> $costRows rows with `bucket`, `initiatorType`, `hasSchedule`, `costInUSD`
     * @return AgentCostPerBucketByOrigin
     */
    public static function buildCostPerBucketByOriginFromRows(array $costRows): AgentCostPerBucketByOrigin
    {
        $costInUSDByOriginAndBucket = [];
        foreach ($costRows as $costRow) {
            $origin = static::resolveCostOrigin(
                isset($costRow['initiatorType']) ? (string)$costRow['initiatorType'] : null,
                filter_var($costRow['hasSchedule'] ?? false, FILTER_VALIDATE_BOOLEAN)
            );
            $bucket = substr((string)$costRow['bucket'], 0, 10);
            $costInUSDByOriginAndBucket[$origin][$bucket] = ($costInUSDByOriginAndBucket[$origin][$bucket] ?? 0.0) + (float)$costRow['costInUSD'];
        }
        $agentCostPerBucketByOrigin = new AgentCostPerBucketByOrigin();
        $agentCostPerBucketByOrigin->isFromMessageRows = true;
        $sequencesByOrigin = [
            AgentCostPerBucketByOrigin::METRIC_CHAT_COST_IN_USD => $agentCostPerBucketByOrigin->chatCostInUSDPerBucket,
            AgentCostPerBucketByOrigin::METRIC_SCHEDULED_RUN_COST_IN_USD => $agentCostPerBucketByOrigin->scheduledRunCostInUSDPerBucket,
            AgentCostPerBucketByOrigin::METRIC_VOICE_COST_IN_USD => $agentCostPerBucketByOrigin->voiceCostInUSDPerBucket,
        ];
        foreach ($sequencesByOrigin as $origin => $dateValueSequence) {
            $costInUSDByBucket = $costInUSDByOriginAndBucket[$origin] ?? [];
            ksort($costInUSDByBucket);
            foreach ($costInUSDByBucket as $bucket => $costInUSD) {
                $dateValue = new DateValue();
                $dateValue->x = Date::fromString($bucket);
                $dateValue->y = round($costInUSD, 6);
                $dateValueSequence->add($dateValue);
            }
        }
        return $agentCostPerBucketByOrigin;
    }

    /**
     * @param DateTime $from
     * @param DateTime $to
     * @param bool $byWeek
     * @param bool $excludeTestUsers
     * @return DateValueSequence
     * @throws \Doctrine\DBAL\Exception
     */
    protected function findConversationCountsPerBucket(DateTime $from, DateTime $to, bool $byWeek, bool $excludeTestUsers, ?AgentConversationPopulationScope $populationScope = null): DateValueSequence
    {
        return $this->getConversationsService()->findConversationCountsPerBucket($from, $to, $byWeek, null, $excludeTestUsers, $populationScope);
    }

    /**
     * @param DateTime $from
     * @param DateTime $to
     * @param bool $byWeek
     * @param bool $excludeTestUsers
     * @return DateValueSequence
     * @throws \Doctrine\DBAL\Exception
     */
    protected function findActiveAccountCountsPerBucket(DateTime $from, DateTime $to, bool $byWeek, bool $excludeTestUsers, ?AgentConversationPopulationScope $populationScope = null): DateValueSequence
    {
        return $this->getConversationsService()->findActiveAccountCountsPerBucket($from, $to, $byWeek, null, $excludeTestUsers, $populationScope);
    }

    /**
     * @param DateTime $from
     * @param DateTime $to
     * @return int
     * @throws \Doctrine\DBAL\Exception
     */
    protected function countDistinctActiveAccounts(DateTime $from, DateTime $to, ?AgentConversationPopulationScope $populationScope = null): int
    {
        return $this->getConversationsService()->countDistinctActiveAccounts($from, $to, $populationScope);
    }

    /**
     * @param DateTime $from
     * @param DateTime $to
     * @param string $orderBy
     * @return AgentConversationStats
     * @throws \Doctrine\DBAL\Exception
     */
    protected function findTopConversationStats(DateTime $from, DateTime $to, string $orderBy, ?AgentConversationPopulationScope $populationScope = null): AgentConversationStats
    {
        return $this->getConversationsService()->findTopConversationStats($from, $to, $orderBy, 50, $populationScope);
    }

    /**
     * @param DateTime $from
     * @param DateTime $to
     * @return AgentToolResponseStats
     * @throws \Doctrine\DBAL\Exception
     */
    protected function findToolResponseStats(DateTime $from, DateTime $to, ?AgentConversationPopulationScope $populationScope = null): AgentToolResponseStats
    {
        return $this->getMessagesService()->findToolResponseStats($from, $to, $populationScope);
    }

    /**
     * Sets on each tool row the 95th percentile of its result length in the range (nearest rank, exact), in one read.
     *
     * @param AgentToolResponseStats $agentToolResponseStats
     * @param DateTime $from
     * @param DateTime $to
     * @param AgentConversationPopulationScope|null $populationScope
     * @return void
     * @throws \Doctrine\DBAL\Exception
     */
    protected function applyResultCharsPercentileToToolResponseStats(
        AgentToolResponseStats $agentToolResponseStats,
        DateTime $from,
        DateTime $to,
        ?AgentConversationPopulationScope $populationScope = null
    ): void {
        if ($agentToolResponseStats->count() === 0) {
            return;
        }
        $p95ResultCharsByToolName = $this->findToolResultCharsPercentileByToolName($from, $to, $populationScope);
        foreach ($agentToolResponseStats->getElements() as $agentToolResponseStat) {
            $agentToolResponseStat->p95ResultChars = $p95ResultCharsByToolName[$agentToolResponseStat->toolName] ?? null;
        }
    }

    /**
     * The 95th percentile of the result length per tool in a range of days.
     *
     * @param DateTime $from
     * @param DateTime $to
     * @param AgentConversationPopulationScope|null $populationScope
     * @return array<string, int> tool name => characters
     * @throws \Doctrine\DBAL\Exception
     */
    protected function findToolResultCharsPercentileByToolName(DateTime $from, DateTime $to, ?AgentConversationPopulationScope $populationScope = null): array
    {
        return $this->getMessagesService()->findToolResultCharsPercentileByToolName($from, $to, 95, $populationScope);
    }

    /**
     * Sets on each tool row how many of its calls in the range failed, in one read; a tool without a failed call
     * gets 0.
     *
     * @param AgentToolResponseStats $agentToolResponseStats
     * @param DateTime $from
     * @param DateTime $to
     * @param AgentConversationPopulationScope|null $populationScope
     * @return void
     * @throws \Doctrine\DBAL\Exception
     */
    protected function applyFailedCallCountsToToolResponseStats(
        AgentToolResponseStats $agentToolResponseStats,
        DateTime $from,
        DateTime $to,
        ?AgentConversationPopulationScope $populationScope = null
    ): void {
        if ($agentToolResponseStats->count() === 0) {
            return;
        }
        $failedCallCountsByToolName = $this->findFailedCallCountsByToolName($from, $to, $populationScope);
        foreach ($agentToolResponseStats->getElements() as $agentToolResponseStat) {
            $agentToolResponseStat->failedCallCount = $failedCallCountsByToolName[$agentToolResponseStat->toolName] ?? 0;
        }
    }

    /**
     * The calls per tool whose stored status is failed, in a range of days.
     *
     * @param DateTime $from
     * @param DateTime $to
     * @param AgentConversationPopulationScope|null $populationScope only the calls of these conversations; null = every call
     * @return array<string, int> tool name => failed calls
     * @throws \Doctrine\DBAL\Exception
     */
    protected function findFailedCallCountsByToolName(DateTime $from, DateTime $to, ?AgentConversationPopulationScope $populationScope = null): array
    {
        $failedCallRows = EntityManagerFactory::getInstance()->getConnection()->fetchAllAssociative(
            'SELECT `virtualToolName` AS `toolName`, COUNT(*) AS `failedCallCount`'
            . ' FROM `' . DBAIConversationMessageModel::getTableName() . '`'
            . ' WHERE `virtualCreatedDate` >= :fromDay AND `virtualCreatedDate` <= :toDay AND `virtualToolName` IS NOT NULL'
            . ' AND ' . EntityManagerFactory::getDialect()->jsonFieldText('`toolCall`', 'status') . ' = :failedToolStatus'
            . static::buildMembershipSql($populationScope, '`aiConversationId`')
            . ' GROUP BY `virtualToolName`',
            ['fromDay' => $from->format('Y-m-d'), 'toDay' => $to->format('Y-m-d'), 'failedToolStatus' => AIConversationMetrics::TOOL_STATUS_FAILED]
            + ($populationScope?->getSqlParameters() ?? [])
        );
        $failedCallCountsByToolName = [];
        foreach ($failedCallRows as $failedCallRow) {
            $failedCallCountsByToolName[(string)$failedCallRow['toolName']] = (int)$failedCallRow['failedCallCount'];
        }
        return $failedCallCountsByToolName;
    }

    /**
     * Sets the stored title on each of the given conversation rows, in one read.
     *
     * @param AgentConversationStats $agentConversationStats
     * @return void
     * @throws \Doctrine\DBAL\Exception
     */
    protected function applyTitlesToConversationStats(AgentConversationStats $agentConversationStats): void
    {
        $conversationIds = [];
        foreach ($agentConversationStats->getElements() as $agentConversationStat) {
            $conversationIds[] = $agentConversationStat->conversationId;
        }
        $titlesByConversationId = $this->findTitlesByConversationId($conversationIds);
        foreach ($agentConversationStats->getElements() as $agentConversationStat) {
            $agentConversationStat->title = $titlesByConversationId[$agentConversationStat->conversationId] ?? null;
        }
    }

    /**
     * Whether the reader of the statistics (the authenticated account) sees the title, account and space of every
     * conversation of the top list, also other accounts' ones. Default: a reader of all agent rows
     * ({@see AgentAccountRightsService::isAuthenticatedAccountReaderOfAllAgentRows()}). Otherwise those details are
     * left out of every conversation the reader cannot read under the conversation read rights
     * ({@see findConversationIdsReadableByReader()}); its figures (cost, tokens, messages) stay.
     *
     * Override point. A host whose `isAccountReaderOfAllAgentRows()` is wide (true for every agent user) must override
     * this hook with its oversight right, otherwise every agent user sees other accounts' titles again.
     */
    protected function isReaderOfOtherAccountsConversationDetails(): bool
    {
        /** @var AgentAccountRightsService $agentAccountRightsService */
        $agentAccountRightsService = DDDService::instance()->getService(AgentAccountRightsService::class);
        return $agentAccountRightsService->isAuthenticatedAccountReaderOfAllAgentRows();
    }

    /**
     * The part of a cache key of the statistics that separates readers who see different details: `all` for a reader
     * of other accounts' conversation details ({@see isReaderOfOtherAccountsConversationDetails()}: one shared entry),
     * else `account:<id>` of the authenticated account (`account:none` without one). Override point together with the
     * hook.
     */
    public function buildReaderPartitionKey(): string
    {
        if ($this->isReaderOfOtherAccountsConversationDetails()) {
            return static::READER_PARTITION_ALL;
        }
        $authAccountId = AuthService::instance()->getAccount()?->id;
        return 'account:' . ($authAccountId !== null ? (string)$authAccountId : 'none');
    }

    /**
     * Leaves the title, the account and the space out of every top conversation the reader may not see in detail
     * ({@see isReaderOfOtherAccountsConversationDetails()}): kept for the conversations the reader can read under the
     * conversation read rights, left out of all others. Fails closed: when the rights read fails, only the reader's
     * own conversations keep their details.
     */
    protected function omitConversationDetailsTheReaderMayNotSee(AgentConversationStats $agentConversationStats): void
    {
        if ($agentConversationStats->count() === 0 || $this->isReaderOfOtherAccountsConversationDetails()) {
            return;
        }
        $conversationIds = [];
        foreach ($agentConversationStats->getElements() as $agentConversationStat) {
            $conversationIds[] = $agentConversationStat->conversationId;
        }
        $authAccountId = AuthService::instance()->getAccount()?->id;
        try {
            $readableConversationIds = array_flip($this->findConversationIdsReadableByReader($conversationIds));
        } catch (Throwable $rightsError) {
            $this->logDegradedPart('the read rights of the top conversations (only the reader\'s own keep their details)', $rightsError);
            $readableConversationIds = [];
        }
        foreach ($agentConversationStats->getElements() as $agentConversationStat) {
            $isOwnConversation = $authAccountId !== null && $agentConversationStat->accountId === (int)$authAccountId;
            if ($isOwnConversation || isset($readableConversationIds[$agentConversationStat->conversationId])) {
                continue;
            }
            $agentConversationStat->title = null;
            $agentConversationStat->accountId = null;
            $agentConversationStat->agentSpaceId = null;
        }
    }

    /**
     * The ids among `$conversationIds` the reader can read: one id query through the conversation repository with its
     * read rights ({@see \DDD\Domain\AI\Repo\DB\Conversations\DBAIConversation::applyReadRightsQuery()}, the host's
     * repository when it has one). Override point.
     *
     * @param int[] $conversationIds
     * @return int[]
     */
    protected function findConversationIdsReadableByReader(array $conversationIds): array
    {
        $conversationIds = array_values(array_unique(array_filter(array_map('intval', $conversationIds))));
        if ($conversationIds === []) {
            return [];
        }
        $conversationRepo = AIConversation::getRepoClassInstance();
        if (!$conversationRepo instanceof DBAIConversation) {
            return [];
        }
        $queryBuilder = $conversationRepo::createQueryBuilder(true);
        $baseModelAlias = $conversationRepo::getBaseModelAlias();
        $queryBuilder->select("{$baseModelAlias}.id")
            ->andWhere("{$baseModelAlias}.id IN (:readableConversationIds)")
            ->setParameter('readableConversationIds', $conversationIds);
        $conversationRepo::applyReadRightsQuery($queryBuilder);
        return array_map('intval', $queryBuilder->getQuery()->getSingleColumnResult());
    }

    /**
     * The stored titles of conversations.
     *
     * @param int[] $conversationIds
     * @return array<int, string> conversation id => title; a conversation without a title is missing
     * @throws \Doctrine\DBAL\Exception
     */
    protected function findTitlesByConversationId(array $conversationIds): array
    {
        $conversationIds = array_values(array_unique(array_filter(array_map('intval', $conversationIds))));
        if ($conversationIds === []) {
            return [];
        }
        $titleRows = EntityManagerFactory::getInstance()->getConnection()->fetchAllAssociative(
            'SELECT `id`, ' . EntityManagerFactory::getDialect()->jsonFieldText('`summary`', 'title') . ' AS `title`'
            // the title of a private conversation is not shown
            . ' FROM `' . DBAIConversationModel::getTableName() . '` `privateCheckedConversation` WHERE `id` IN (:conversationIds)'
            . ' AND NOT (' . DBAIConversations::buildIsContentPrivatePredicate('privateCheckedConversation') . ')',
            ['conversationIds' => $conversationIds],
            ['conversationIds' => ArrayParameterType::INTEGER]
        );
        $titlesByConversationId = [];
        foreach ($titleRows as $titleRow) {
            $title = trim((string)($titleRow['title'] ?? ''));
            if ($title !== '') {
                $titlesByConversationId[(int)$titleRow['id']] = $title;
            }
        }
        return $titlesByConversationId;
    }

    /**
     * Root conversations of schedules started in the range.
     *
     * @param DateTime $from
     * @param DateTime $to
     * @param AgentConversationPopulationScope|null $populationScope only these conversations; null = every conversation
     * @return int
     * @throws \Doctrine\DBAL\Exception
     */
    protected function countScheduledRuns(DateTime $from, DateTime $to, ?AgentConversationPopulationScope $populationScope = null): int
    {
        return (int)EntityManagerFactory::getInstance()->getConnection()->fetchOne(
            'SELECT COUNT(*) FROM `' . DBAIConversationModel::getTableName() . '`'
            . ' WHERE `scheduleId` IS NOT NULL AND `delegatedFromMessageId` IS NULL AND `created` >= :from AND `created` <= :to'
            . static::buildMembershipSql($populationScope, '`id`'),
            ['from' => $from->format('Y-m-d H:i:s'), 'to' => $to->format('Y-m-d H:i:s')] + ($populationScope?->getSqlParameters() ?? [])
        );
    }

    /**
     * Message rows of the range that failed: the status FAILED, or an error row. Several of them can belong to one
     * turn, and a turn with such a row can still end answered: the figure is no part of the error rate.
     *
     * @param DateTime $from
     * @param DateTime $to
     * @param AgentConversationPopulationScope|null $populationScope only the rows of these conversations; null = every row
     * @return int
     * @throws \Doctrine\DBAL\Exception
     */
    protected function countFailedMessages(DateTime $from, DateTime $to, ?AgentConversationPopulationScope $populationScope = null): int
    {
        return (int)EntityManagerFactory::getInstance()->getConnection()->fetchOne(
            'SELECT COUNT(*) FROM `' . DBAIConversationMessageModel::getTableName() . '`'
            . ' WHERE `created` >= :from AND `created` <= :to AND (`status` = :failedStatus OR `messageType` = :errorMessageType)'
            . static::buildMembershipSql($populationScope, '`aiConversationId`'),
            [
                'from' => $from->format('Y-m-d H:i:s'),
                'to' => $to->format('Y-m-d H:i:s'),
                'failedStatus' => AIConversationMessage::STATUS_FAILED,
                'errorMessageType' => AIConversationMessage::MESSAGE_ERROR,
            ] + ($populationScope?->getSqlParameters() ?? [])
        );
    }

    /**
     * How many turns of a period ended with each outcome, counted by the newest terminal record of each turn: the
     * read of the quality figures ({@see AgentQualityService::findTurnCountsByOutcomeOfPeriod()}), so both views count
     * the same turns.
     *
     * @param AgentControlPanelRange $agentControlPanelRange
     * @param AgentConversationPopulationScope|null $populationScope only the turns of these conversations; null = the
     *                                                               environment of the process without evaluation runs
     * @return array<string, int> outcome => turns
     * @throws \Doctrine\DBAL\Exception
     */
    protected function findTurnCountsByOutcome(AgentControlPanelRange $agentControlPanelRange, ?AgentConversationPopulationScope $populationScope = null): array
    {
        /** @var AgentQualityService $agentQualityService */
        $agentQualityService = DDDService::instance()->getService(AgentQualityService::class);
        return $agentQualityService->findTurnCountsByOutcomeOfPeriod($agentControlPanelRange, $populationScope);
    }

    /**
     * The cost the message rows of the range booked (model steps and tool executions), per bucket and by the way the
     * conversation started.
     *
     * @param DateTime $from
     * @param DateTime $to
     * @param bool $byWeek
     * @param AgentConversationPopulationScope|null $populationScope only the rows of these conversations; null = every row
     * @return AgentCostPerBucketByOrigin
     * @throws \Doctrine\DBAL\Exception
     * @throws InternalErrorException
     */
    protected function findMessageCostPerBucketByOrigin(DateTime $from, DateTime $to, bool $byWeek, ?AgentConversationPopulationScope $populationScope = null): AgentCostPerBucketByOrigin
    {
        $bucketExpression = EntityManagerFactory::getDialect()->dateBucket('`message`.`created`', $byWeek ? 'week' : 'day');
        $costRows = EntityManagerFactory::getInstance()->getConnection()->fetchAllAssociative(
            "SELECT {$bucketExpression} AS `bucket`, `conversation`.`initiatorType` AS `initiatorType`,"
            . ' CASE WHEN `conversation`.`scheduleId` IS NULL THEN 0 ELSE 1 END AS `hasSchedule`,'
            . ' SUM(' . DBAIConversationMessage::buildCostInUSDIncludingToolCallExecutionSql('message') . ') AS `costInUSD`'
            . ' FROM `' . DBAIConversationMessageModel::getTableName() . '` `message`'
            . ' INNER JOIN `' . DBAIConversationModel::getTableName() . '` `conversation` ON `conversation`.`id` = `message`.`aiConversationId`'
            . ' WHERE `message`.`created` >= :from AND `message`.`created` <= :to'
            . static::buildMembershipSql($populationScope, '`message`.`aiConversationId`')
            . ' GROUP BY 1, 2, 3',
            ['from' => $from->format('Y-m-d H:i:s'), 'to' => $to->format('Y-m-d H:i:s')] + ($populationScope?->getSqlParameters() ?? [])
        );
        return static::buildCostPerBucketByOriginFromRows($costRows);
    }

    /**
     * The one AI cost figure of a period of a population: the application's usage log when the application supplies
     * one ({@see AgentAIUsagePerBucket::isSuppliedByTheApplication()}), else the message rows of the population's
     * conversations created in the period. The control-panel totals and the conversations metrics strip both read it,
     * so one period answers one number on every screen, with its source and the day since which that source holds data.
     *
     * @param DateTime $from the start of the period
     * @param DateTime $to the end of the period (inclusive)
     * @param AgentConversationPopulation|null $agentConversationPopulation null = the environment of the process
     *                                                                      without evaluation runs
     * @param AgentAIUsagePerBucket|null $applicationUsage the application's usage log of the period; null or an empty
     *                                                     one = the message rows
     * @return AgentPeriodCost
     * @throws \Doctrine\DBAL\Exception
     */
    public function findPeriodCost(
        DateTime $from,
        DateTime $to,
        ?AgentConversationPopulation $agentConversationPopulation = null,
        ?AgentAIUsagePerBucket $applicationUsage = null
    ): AgentPeriodCost {
        $isUsageOfTheApplication = $applicationUsage !== null && $applicationUsage->isSuppliedByTheApplication();
        $populationScope = $isUsageOfTheApplication
            ? null
            : $this->resolvePopulationScope($agentConversationPopulation ?? AgentConversationPopulation::ofCurrentEnvironment(), $from, $to);
        return $this->buildPeriodCost($isUsageOfTheApplication, $applicationUsage, $from, $to, $populationScope);
    }

    /**
     * The cost of a period from the source the caller chose: the given usage log (no usage log of that period = no
     * figure) or the message rows of the scope (a failing read is logged and answers no figure).
     *
     * @param bool $fromApplicationUsage
     * @param AgentAIUsagePerBucket|null $applicationUsage
     * @param DateTime $from
     * @param DateTime $to
     * @param AgentConversationPopulationScope|null $populationScope
     * @param AgentAIUsagePerBucket|null $messageUsagePerBucket the message rows of the period already read (any
     *                                                         granularity); null = read them
     * @return AgentPeriodCost
     * @throws \Doctrine\DBAL\Exception
     */
    protected function buildPeriodCost(
        bool $fromApplicationUsage,
        ?AgentAIUsagePerBucket $applicationUsage,
        DateTime $from,
        DateTime $to,
        ?AgentConversationPopulationScope $populationScope,
        ?AgentAIUsagePerBucket $messageUsagePerBucket = null
    ): AgentPeriodCost {
        if ($fromApplicationUsage) {
            return AgentPeriodCost::of(
                $applicationUsage?->getTotalCostInUSD(),
                AgentControlPanelStatistics::COST_SOURCE_USAGE_LOG,
                $applicationUsage?->dataAvailableFrom
            );
        }
        try {
            $costInUSD = ($messageUsagePerBucket ?? $this->findMessageUsagePerBucket($from, $to, false, $populationScope))->getTotalCostInUSD();
        } catch (Throwable $messageUsageError) {
            $this->logDegradedPart('the usage of the message rows', $messageUsageError);
            return AgentPeriodCost::of(null, null, null);
        }
        return AgentPeriodCost::of($costInUSD, AgentControlPanelStatistics::COST_SOURCE_MESSAGE_ROWS, $this->findEarliestConversationDate());
    }

    /**
     * The usage the message rows of the range booked, per bucket: the input and output tokens of the model steps and
     * their cost plus what each tool call booked while it ran. The source of the cost figures when the application
     * supplies no usage log; cost booked outside the message rows (decision calls, summaries) is not in it, and the
     * rows hold no cached-token counts.
     *
     * @param DateTime $from
     * @param DateTime $to
     * @param bool $byWeek
     * @param AgentConversationPopulationScope|null $populationScope only the rows of these conversations; null = every row
     * @return AgentAIUsagePerBucket
     * @throws \Doctrine\DBAL\Exception
     * @throws InternalErrorException
     */
    protected function findMessageUsagePerBucket(DateTime $from, DateTime $to, bool $byWeek, ?AgentConversationPopulationScope $populationScope = null): AgentAIUsagePerBucket
    {
        $bucketExpression = EntityManagerFactory::getDialect()->dateBucket('`message`.`created`', $byWeek ? 'week' : 'day');
        $usageRows = EntityManagerFactory::getInstance()->getConnection()->fetchAllAssociative(
            "SELECT {$bucketExpression} AS `bucket`,"
            . ' SUM(COALESCE(`message`.`inputTokens`, 0)) AS `inputTokens`, SUM(COALESCE(`message`.`outputTokens`, 0)) AS `outputTokens`,'
            . ' SUM(' . DBAIConversationMessage::buildCostInUSDIncludingToolCallExecutionSql('message') . ') AS `costInUSD`'
            . ' FROM `' . DBAIConversationMessageModel::getTableName() . '` `message`'
            . ' WHERE `message`.`created` >= :from AND `message`.`created` <= :to'
            . static::buildMembershipSql($populationScope, '`message`.`aiConversationId`')
            . ' GROUP BY 1 ORDER BY 1',
            ['from' => $from->format('Y-m-d H:i:s'), 'to' => $to->format('Y-m-d H:i:s')] + ($populationScope?->getSqlParameters() ?? [])
        );
        return static::buildUsagePerBucketFromRows($usageRows);
    }

    /**
     * The usage per bucket from rows of bucket, tokens and cost. Pure.
     *
     * @param array<int, array<string, mixed>> $usageRows rows with `bucket`, `inputTokens`, `outputTokens`, `costInUSD`
     * @return AgentAIUsagePerBucket
     */
    public static function buildUsagePerBucketFromRows(array $usageRows): AgentAIUsagePerBucket
    {
        $agentAIUsagePerBucket = new AgentAIUsagePerBucket();
        foreach ($usageRows as $usageRow) {
            $bucketDay = Date::fromString(substr((string)$usageRow['bucket'], 0, 10));
            $valuesBySequence = [
                [$agentAIUsagePerBucket->inputTokensPerBucket, (float)($usageRow['inputTokens'] ?? 0)],
                [$agentAIUsagePerBucket->outputTokensPerBucket, (float)($usageRow['outputTokens'] ?? 0)],
                [$agentAIUsagePerBucket->costInUSDPerBucket, round((float)($usageRow['costInUSD'] ?? 0), 6)],
            ];
            foreach ($valuesBySequence as [$dateValueSequence, $value]) {
                $dateValue = new DateValue();
                $dateValue->x = $bucketDay;
                $dateValue->y = $value;
                $dateValueSequence->add($dateValue);
            }
        }
        return $agentAIUsagePerBucket;
    }

    /**
     * The day of the first conversation of the table: how far back the message rows can hold a cost.
     *
     * @return Date|null
     * @throws \Doctrine\DBAL\Exception
     */
    protected function findEarliestConversationDate(): ?Date
    {
        return $this->getConversationsService()->findEarliestConversationDate();
    }

    /**
     * The scope of a population for the window of a read.
     *
     * @param AgentConversationPopulation $agentConversationPopulation
     * @param DateTime $windowFrom
     * @param DateTime $windowTo
     * @return AgentConversationPopulationScope
     * @throws \Doctrine\DBAL\Exception
     */
    protected function resolvePopulationScope(AgentConversationPopulation $agentConversationPopulation, DateTime $windowFrom, DateTime $windowTo): AgentConversationPopulationScope
    {
        /** @var AgentConversationPopulationService $agentConversationPopulationService */
        $agentConversationPopulationService = DDDService::instance()->getService(AgentConversationPopulationService::class);
        return $agentConversationPopulationService->resolveScope($agentConversationPopulation, $windowFrom, $windowTo);
    }

    /**
     * The condition that restricts a statement to the members of a scope, with its leading AND; '' without a scope.
     *
     * @param AgentConversationPopulationScope|null $populationScope
     * @param string $conversationIdColumnSql the column that holds the id of a row's conversation
     * @return string
     */
    protected static function buildMembershipSql(?AgentConversationPopulationScope $populationScope, string $conversationIdColumnSql): string
    {
        return $populationScope !== null ? ' AND ' . $populationScope->buildMembershipConditionSql($conversationIdColumnSql) : '';
    }

    /**
     * Logs a part of the panel that could not be read and is shown empty.
     *
     * @param string $part
     * @param Throwable $error
     * @return void
     */
    protected function logDegradedPart(string $part, Throwable $error): void
    {
        DDDService::instance()->getLogger()->warning("AgentControlPanelStatisticsService: {$part} could not be read: " . $error->getMessage());
    }

    protected function getConversationsService(): AIConversationsService
    {
        /** @var AIConversationsService $aIConversationsService */
        $aIConversationsService = DDDService::instance()->getService(AIConversationsService::class);
        return $aIConversationsService;
    }

    protected function getMessagesService(): AIConversationMessagesService
    {
        /** @var AIConversationMessagesService $aIConversationMessagesService */
        $aIConversationMessagesService = DDDService::instance()->getService(AIConversationMessagesService::class);
        return $aIConversationMessagesService;
    }
}
