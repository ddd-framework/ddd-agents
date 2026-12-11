<?php

declare(strict_types=1);

namespace DDD\Tests\Agents\Fixtures\BackgroundJobs;

use DDD\Domain\AI\Services\Conversations\AIConversationSchedulesService;
use DDD\Domain\AI\Services\Conversations\BackgroundJobs\AgentWakingWorkService;
use DDD\Domain\AI\Entities\Conversations\AIConversation;
use DDD\Domain\AI\Entities\Conversations\BackgroundJobs\AgentBackgroundJob;
use DDD\Domain\AI\Entities\Conversations\BackgroundJobs\AgentBackgroundJobAdmission;
use DDD\Domain\AI\Entities\Conversations\BackgroundJobs\AgentBackgroundJobs;
use DDD\Domain\AI\Entities\Conversations\BackgroundJobs\AgentBackgroundJobStart;
use DDD\Domain\AI\Exceptions\Conversations\AgentBackgroundJobRefusedException;
use DDD\Domain\AI\Exceptions\Conversations\AgentRunClaimLostException;
use DDD\Domain\AI\Services\Conversations\BackgroundJobs\AgentBackgroundJobNotificationsService;
use DDD\Domain\AI\Services\Conversations\BackgroundJobs\AgentBackgroundJobProviderInterface;
use DDD\Domain\AI\Services\Conversations\BackgroundJobs\AgentBackgroundJobProvidersService;
use DDD\Domain\AI\Services\Conversations\BackgroundJobs\AgentBackgroundJobsService;
use DDD\Infrastructure\Base\DateTime\DateTime;
use Throwable;

/**
 * {@see AgentBackgroundJobsService} over rows in memory: every statement of the service works on {@see $rows} (copies,
 * so the job a caller holds and the row differ like in a database), the clock is {@see $now}, the providers are the
 * given ones, the check messages, realtime ticks, account switches and logged failures are recorded, the notification
 * is a {@see RecordingBackgroundJobNotificationsService}. Nothing touches a database or a transport.
 */
class AgentBackgroundJobsServiceWithInMemoryRows extends AgentBackgroundJobsService
{
    /** @var array<int, AgentBackgroundJob> The rows by id */
    public array $rows = [];

    public int $nextId = 1;

    public DateTime $now;

    /** @var array<int, string|null> run token by conversation id (missing: none) */
    public array $runTokensByConversationId = [];

    /** @var array<int, array<string, mixed>> the stored conversation rows by id (`deletedAt`, `accountId`, `agentSpaceId`) */
    public array $conversationRows = [];

    /** @var bool The fence of the next start finds another claim on the row */
    public bool $claimLostAtNextStart = false;

    /** @var array<int, array{agentBackgroundJobId: int, nextCheckAt: string, delaySeconds: int}> */
    public array $dispatchedCheckMessages = [];

    /** @var int[] The roots whose RUNNING status was published */
    public array $publishedRootIds = [];

    /** @var string[] What failed and was logged */
    public array $loggedFailures = [];

    /** @var int[] The account ids acted as */
    public array $actedAsAccountIds = [];

    public AgentBackgroundJobProvidersService $agentBackgroundJobProvidersService;

    public RecordingBackgroundJobNotificationsService $recordingNotificationsService;

    public function __construct(AgentBackgroundJobProviderInterface ...$agentBackgroundJobProviders)
    {
        $this->now = DateTime::fromTimestamp(1_800_000_000);
        $this->agentBackgroundJobProvidersService = new AgentBackgroundJobProvidersService();
        $this->agentBackgroundJobProvidersService->setAgentBackgroundJobProviders($agentBackgroundJobProviders);
        $this->recordingNotificationsService = new RecordingBackgroundJobNotificationsService($this);
    }

    /** Moves the clock. */
    public function advanceSeconds(int $seconds): void
    {
        $this->now = DateTime::fromTimestamp($this->now->getTimestamp() + $seconds);
    }

