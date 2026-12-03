<?php

declare(strict_types=1);

namespace DDD\Tests\Agents\Domain\AI\Services\Conversations;

use DDD\Domain\AI\Entities\Conversations\Schedules\AIConversationSchedule;
use DDD\Infrastructure\Base\DateTime\DateTime;

/**
 * The schedules service with the writes of a claim and of its refund recorded instead of stored: the claim always
 * wins, the guarded put-back of `lastFiredAt` affects the row unless the test says a later claim stamped it.
 */
class SchedulesServiceRecordingClaimAndRefundWritesDouble extends SchedulesServiceRecordingOccurrenceWritesDouble
{
    /** @var bool Whether a later claim stamped the row meanwhile (the put-back then affects no row) */
    public bool $fixtureRowWasStampedByALaterClaim = false;

    /** @var string[] The writes of the claim and the refund, in order */
    public array $recordedClaimAndRefundWrites = [];

    public function refundClaimedOccurrence(AIConversationSchedule $schedule, bool $reArmNow): void
    {
        $this->recordedWrites[] = $reArmNow ? 'refund, re-armed now' : 'refund';
        // the service's own refund (the parent double records only)
        $this->callRefundOfTheService($schedule, $reArmNow);
    }

    protected function callRefundOfTheService(AIConversationSchedule $schedule, bool $reArmNow): void
    {
        \DDD\Domain\AI\Services\Conversations\AIConversationSchedulesService::refundClaimedOccurrence($schedule, $reArmNow);
    }

    protected function writeOccurrenceClaim(int $scheduleId, DateTime $expectedNextRunAt, ?DateTime $advancedNextRunAt, DateTime $firedAt): int
    {
        $this->recordedClaimAndRefundWrites[] = 'claim ' . $scheduleId;
        return 1;
    }

    protected function writeLastFiredAtOfRefundedClaim(int $scheduleId, DateTime $claimedFiredAt, ?DateTime $lastFiredAtBeforeClaim): int
    {
        $this->recordedClaimAndRefundWrites[] = 'lastFiredAt back to ' . ($lastFiredAtBeforeClaim?->format('Y-m-d H:i:s') ?? 'null')
            . ' where it is ' . $claimedFiredAt->format('Y-m-d H:i:s');
        return $this->fixtureRowWasStampedByALaterClaim ? 0 : 1;
    }

    protected function writeOccurrenceRefund(AIConversationSchedule $schedule, bool $reArmNow): void
    {
        $this->recordedClaimAndRefundWrites[] = 'iteration back';
    }
}
