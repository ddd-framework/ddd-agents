<?php

declare(strict_types=1);

namespace DDD\Tests\Agents\Domain\AI\Services\Conversations\ControlPanel;

use DDD\Domain\AI\Entities\Conversations\ControlPanel\AgentAIUsagePerBucket;
use DDD\Domain\AI\Entities\Conversations\ControlPanel\AgentControlPanelRange;
use DDD\Domain\AI\Entities\Conversations\ControlPanel\AgentConversationPopulation;
use DDD\Domain\AI\Entities\Conversations\ControlPanel\AgentConversationPopulationScope;
use DDD\Domain\AI\Entities\Conversations\ControlPanel\AgentConversationStats;
use DDD\Domain\AI\Entities\Conversations\ControlPanel\AgentCostPerBucketByOrigin;
use DDD\Domain\AI\Entities\Conversations\ControlPanel\AgentToolResponseStats;
use DDD\Domain\AI\Services\Conversations\ControlPanel\AgentControlPanelStatisticsService;
use DDD\Domain\Common\Entities\Charts\DateValue;
use DDD\Domain\Common\Entities\Charts\DateValueSequence;
use DDD\Infrastructure\Base\DateTime\Date;
use DDD\Infrastructure\Base\DateTime\DateTime;
use RuntimeException;
use Throwable;

/**
 * The statistics service with every read scripted: the test sets what each read answers (or that it fails) and reads
 * back which reads ran with which window and which population scope. No statement runs.
 */
class ControlPanelStatisticsServiceWithScriptedReadsDouble extends AgentControlPanelStatisticsService
{
    /** @var DateValueSequence|null */
    public ?DateValueSequence $scriptedConversationCounts = null;

    /** @var DateValueSequence|null */
    public ?DateValueSequence $scriptedActiveAccountCounts = null;

    /** @var array<string, int> the start day of a window => distinct accounts */
    public array $scriptedDistinctAccountsByWindowStart = [];

    /** @var AgentConversationStats|null */
    public ?AgentConversationStats $scriptedTopConversations = null;

    /** @var AgentToolResponseStats|null null = the read fails (the generated columns are missing) */
    public ?AgentToolResponseStats $scriptedToolResponseStats = null;

    /** @var array<string, int> */
    public array $scriptedFailedCallCountsByToolName = [];

    /** @var array<int, string> */
    public array $scriptedTitlesByConversationId = [];

    /** Whether the reader sees other accounts' conversation details (the scripted answer of the hook) */
    public bool $scriptedIsReaderOfOtherAccountsConversationDetails = true;

    /** @var int[]|null the conversations the reader can read; null = the read fails */
    public ?array $scriptedReadableConversationIds = [];

    public int $scriptedScheduledRunCount = 0;

    public int $scriptedFailedMessageCount = 0;

    /** @var array<string, array<string, int>> the first day of a period => outcome => turns (newest terminal record per turn) */
    public array $scriptedTurnCountsByOutcomeByPeriodStart = [];

    /** @var array<string, int> the first day of a period => conversations started in it */
    public array $scriptedConversationCountsByPeriodStart = [];

    /** @var array<string, int> the first day of a period => runs of schedules */
    public array $scriptedScheduledRunCountsByPeriodStart = [];

    /** @var array<string, float> the first day of a period => the cost its message rows booked */
    public array $scriptedMessageCostByPeriodStart = [];

    /** @var array<string, int> tool name => the 95th percentile of its result sizes */
    public array $scriptedResultCharsPercentileByToolName = [];

    public bool $doesThePercentileReadFail = false;

    /** @var Date|null */
    public ?Date $scriptedEarliestConversationDate = null;

    /** @var int[] the member conversations the scripted scope holds */
    public array $scriptedMemberConversationIds = [11, 12];

    /** @var AgentConversationPopulation[] the population of each resolved scope */
    public array $populationsResolved = [];

    /** @var string[] `from..to` of each resolved scope */
    public array $scopeWindowsResolved = [];

    /** @var array<string, AgentConversationPopulationScope|null> the read => the scope it was handed */
    public array $scopesByRead = [];

    public int $messageUsageReads = 0;

    public bool $doCountReadsFail = false;

    /** @var AgentCostPerBucketByOrigin|null */
    public ?AgentCostPerBucketByOrigin $scriptedMessageCostByOrigin = null;

    public int $messageCostByOriginReads = 0;

    /** @var string|null */
    public ?string $topConversationsOrderingRead = null;

    /** @var bool[] the `byWeek` argument of each bucket read */
    public array $byWeekArgumentsRead = [];

    /** @var string[] */
    public array $degradedParts = [];

    protected function findConversationCountsPerBucket(DateTime $from, DateTime $to, bool $byWeek, bool $excludeTestUsers, ?AgentConversationPopulationScope $populationScope = null): DateValueSequence
    {
        $this->byWeekArgumentsRead[] = $byWeek;
        $this->scopesByRead['conversationCounts'] = $populationScope;
        $periodStart = $from->format('Y-m-d');
        if (isset($this->scriptedConversationCountsByPeriodStart[$periodStart])) {
            $dateValueSequence = new DateValueSequence('conversations');
            $dateValue = new DateValue();
            $dateValue->x = Date::fromString($periodStart);
            $dateValue->y = (float)$this->scriptedConversationCountsByPeriodStart[$periodStart];
            $dateValueSequence->add($dateValue);
            return $dateValueSequence;
        }
        return $this->scriptedConversationCounts ?? new DateValueSequence('conversations');
    }