    /** Stores a row as given (a copy) and returns the job a caller would hold (another copy). */
    public function storeRow(AgentBackgroundJob $agentBackgroundJob): AgentBackgroundJob
    {
        if (!isset($agentBackgroundJob->id)) {
            $agentBackgroundJob->id = $this->nextId++;
        }
        $this->rows[(int)$agentBackgroundJob->id] = clone $agentBackgroundJob;
        return clone $agentBackgroundJob;
    }

    /** A running job of `$kind` of root `$rootConversationId`, its first check due now. */
    public function storeRunningJob(string $kind, int $rootConversationId = 10, ?int $startedByConversationId = null, string $delivery = AgentBackgroundJob::DELIVERY_RESUME): AgentBackgroundJob
    {
        $agentBackgroundJob = AgentBackgroundJob::newInstance();
        $agentBackgroundJob->rootConversationId = $rootConversationId;
        $agentBackgroundJob->startedByConversationId = $startedByConversationId ?? $rootConversationId;
        $agentBackgroundJob->toolCallMessageId = null;
        $agentBackgroundJob->accountId = 7;
        $agentBackgroundJob->kind = $kind;
        $agentBackgroundJob->reference = 'ref-' . $this->nextId;
        $agentBackgroundJob->label = 'job ' . $this->nextId;
        $agentBackgroundJob->state = AgentBackgroundJob::STATE_RUNNING;
        $agentBackgroundJob->delivery = $delivery;
        $agentBackgroundJob->liveStatus = null;
        $agentBackgroundJob->liveNote = null;
        $agentBackgroundJob->startedAt = DateTime::fromTimestamp($this->now->getTimestamp());
        $agentBackgroundJob->dueAt = null;
        $agentBackgroundJob->deadlineAt = DateTime::fromTimestamp($this->now->getTimestamp() + 600);
        $agentBackgroundJob->nextCheckAt = DateTime::fromTimestamp($this->now->getTimestamp());
        $agentBackgroundJob->lastCheckedAt = null;
        $agentBackgroundJob->checkCount = 0;
        $agentBackgroundJob->endedAt = null;
        $agentBackgroundJob->reportedAt = null;
        $agentBackgroundJob->reportKind = null;
        $agentBackgroundJob->outcome = null;
        return $this->storeRow($agentBackgroundJob);
    }

    public function row(int $agentBackgroundJobId): AgentBackgroundJob
    {
        return $this->rows[$agentBackgroundJobId];
    }

    public function createNow(): DateTime
    {
        return DateTime::fromTimestamp($this->now->getTimestamp());
    }

    // ---- collaborators ----

    protected function providersService(): AgentBackgroundJobProvidersService
    {
        return $this->agentBackgroundJobProvidersService;
    }

    protected function notificationsService(): AgentBackgroundJobNotificationsService
    {
        return $this->recordingNotificationsService;
    }

    protected function findRunTokenOfConversationId(int $conversationId): ?string
    {
        return $this->runTokensByConversationId[$conversationId] ?? null;
    }

    protected function dispatchCheckMessage(AgentBackgroundJob $agentBackgroundJob, DateTime $nextCheckAt, int $delaySeconds): void
    {
        $this->dispatchedCheckMessages[] = [
            'agentBackgroundJobId' => (int)$agentBackgroundJob->id,
            'nextCheckAt' => $this->formatMoment($nextCheckAt),
            'delaySeconds' => $delaySeconds,
        ];
    }

    protected function publishRunningStatusOfRoot(int $rootConversationId): void
    {
        $this->publishedRootIds[] = $rootConversationId;
    }

    protected function logFailure(Throwable $failure, string $what, ?AgentBackgroundJob $agentBackgroundJob, array $additionalContext = []): void
    {
        $this->loggedFailures[] = $what . ': ' . $failure->getMessage();
    }

