<?php

declare(strict_types=1);

namespace DDD\Tests\Agents\Domain\AI\Services\Conversations\Schedules;

use DDD\Domain\AI\Services\Conversations\AIConversationsService;

/** The conversations service recording the run reads of schedules and answering what the test scripts. */
class ConversationsServiceRecordingScheduleRunReadsDouble extends AIConversationsService
{
    /** @var array<int, mixed> schedule id => newest run */
    public array $scriptedNewestRunsByScheduleId = [];

    /** @var int[]|null the schedule ids of the newest-run read; null = not read */
    public ?array $newestRunReadScheduleIds = null;

    /** @var array{scheduleId: int, limit: int, beforeConversationId: int|null}|null */
    public ?array $runsReadArguments = null;

    public function __construct()
    {
    }

    public function findNewestScheduleRunSummaryPerSchedule(array $scheduleIds): array
    {
        $this->newestRunReadScheduleIds = $scheduleIds;
        return $this->scriptedNewestRunsByScheduleId;
    }

    public function findScheduleRunSummaries(int $scheduleId, int $limit = 20, ?int $beforeConversationId = null): array
    {
        $this->runsReadArguments = ['scheduleId' => $scheduleId, 'limit' => $limit, 'beforeConversationId' => $beforeConversationId];
        return [];
    }
}