    protected function findActiveAccountCountsPerBucket(DateTime $from, DateTime $to, bool $byWeek, bool $excludeTestUsers, ?AgentConversationPopulationScope $populationScope = null): DateValueSequence
    {
        $this->byWeekArgumentsRead[] = $byWeek;
        $this->scopesByRead['activeAccountCounts'] = $populationScope;
        return $this->scriptedActiveAccountCounts ?? new DateValueSequence('accounts');
    }

    protected function countDistinctActiveAccounts(DateTime $from, DateTime $to, ?AgentConversationPopulationScope $populationScope = null): int
    {
        $this->scopesByRead['distinctActiveAccounts'] = $populationScope;
        return $this->scriptedDistinctAccountsByWindowStart[$from->format('Y-m-d')] ?? -1;
    }

    protected function findTopConversationStats(DateTime $from, DateTime $to, string $orderBy, ?AgentConversationPopulationScope $populationScope = null): AgentConversationStats
    {
        $this->topConversationsOrderingRead = $orderBy;
        $this->scopesByRead['topConversations'] = $populationScope;
        return $this->scriptedTopConversations ?? new AgentConversationStats();
    }

    protected function findToolResponseStats(DateTime $from, DateTime $to, ?AgentConversationPopulationScope $populationScope = null): AgentToolResponseStats
    {
        $this->scopesByRead['toolResponseStats'] = $populationScope;
        if ($this->scriptedToolResponseStats === null) {
            throw new RuntimeException('Unknown column virtualToolName');
        }
        return $this->scriptedToolResponseStats;
    }

    protected function findToolResultCharsPercentileByToolName(DateTime $from, DateTime $to, ?AgentConversationPopulationScope $populationScope = null): array
    {
        $this->scopesByRead['toolResultCharsPercentile'] = $populationScope;
        if ($this->doesThePercentileReadFail) {
            throw new RuntimeException('no window functions');
        }
        return $this->scriptedResultCharsPercentileByToolName;
    }

    protected function findFailedCallCountsByToolName(DateTime $from, DateTime $to, ?AgentConversationPopulationScope $populationScope = null): array
    {
        $this->scopesByRead['failedCallCounts'] = $populationScope;
        return $this->scriptedFailedCallCountsByToolName;
    }

    protected function isReaderOfOtherAccountsConversationDetails(): bool
    {
        return $this->scriptedIsReaderOfOtherAccountsConversationDetails;
    }

    protected function findConversationIdsReadableByReader(array $conversationIds): array
    {
        if ($this->scriptedReadableConversationIds === null) {
            throw new RuntimeException('the rights read failed');
        }
        return array_values(array_intersect($conversationIds, $this->scriptedReadableConversationIds));
    }

    protected function findTitlesByConversationId(array $conversationIds): array
    {
        return $this->scriptedTitlesByConversationId;
    }

    protected function countScheduledRuns(DateTime $from, DateTime $to, ?AgentConversationPopulationScope $populationScope = null): int
    {
        $this->scopesByRead['scheduledRuns'] = $populationScope;
        if ($this->doCountReadsFail) {
            throw new RuntimeException('the count read failed');
        }
        return $this->scriptedScheduledRunCountsByPeriodStart[$from->format('Y-m-d')] ?? $this->scriptedScheduledRunCount;
    }

    protected function countFailedMessages(DateTime $from, DateTime $to, ?AgentConversationPopulationScope $populationScope = null): int
    {
        $this->scopesByRead['failedMessages'] = $populationScope;
        return $this->scriptedFailedMessageCount;
    }

    protected function findTurnCountsByOutcome(AgentControlPanelRange $agentControlPanelRange, ?AgentConversationPopulationScope $populationScope = null): array
    {
        $this->scopesByRead['turnCountsByOutcome'] = $populationScope;
        if ($this->doCountReadsFail) {
            throw new RuntimeException('the turn read failed');
        }
        return $this->scriptedTurnCountsByOutcomeByPeriodStart[$agentControlPanelRange->fromDay->format('Y-m-d')] ?? [];
    }

    protected function findMessageCostPerBucketByOrigin(DateTime $from, DateTime $to, bool $byWeek, ?AgentConversationPopulationScope $populationScope = null): AgentCostPerBucketByOrigin
    {
        $this->messageCostByOriginReads++;
        $this->scopesByRead['messageCostByOrigin'] = $populationScope;
        return $this->scriptedMessageCostByOrigin ?? new AgentCostPerBucketByOrigin();
    }

    protected function findMessageUsagePerBucket(DateTime $from, DateTime $to, bool $byWeek, ?AgentConversationPopulationScope $populationScope = null): AgentAIUsagePerBucket
    {
        $this->messageUsageReads++;
        $this->scopesByRead['messageUsage'] = $populationScope;
        $periodStart = $from->format('Y-m-d');
        return static::buildUsagePerBucketFromRows(isset($this->scriptedMessageCostByPeriodStart[$periodStart])
            ? [['bucket' => $periodStart, 'inputTokens' => 100, 'outputTokens' => 10, 'costInUSD' => $this->scriptedMessageCostByPeriodStart[$periodStart]]]
            : []);
    }

    protected function findEarliestConversationDate(): ?Date
    {
        return $this->scriptedEarliestConversationDate;
    }

    protected function resolvePopulationScope(AgentConversationPopulation $agentConversationPopulation, DateTime $windowFrom, DateTime $windowTo): AgentConversationPopulationScope
    {
        $this->populationsResolved[] = $agentConversationPopulation;
        $this->scopeWindowsResolved[] = $windowFrom->format('Y-m-d') . '..' . $windowTo->format('Y-m-d');
        return AgentConversationPopulationScope::ofConversationIds($agentConversationPopulation, $windowFrom, $windowTo, $this->scriptedMemberConversationIds);
    }

    protected function logDegradedPart(string $part, Throwable $error): void
    {
        $this->degradedParts[] = $part;
    }
}