    protected function actAsAccountOfJob(AgentBackgroundJob $agentBackgroundJob): void
    {
        $this->actedAsAccountIds[] = (int)$agentBackgroundJob->accountId;
    }

    protected function readIntSetting(string $key, int $default): int
    {
        return $default;
    }

    // ---- the fenced insert ----

    protected function insertJobInFencedWrite(
        AIConversation $fencedConversation,
        ?string $runToken,
        AgentBackgroundJob $agentBackgroundJob,
        AgentBackgroundJobStart $agentBackgroundJobStart,
        bool $observedByCheckMessages
    ): void {
        if ($this->claimLostAtNextStart) {
            $this->claimLostAtNextStart = false;
            throw new AgentRunClaimLostException('Run-claim lost before a message write — another worker owns this conversation.');
        }
        $rootRow = $this->readRootConversationRow((int)$agentBackgroundJob->rootConversationId);
        if ($rootRow === null || ($rootRow['deletedAt'] ?? null) !== null) {
            throw new AgentBackgroundJobRefusedException($this->refuse(AgentBackgroundJobAdmission::REFUSAL_REASON_NO_STORED_CONVERSATION));
        }
        if ($this->countUnreportedJobsOfRootConversationId((int)$agentBackgroundJob->rootConversationId) >= $this->getMaxUnreportedJobsPerConversation()) {
            throw new AgentBackgroundJobRefusedException($this->refuse(AgentBackgroundJobAdmission::REFUSAL_REASON_TOO_MANY_JOBS));
        }
        if (($agentBackgroundJob->accountId ?? null) === null && isset($rootRow['accountId'])) {
            $agentBackgroundJob->accountId = (int)$rootRow['accountId'];
        }
        $this->fillStartFields($agentBackgroundJob, $agentBackgroundJobStart, $observedByCheckMessages);
        $this->insertJobRow($agentBackgroundJob);
    }

    // ---- the statements ----

    protected function claimCheckChain(AgentBackgroundJob $agentBackgroundJob, string $expectedNextCheckAt, DateTime $now): bool
    {
        $row = $this->rows[(int)$agentBackgroundJob->id] ?? null;
        if ($row === null || $row->state !== AgentBackgroundJob::STATE_RUNNING || $row->nextCheckAt === null || $this->formatMoment($row->nextCheckAt) !== $expectedNextCheckAt) {
            return false;
        }
        $row->lastCheckedAt = $now;
        $row->checkCount++;
        return true;
    }

    protected function storeReadingAndNextCheck(AgentBackgroundJob $agentBackgroundJob, string $expectedNextCheckAt, string $liveStatus, ?string $liveNote, DateTime $followingCheckAt): bool
    {
        $row = $this->rows[(int)$agentBackgroundJob->id] ?? null;
        if ($row === null || $row->state !== AgentBackgroundJob::STATE_RUNNING || $row->nextCheckAt === null || $this->formatMoment($row->nextCheckAt) !== $expectedNextCheckAt) {
            return false;
        }
        $row->liveStatus = $liveStatus;
        $row->liveNote = $liveNote;
        $row->nextCheckAt = $followingCheckAt;
        return true;
    }

    protected function moveNextCheck(AgentBackgroundJob $agentBackgroundJob, string $expectedNextCheckAt, DateTime $followingCheckAt): bool
    {
        $row = $this->rows[(int)$agentBackgroundJob->id] ?? null;
        if ($row === null || $row->state !== AgentBackgroundJob::STATE_RUNNING || $row->nextCheckAt === null
            || $this->formatMoment($row->nextCheckAt) !== $expectedNextCheckAt || $this->formatMoment($followingCheckAt) === $expectedNextCheckAt) {
            return false;
        }
        $row->nextCheckAt = $followingCheckAt;
        return true;
    }

    protected function updateEndOfJob(AgentBackgroundJob $agentBackgroundJob, string $endState, DateTime $endedAt): bool
    {
        $row = $this->rows[(int)$agentBackgroundJob->id] ?? null;
        if ($row === null || $row->state !== AgentBackgroundJob::STATE_RUNNING) {
            return false;
        }
        $row->state = $endState;
        $row->endedAt = $endedAt;
        $row->nextCheckAt = null;
        $row->liveStatus = null;
        $row->liveNote = $agentBackgroundJob->liveNote ?? $row->liveNote;
        return true;
    }

    protected function storeOutcome(AgentBackgroundJob $agentBackgroundJob): bool
    {
        $row = $this->rows[(int)$agentBackgroundJob->id] ?? null;
        if ($row === null || ($row->outcome ?? null) !== null) {
            return false;
        }
        $row->outcome = $agentBackgroundJob->outcome;
        return true;
    }

    protected function updateReportStamp(AgentBackgroundJob $agentBackgroundJob, string $reportKind, DateTime $reportedAt): bool
    {
        $row = $this->rows[(int)$agentBackgroundJob->id] ?? null;
        if ($row === null || $row->reportedAt !== null) {
            return false;
        }
        $row->reportedAt = $reportedAt;
        $row->reportKind = $reportKind;
        return true;
    }

    protected function updateStopByAgent(AgentBackgroundJob $agentBackgroundJob, DateTime $stoppedAt): bool
    {
        $row = $this->rows[(int)$agentBackgroundJob->id] ?? null;
        if ($row === null || $row->reportedAt !== null || (int)$row->rootConversationId !== (int)$agentBackgroundJob->rootConversationId
            || $row->state !== AgentBackgroundJob::STATE_RUNNING
        ) {
            return false;
        }
        $row->state = AgentBackgroundJob::STATE_CANCELLED;
        $row->endedAt = $stoppedAt;
        $row->reportedAt = $stoppedAt;
        $row->reportKind = AgentBackgroundJob::REPORT_KIND_AGENT_STOP;
        $row->nextCheckAt = null;
        $row->liveStatus = null;
        return true;
    }

    protected function updateStopByOwner(AgentBackgroundJob $agentBackgroundJob, int $rootConversationId, DateTime $stoppedAt): bool
    {
        $row = $this->rows[(int)$agentBackgroundJob->id] ?? null;
        if ($row === null || (int)$row->rootConversationId !== $rootConversationId || $row->state !== AgentBackgroundJob::STATE_RUNNING || $row->reportedAt !== null) {
            return false;
        }
        $row->state = AgentBackgroundJob::STATE_CANCELLED;
        $row->endedAt = $stoppedAt;
        $row->delivery = AgentBackgroundJob::DELIVERY_WITHOUT_RESUME;
        $row->nextCheckAt = null;
        $row->liveStatus = null;
        $row->reportKind = AgentBackgroundJob::REPORT_KIND_OWNER_STOP;
        return true;
    }

    protected function stampUnreportedJobsOfRootConversationId(int $rootConversationId, DateTime $at, string $reportKind): array
    {
        $runningJobIds = [];
        foreach ($this->rows as $row) {
            if ((int)$row->rootConversationId !== $rootConversationId || $row->reportedAt !== null) {
                continue;
            }
            if ($row->state === AgentBackgroundJob::STATE_RUNNING) {
                $runningJobIds[] = (int)$row->id;
                $row->state = AgentBackgroundJob::STATE_CANCELLED;
            }
            $row->reportedAt = $at;
            $row->reportKind = $reportKind;
            $row->endedAt = $row->endedAt ?? $at;
            $row->nextCheckAt = null;
            $row->liveStatus = null;
        }
        return $runningJobIds;
    }

    protected function readRootConversationRow(int $rootConversationId): ?array
    {
        return $this->conversationRows[$rootConversationId] ?? null;
    }

    protected function countUnreportedJobsOfRootConversationId(int $rootConversationId): int
    {
        $count = 0;
        foreach ($this->rows as $row) {
            if ((int)$row->rootConversationId === $rootConversationId && $row->reportedAt === null) {
                $count++;
            }
        }
        return $count;
    }

    /** @var AIConversation|null The stored root the booking after an owner's stop reads; null: none (nothing is booked) */
    public ?AIConversation $storedRootForBooking = null;

    public bool $rootHasWakingWork = false;

    /** @var int[] The roots booked as stopped by the owner */
    public array $bookedStoppedRunIds = [];

    protected function findStoredRootConversationForBooking(int $rootConversationId): ?AIConversation
    {
        return $this->storedRootForBooking;
    }

    protected function wakingWorkService(): AgentWakingWorkService
    {
        $inMemoryRows = $this;
        return new class ($inMemoryRows) extends AgentWakingWorkService {
            public function __construct(public object $inMemoryRows)
            {
            }

            public function hasUnfinishedWorkThatWakesWithoutThrowing(AIConversation $conversation): bool
            {
                return $this->inMemoryRows->rootHasWakingWork;
            }
        };
    }

    protected function schedulesService(): AIConversationSchedulesService
    {
        $inMemoryRows = $this;
        return new class ($inMemoryRows) extends AIConversationSchedulesService {
            public function __construct(public object $inMemoryRows)
            {
            }

            public function recordRunStoppedByOwnerOfConversation(AIConversation $conversation): void
            {
                $this->inMemoryRows->bookedStoppedRunIds[] = (int)$conversation->id;
            }
        };
    }

    /** @var DateTime|null The owner's newest message in the root; null: the owner never wrote (every job counts) */
    public ?DateTime $newestOwnerMessageAt = null;

    protected function countJobsStartedSinceNewestOwnerMessage(int $rootConversationId): int
    {
        $count = 0;
        foreach ($this->rows as $row) {
            if ((int)$row->rootConversationId === $rootConversationId
                && ($this->newestOwnerMessageAt === null || $row->startedAt->getTimestamp() >= $this->newestOwnerMessageAt->getTimestamp())
            ) {
                $count++;
            }
        }
        return $count;
    }

    protected function countJobsOfRootConversationId(int $rootConversationId): int
    {
        $jobCount = 0;
        foreach ($this->rows as $row) {
            if ((int)$row->rootConversationId === $rootConversationId) {
                $jobCount++;
            }
        }
        return $jobCount;
    }

    protected function insertJobRow(AgentBackgroundJob $agentBackgroundJob): void
    {
        $agentBackgroundJob->id = $this->nextId++;
        $this->rows[(int)$agentBackgroundJob->id] = clone $agentBackgroundJob;
    }

    // ---- the reads ----

    public function findJobWithoutCache(int $agentBackgroundJobId): ?AgentBackgroundJob
    {
        return isset($this->rows[$agentBackgroundJobId]) ? clone $this->rows[$agentBackgroundJobId] : null;
    }

    public function findUnreportedJobsOfRootConversation(AIConversation $rootConversation): AgentBackgroundJobs
    {
        $agentBackgroundJobs = AgentBackgroundJobs::newInstance();
        foreach ($this->rows as $row) {
            if ((int)$row->rootConversationId === (int)($rootConversation->id ?? 0) && $row->reportedAt === null) {
                $rowCopy = clone $row;
                $agentBackgroundJobs->add($rowCopy);
            }
        }
        return $agentBackgroundJobs;
    }

    public function hasJobOfReference(string $kind, string $reference): bool
    {
        foreach ($this->rows as $row) {
            if ($row->kind === $kind && $row->reference === $reference) {
                return true;
            }
        }
        return false;
    }

    public function hasJobOfRootConversation(AIConversation $rootConversation): bool
    {
        foreach ($this->rows as $row) {
            if ((int)$row->rootConversationId === (int)($rootConversation->id ?? 0)) {
                return true;
            }
        }
        return false;
    }

    public function hasUnreportedResumingJobOfRootConversation(AIConversation $rootConversation): bool
    {
        foreach ($this->findUnreportedJobsOfRootConversation($rootConversation)->getElements() as $unreportedJob) {
            if ($unreportedJob->resumesConversation()) {
                return true;
            }
        }
        return false;
    }

    public function hasUnreportedResumingJobWithinItsDeadlineOfRootConversation(AIConversation $rootConversation): bool
    {
        foreach ($this->findUnreportedJobsOfRootConversation($rootConversation)->getElements() as $unreportedJob) {
            if ($unreportedJob->resumesConversation() && !$unreportedJob->isRunningPastItsDeadline($this->createNow(), $this->getOverdueCheckGraceSeconds())) {
                return true;
            }
        }
        return false;
    }

    public function findUnreportedJobsEndedBefore(DateTime $endedBefore, int $limit = self::REAPER_PASS_ROW_LIMIT): AgentBackgroundJobs
    {
        $agentBackgroundJobs = AgentBackgroundJobs::newInstance();
        foreach ($this->rows as $row) {
            if ($row->reportedAt === null && $row->endedAt !== null && $row->endedAt->getTimestamp() < $endedBefore->getTimestamp()) {
                $rowCopy = clone $row;
                $agentBackgroundJobs->add($rowCopy);
            }
        }
        return $agentBackgroundJobs;
    }

    public function findEndedUnreportedJobsOfRootConversation(AIConversation $rootConversation, DateTime $endedWithoutOutcomeBefore): AgentBackgroundJobs
    {
        $agentBackgroundJobs = AgentBackgroundJobs::newInstance();
        foreach ($this->rows as $row) {
            if ((int)$row->rootConversationId === (int)($rootConversation->id ?? 0) && $row->reportedAt === null && $row->endedAt !== null
                && ($row->outcome !== null || $row->endedAt->getTimestamp() < $endedWithoutOutcomeBefore->getTimestamp())) {
                $rowCopy = clone $row;
                $agentBackgroundJobs->add($rowCopy);
            }
        }
        return $agentBackgroundJobs;
    }

    protected function findRunningJobsWithCheckOverdueBefore(DateTime $overdueBefore, int $limit): AgentBackgroundJobs
    {
        $agentBackgroundJobs = AgentBackgroundJobs::newInstance();
        foreach ($this->rows as $row) {
            if ($row->state === AgentBackgroundJob::STATE_RUNNING && $row->nextCheckAt !== null && $row->nextCheckAt->getTimestamp() < $overdueBefore->getTimestamp()) {
                $rowCopy = clone $row;
                $agentBackgroundJobs->add($rowCopy);
            }
        }
        return $agentBackgroundJobs;
    }

    protected function findRunningUncheckedJobsPastDeadline(DateTime $now, int $limit): AgentBackgroundJobs
    {
        $agentBackgroundJobs = AgentBackgroundJobs::newInstance();
        foreach ($this->rows as $row) {
            if ($row->state === AgentBackgroundJob::STATE_RUNNING && $row->nextCheckAt === null && $row->deadlineAt->getTimestamp() < $now->getTimestamp()) {
                $rowCopy = clone $row;
                $agentBackgroundJobs->add($rowCopy);
            }
        }
        return $agentBackgroundJobs;
    }

    protected function findJobsByIds(array $agentBackgroundJobIds): AgentBackgroundJobs
    {
        $agentBackgroundJobs = AgentBackgroundJobs::newInstance();
        foreach ($agentBackgroundJobIds as $agentBackgroundJobId) {
            if (isset($this->rows[$agentBackgroundJobId])) {
                $rowCopy = clone $this->rows[$agentBackgroundJobId];
                $agentBackgroundJobs->add($rowCopy);
            }
        }
        return $agentBackgroundJobs;
    }
}
