<?php

declare(strict_types=1);

namespace DDD\Domain\AI\Services\Conversations\Schedules;

use DDD\Domain\AI\Entities\Conversations\AIConversation;
use DDD\Domain\AI\Entities\Conversations\Agent\AgentToolCallProvenance;
use DDD\Domain\AI\Entities\Conversations\Schedules\AIConversationSchedule;
use DDD\Domain\AI\Entities\Conversations\Schedules\AgentScheduleRunPurposeOption;
use DDD\Domain\AI\Entities\Conversations\Schedules\AIConversationScheduleNewestRuns;
use DDD\Domain\AI\Entities\Conversations\Schedules\AIConversationScheduleRunSummaries;
use DDD\Domain\AI\Entities\Conversations\Schedules\AIConversationSchedules;
use DDD\Domain\AI\Entities\Conversations\Schedules\AIConversationScheduleStatus;
use DDD\Domain\AI\Services\Conversations\AIConversationSchedulesService;
use DDD\Domain\AI\Services\Conversations\AIConversationsService;
use DDD\Domain\Common\Entities\Accounts\Account;
use DDD\Infrastructure\Exceptions\BadRequestException;
use DDD\Infrastructure\Exceptions\ForbiddenException;
use DDD\Infrastructure\Exceptions\InternalErrorException;
use DDD\Infrastructure\Exceptions\NotFoundException;
use DDD\Infrastructure\Services\AuthService;
use DDD\Infrastructure\Services\DDDService;
use DDD\Infrastructure\Services\Service;
use DDD\Presentation\Mcp\Client\Agents\AgentTasksMCPPackage;
use DDD\Presentation\Mcp\Client\Agents\Dtos\OneTimeTaskScheduleCreateRequestDto;
use DDD\Presentation\Mcp\Client\Agents\Dtos\RecurringTaskScheduleCreateRequestDto;
use DDD\Presentation\Mcp\Client\Agents\Dtos\TaskScheduleCreateMcpResponseDto;
use DDD\Presentation\Mcp\Client\Agents\Dtos\TaskScheduleDeleteMcpResponseDto;
use DDD\Presentation\Mcp\Client\Agents\Dtos\TaskScheduleIdRequestDto;
use DDD\Presentation\Mcp\Client\Agents\Dtos\TaskScheduleUpdateMcpResponseDto;
use DDD\Presentation\Mcp\Client\Agents\Dtos\TaskScheduleUpdateRequestDto;
use Psr\Cache\InvalidArgumentException;
use ReflectionException;

/**
 * The schedules of ONE account for a settings screen: the account lists its own schedules with their newest run,
 * reads the runs of one, pauses, resumes, runs now, changes and deletes them.
 *
 * Every schedule belongs to one account and to the space of the conversation that created it. A space may be shared
 * by several accounts, its schedules are not: each account handles only the schedules of its own account here.
 *
 * The writes are the agent's own schedule tools ({@see AgentTasksMCPPackage}, the application's class of it),
 * called with a provenance without a conversation: the same validation, transitions and texts as when the agent
 * changes a schedule, and no second copy of that logic. The tools act for the signed-in account, so `$account` of
 * every write is the signed-in account. Every write first loads the schedule under the read rights and checks the
 * account.
 *
 * THE SCHEDULES OF EVERY ACCOUNT. An operator's view lists the schedules of all accounts
 * ({@see self::findSchedulesOfEveryAccount()}), and every read and write of one schedule takes
 * `$includesSchedulesOfOtherAccounts`. It is false by default, and then nothing here reaches a schedule of another
 * account; the caller sets it only after its own check that the signed-in account may administer every account's
 * schedules. A write on another account's schedule runs the same tool as the owner's own change would: the owner is
 * signed in for the call and the signed-in account is restored afterwards, in a `finally`; the change is logged with
 * both accounts.
 */
class AgentScheduleAdministrationService extends Service
{
    /** @var int The most schedules one list returns */
    public const int MAX_LISTED_SCHEDULES = 200;

    /** @var int The most runs one page of a schedule's run history returns */
    public const int MAX_RUNS_PER_PAGE = 50;

    /** @var int The runs of a page when the request names no limit */
    public const int DEFAULT_RUNS_PER_PAGE = 20;

    /** @var string The answer for a schedule that is not one of the account's */
    public const string SCHEDULE_NOT_FOUND_MESSAGE = 'No such scheduled task.';

    /**
     * The account's schedules, newest first, archived ones left out.
     *
     * @param Account $account
     * @return AIConversationSchedules
     */
    public function findSchedulesOfAccount(Account $account): AIConversationSchedules
    {
        $schedulesOfAccount = AIConversationSchedules::newInstance();
        $schedules = $this->getSchedulesService()->findSchedulesForAdmin(accountId: $account->id, limit: static::MAX_LISTED_SCHEDULES);
        foreach ($schedules->getElements() as $schedule) {
            if ($this->isListableScheduleOfAccount($schedule, $account)) {
                $schedulesOfAccount->add($schedule);
            }
        }
        return $schedulesOfAccount;
    }

    /**
     * The schedules of every account, newest first, archived ones left out: the operator's view. Read with the read
     * rights lifted — the caller has checked that the signed-in account may see every account's schedules.
     *
     * @return AIConversationSchedules at most {@see self::MAX_LISTED_SCHEDULES}
     */
    public function findSchedulesOfEveryAccount(): AIConversationSchedules
    {
        DDDService::instance()->deactivateEntityRightsRestrictions();
        try {
            $schedules = $this->getSchedulesService()->findSchedulesForAdmin(limit: static::MAX_LISTED_SCHEDULES);
        } finally {
            DDDService::instance()->restoreEntityRightsRestrictionsStateSnapshot();
        }
        $listedSchedules = AIConversationSchedules::newInstance();
        foreach ($schedules->getElements() as $schedule) {
            if ($schedule->status !== AIConversationScheduleStatus::ARCHIVED) {
                $listedSchedules->add($schedule);
            }
        }
        return $listedSchedules;
    }

    /**
     * The newest run of each of the given schedules, in one read.
     *
     * @param AIConversationSchedules $schedules
     * @return AIConversationScheduleNewestRuns a schedule without a run has no element
     * @throws \Doctrine\DBAL\Exception
     */
    public function findNewestRunsOfSchedules(AIConversationSchedules $schedules): AIConversationScheduleNewestRuns
    {
        $scheduleIds = [];
        foreach ($schedules->getElements() as $schedule) {
            $scheduleIds[] = $schedule->id;
        }
        $newestRuns = new AIConversationScheduleNewestRuns();
        if ($scheduleIds === []) {
            return $newestRuns;
        }
        foreach ($this->getConversationsService()->findNewestScheduleRunSummaryPerSchedule($scheduleIds) as $newestRun) {
            $newestRuns->add($newestRun);
        }
        return $newestRuns;
    }

    /**
     * A schedule of the account by its id, read under the read rights and checked for the account; an archived
     * schedule and a schedule of another account answer like one that does not exist.
     *
     * @param Account $account
     * @param int $scheduleId
     * @param bool $useEntityRegistryCache false after a write: the row is read again
     * @param bool $includesSchedulesOfOtherAccounts true = a schedule of another account is answered too, read with
     *                                               the read rights lifted; only after the caller's own check
     * @return AIConversationSchedule
     * @throws BadRequestException
     * @throws InternalErrorException
     * @throws InvalidArgumentException
     * @throws NotFoundException
     * @throws ReflectionException
     */
    public function findScheduleOfAccount(
        Account $account,
        int $scheduleId,
        bool $useEntityRegistryCache = true,
        bool $includesSchedulesOfOtherAccounts = false
    ): AIConversationSchedule {
        $schedulesService = $this->getSchedulesService();
        $throwErrorsBefore = $schedulesService->disableThrowErrors();
        if ($includesSchedulesOfOtherAccounts) {
            DDDService::instance()->deactivateEntityRightsRestrictions();
        }
        try {
            $schedule = $schedulesService->find($scheduleId, $useEntityRegistryCache);
        } finally {
            if ($includesSchedulesOfOtherAccounts) {
                DDDService::instance()->restoreEntityRightsRestrictionsStateSnapshot();
            }
            $schedulesService->restoreThrowErrors($throwErrorsBefore);
        }
        if (!$schedule instanceof AIConversationSchedule) {
            throw new NotFoundException(static::SCHEDULE_NOT_FOUND_MESSAGE);
        }
        $isListable = $includesSchedulesOfOtherAccounts
            ? $schedule->status !== AIConversationScheduleStatus::ARCHIVED
            : $this->isListableScheduleOfAccount($schedule, $account);
        if (!$isListable) {
            throw new NotFoundException(static::SCHEDULE_NOT_FOUND_MESSAGE);
        }
        return $schedule;
    }

    /**
     * The runs of one schedule of the account, newest first, keyset-paged.
     *
     * @param Account $account
     * @param int $scheduleId
     * @param int|null $limit null = {@see self::DEFAULT_RUNS_PER_PAGE}; at most {@see self::MAX_RUNS_PER_PAGE}
     * @param int|null $beforeConversationId only runs older than this run conversation
     * @param bool $includesSchedulesOfOtherAccounts true = also the runs of another account's schedule (see the class)
     * @return AIConversationScheduleRunSummaries
     * @throws BadRequestException
     * @throws InternalErrorException
     * @throws InvalidArgumentException
     * @throws NotFoundException
     * @throws ReflectionException
     * @throws \Doctrine\DBAL\Exception
     */
    public function findRunsOfSchedule(
        Account $account,
        int $scheduleId,
        ?int $limit,
        ?int $beforeConversationId,
        bool $includesSchedulesOfOtherAccounts = false
    ): AIConversationScheduleRunSummaries {
        $schedule = $this->findScheduleOfAccount($account, $scheduleId, true, $includesSchedulesOfOtherAccounts);
        $runSummaries = new AIConversationScheduleRunSummaries();
        $storedRunSummaries = $this->getConversationsService()->findScheduleRunSummaries(
            $schedule->id,
            max(1, min(static::MAX_RUNS_PER_PAGE, $limit ?? static::DEFAULT_RUNS_PER_PAGE)),
            $beforeConversationId
        );
        foreach ($storedRunSummaries as $runSummary) {
            $runSummaries->add($runSummary);
        }
        return $runSummaries;
    }

    /**
     * Pauses an active recurring schedule of the account.
     *
     * @param Account $account the signed-in account
     * @param int $scheduleId
     * @param bool $includesSchedulesOfOtherAccounts true = also a schedule of another account (see the class)
     * @return TaskScheduleUpdateMcpResponseDto
     * @throws BadRequestException
     * @throws ForbiddenException
     * @throws InternalErrorException
     * @throws InvalidArgumentException
     * @throws NotFoundException
     * @throws ReflectionException
     */
    public function pauseSchedule(Account $account, int $scheduleId, bool $includesSchedulesOfOtherAccounts = false): TaskScheduleUpdateMcpResponseDto
    {
        $schedule = $this->findScheduleOfAccount($account, $scheduleId, true, $includesSchedulesOfOtherAccounts);
        $signedInAccount = AuthService::instance()->getAccount();
        $this->signInOwnerOfScheduleOfOtherAccount($schedule, $account, 'pause');
        try {
            return $this->getScheduleTools()->pauseTaskSchedule($this->buildScheduleIdRequest($scheduleId), $this->getSchedulesService(), $this->buildProvenanceOfSettingsCall());
        } finally {
            AuthService::instance()->setAccount($signedInAccount);
        }
    }

    /**
     * Resumes a paused schedule of the account; the next firing is computed from now.
     *
     * @param Account $account the signed-in account
     * @param int $scheduleId
     * @param bool $includesSchedulesOfOtherAccounts true = also a schedule of another account (see the class)
     * @return TaskScheduleUpdateMcpResponseDto
     * @throws BadRequestException
     * @throws ForbiddenException
     * @throws InternalErrorException
     * @throws InvalidArgumentException
     * @throws NotFoundException
     * @throws ReflectionException
     */
    public function resumeSchedule(Account $account, int $scheduleId, bool $includesSchedulesOfOtherAccounts = false): TaskScheduleUpdateMcpResponseDto
    {
        $schedule = $this->findScheduleOfAccount($account, $scheduleId, true, $includesSchedulesOfOtherAccounts);
        $signedInAccount = AuthService::instance()->getAccount();
        $this->signInOwnerOfScheduleOfOtherAccount($schedule, $account, 'resume');
        try {
            return $this->getScheduleTools()->resumeTaskSchedule($this->buildScheduleIdRequest($scheduleId), $this->getSchedulesService(), $this->buildProvenanceOfSettingsCall());
        } finally {
            AuthService::instance()->setAccount($signedInAccount);
        }
    }

    /**
     * Deletes a schedule of the account by the archive policy (never ran: gone; recurring with runs: archived, the
     * runs stay readable; one-time that ran: kept as history).
     *
     * @param Account $account the signed-in account
     * @param int $scheduleId
     * @param bool $includesSchedulesOfOtherAccounts true = also a schedule of another account (see the class)
     * @return TaskScheduleDeleteMcpResponseDto
     * @throws BadRequestException
     * @throws ForbiddenException
     * @throws InternalErrorException
     * @throws InvalidArgumentException
     * @throws NotFoundException
     * @throws ReflectionException
     */
    public function deleteSchedule(Account $account, int $scheduleId, bool $includesSchedulesOfOtherAccounts = false): TaskScheduleDeleteMcpResponseDto
    {
        $schedule = $this->findScheduleOfAccount($account, $scheduleId, true, $includesSchedulesOfOtherAccounts);
        $signedInAccount = AuthService::instance()->getAccount();
        $this->signInOwnerOfScheduleOfOtherAccount($schedule, $account, 'delete');
        try {
            return $this->getScheduleTools()->deleteTaskSchedule($this->buildScheduleIdRequest($scheduleId), $this->getSchedulesService(), $this->buildProvenanceOfSettingsCall());
        } finally {
            AuthService::instance()->setAccount($signedInAccount);
        }
    }

    /**
     * Changes a schedule of the account in place (the agent's update tool: a cron for a recurring schedule, a local
     * moment for a one-time task that has not run).
     *
     * @param Account $account the signed-in account
     * @param TaskScheduleUpdateRequestDto $taskScheduleUpdateRequestDto
     * @param bool $includesSchedulesOfOtherAccounts true = also a schedule of another account (see the class)
     * @return TaskScheduleUpdateMcpResponseDto
     * @throws BadRequestException
     * @throws ForbiddenException
     * @throws InternalErrorException
     * @throws InvalidArgumentException
     * @throws NotFoundException
     * @throws ReflectionException
     */
    public function updateSchedule(
        Account $account,
        TaskScheduleUpdateRequestDto $taskScheduleUpdateRequestDto,
        bool $includesSchedulesOfOtherAccounts = false
    ): TaskScheduleUpdateMcpResponseDto {
        $schedule = $this->findScheduleOfAccount($account, $taskScheduleUpdateRequestDto->scheduleId ?? 0, true, $includesSchedulesOfOtherAccounts);
        $signedInAccount = AuthService::instance()->getAccount();
        $this->signInOwnerOfScheduleOfOtherAccount($schedule, $account, 'update');
        try {
            return $this->getScheduleTools()->updateTaskSchedule($taskScheduleUpdateRequestDto, $this->getSchedulesService(), $this->buildProvenanceOfSettingsCall());
        } finally {
            AuthService::instance()->setAccount($signedInAccount);
        }
    }

    /**
     * Fires a recurring active schedule of the account now, within the manual-run limit; the run is a conversation of
     * its own.
     *
     * @param Account $account
     * @param int $scheduleId
     * @param bool $includesSchedulesOfOtherAccounts true = also a schedule of another account (see the class)
     * @return AIConversation|null the run conversation; null when the occurrence was claimed meanwhile
     * @throws BadRequestException
     * @throws ForbiddenException
     * @throws InternalErrorException
     * @throws InvalidArgumentException
     * @throws NotFoundException
     * @throws ReflectionException
     */
    public function runScheduleNow(Account $account, int $scheduleId, bool $includesSchedulesOfOtherAccounts = false): ?AIConversation
    {
        $schedule = $this->findScheduleOfAccount($account, $scheduleId, true, $includesSchedulesOfOtherAccounts);
        if ($includesSchedulesOfOtherAccounts && !$this->isListableScheduleOfAccount($schedule, $account)) {
            $this->logAdministrationOfScheduleOfOtherAccount($schedule, $account, 'run now');
        }
        $schedulesService = $this->getSchedulesService();
        $schedulesService->assertScheduleMayRunNow($schedule);
        return $schedulesService->fireScheduleNow($schedule);
    }

    /**
     * Creates a RECURRING scheduled task of the signed-in account from a settings screen (the owner's form): the
     * agent's own tool with a provenance without a conversation, so the same limits, validation and texts apply. Like
     * every new task it is saved as a DRAFT of its order (PENDING_APPROVAL, the proposed permissions as PROPOSED rows)
     * and runs only after its owner approved exactly that draft (`approve` with the draft hash the screen showed).
     *
     * @param RecurringTaskScheduleCreateRequestDto $recurringTaskScheduleCreateRequestDto task, title, cron, zone,
     *                                                                                    done criteria, limit, place
     *                                                                                    (`agentSpaceId`) and permissions
     * @return TaskScheduleCreateMcpResponseDto
     * @throws BadRequestException
     * @throws ForbiddenException
     */
    public function createRecurringSchedule(RecurringTaskScheduleCreateRequestDto $recurringTaskScheduleCreateRequestDto): TaskScheduleCreateMcpResponseDto
    {
        return $this->getScheduleTools()->createRecurringTaskSchedule(
            $recurringTaskScheduleCreateRequestDto,
            $this->getSchedulesService(),
            $this->buildProvenanceOfSettingsCall()
        );
    }

    /**
     * Creates a ONE-TIME scheduled task of the signed-in account from a settings screen; saved as a draft of its order
     * like {@see self::createRecurringSchedule()}.
     *
     * @param OneTimeTaskScheduleCreateRequestDto $oneTimeTaskScheduleCreateRequestDto
     * @return TaskScheduleCreateMcpResponseDto
     * @throws BadRequestException
     * @throws ForbiddenException
     */
    public function createOneTimeSchedule(OneTimeTaskScheduleCreateRequestDto $oneTimeTaskScheduleCreateRequestDto): TaskScheduleCreateMcpResponseDto
    {
        return $this->getScheduleTools()->scheduleOneTimeTask(
            $oneTimeTaskScheduleCreateRequestDto,
            $this->getSchedulesService(),
            $this->buildProvenanceOfSettingsCall()
        );
    }

    /**
     * Sets or removes the cost cap of each run of a schedule of the account ({@see AIConversationSchedule::$perRunCostCapUsd}).
     * The cap is no part of the approved order (it only narrows what a run may spend), so it changes no approval.
     *
     * @param Account $account the signed-in account
     * @param int $scheduleId
     * @param float|null $perRunCostCapUsd the cap in US dollars; null or 0 = no cap of its own (the plan-adaptive default)
     * @param bool $includesSchedulesOfOtherAccounts true = also a schedule of another account (see the class)
     * @return void
     * @throws BadRequestException for a negative cap or a schedule that can no longer be changed
     * @throws NotFoundException
     */
    public function setPerRunCostCapOfSchedule(Account $account, int $scheduleId, ?float $perRunCostCapUsd, bool $includesSchedulesOfOtherAccounts = false): void
    {
        if ($perRunCostCapUsd !== null && $perRunCostCapUsd < 0) {
            throw new BadRequestException('The cost cap of a run is 0 (none) or more.');
        }
        $schedule = $this->findScheduleOfAccount($account, $scheduleId, false, $includesSchedulesOfOtherAccounts);
        $schedulesService = $this->getSchedulesService();
        $schedulesService->assertScheduleMayBeEdited($schedule);
        if ($includesSchedulesOfOtherAccounts && !$this->isListableScheduleOfAccount($schedule, $account)) {
            $this->logAdministrationOfScheduleOfOtherAccount($schedule, $account, 'cost cap');
        }
        $schedule->perRunCostCapUsd = $perRunCostCapUsd !== null && $perRunCostCapUsd > 0 ? round($perRunCostCapUsd, 2) : null;
        $schedule->updatePartialIgnoringRights('perRunCostCapUsd');
    }

    /**
     * The run purposes the owner's form offers, the default (`Schedule.Run`) first, each with the permissions it
     * proposes: for a new task of `$account` (no `$scheduleId`; the space of the new task is not known yet, so the
     * plan of a space is checked again when the task is created), or for one stored task (its own space and owner).
     *
     * @param Account $account the signed-in account
     * @param int|null $scheduleId the stored task; null = a new task
     * @param bool $includesSchedulesOfOtherAccounts true = also a schedule of another account (see the class)
     * @return AgentScheduleRunPurposeOption[]
     * @throws BadRequestException
     * @throws InternalErrorException
     * @throws InvalidArgumentException
     * @throws NotFoundException
     * @throws ReflectionException
     */
    public function findRunPurposeOptions(Account $account, ?int $scheduleId, bool $includesSchedulesOfOtherAccounts = false): array
    {
        $schedulesService = $this->getSchedulesService();
        if ($scheduleId !== null) {
            $schedule = $this->findScheduleOfAccount($account, $scheduleId, true, $includesSchedulesOfOtherAccounts);
            $allowedPurposes = $schedulesService->findPurposesAllowedForRunsOfStoredSchedule($schedule);
        } else {
            $schedule = AIConversationSchedule::newInstance();
            $schedule->accountId = (int)$account->id;
            $allowedPurposes = $schedulesService->findPurposesAllowedForScheduleRuns($schedule, null);
        }
        // the tasks a purpose of one task at a time is checked against: the scope of a stored task, else the account's own
        $schedulesInScope = $scheduleId !== null
            ? $schedulesService->findSchedulesInScopeOfStoredSchedule($schedule)
            : $this->findSchedulesOfAccount($account);
        $runPurposeOptions = [];
        foreach ($allowedPurposes as $aIConversationPurpose) {
            $agentScheduleRunPurposeOption = AgentScheduleRunPurposeOption::forPurpose($aIConversationPurpose, $schedule);
            $existingSchedule = $schedulesService->findScheduleHoldingTheSingleActivePurpose($schedule, $schedulesInScope, (string)$aIConversationPurpose->name);
            if ($existingSchedule !== null) {
                $agentScheduleRunPurposeOption->existingScheduleId = (int)$existingSchedule->id;
                $agentScheduleRunPurposeOption->existingScheduleLabel = $existingSchedule->getOwnerFacingLabel();
            }
            $runPurposeOptions[] = $agentScheduleRunPurposeOption;
        }
        return $runPurposeOptions;
    }

    /**
     * Whether a schedule is one the account handles here: its own, and not archived.
     *
     * @param AIConversationSchedule $schedule
     * @param Account $account
     * @return bool
     */
    protected function isListableScheduleOfAccount(AIConversationSchedule $schedule, Account $account): bool
    {
        // compared by value: both ids come from the database
        return isset($account->id)
            && ($schedule->accountId ?? null) == $account->id
            && $schedule->status !== AIConversationScheduleStatus::ARCHIVED;
    }

    /**
     * Signs in the owner of a schedule of another account for the tool call that follows, and logs who administers
     * whose schedule; does nothing for a schedule of the account itself. The caller restores the signed-in account in
     * a `finally`.
     *
     * @param AIConversationSchedule $schedule
     * @param Account $account the signed-in account
     * @param string $operation the operation in a word, for the log line
     * @return void
     * @throws NotFoundException when the owner of the schedule does not exist any more
     * @throws BadRequestException
     * @throws InternalErrorException
     * @throws InvalidArgumentException
     * @throws ReflectionException
     */
    protected function signInOwnerOfScheduleOfOtherAccount(AIConversationSchedule $schedule, Account $account, string $operation): void
    {
        if ($this->isListableScheduleOfAccount($schedule, $account)) {
            return;
        }
        $ownerAccount = $this->findOwnerAccountOfSchedule($schedule);
        if (!$ownerAccount instanceof Account) {
            throw new NotFoundException(static::SCHEDULE_NOT_FOUND_MESSAGE);
        }
        $this->logAdministrationOfScheduleOfOtherAccount($schedule, $account, $operation);
        AuthService::instance()->setAccount($ownerAccount);
    }

    /**
     * The account a schedule belongs to, read with the read rights lifted (the signed-in account administers a
     * schedule that is not its own).
     *
     * @param AIConversationSchedule $schedule
     * @return Account|null null when the schedule names no account or the account does not exist any more
     * @throws BadRequestException
     * @throws InternalErrorException
     * @throws InvalidArgumentException
     * @throws ReflectionException
     */
    protected function findOwnerAccountOfSchedule(AIConversationSchedule $schedule): ?Account
    {
        $ownerAccountId = $schedule->accountId ?? null;
        if ($ownerAccountId === null) {
            return null;
        }
        DDDService::instance()->deactivateEntityRightsRestrictions();
        try {
            $ownerAccount = Account::getService()->find($ownerAccountId);
        } finally {
            DDDService::instance()->restoreEntityRightsRestrictionsStateSnapshot();
        }
        return $ownerAccount instanceof Account ? $ownerAccount : null;
    }

    /**
     * @param AIConversationSchedule $schedule
     * @param Account $account the signed-in account
     * @param string $operation
     * @return void
     */
    protected function logAdministrationOfScheduleOfOtherAccount(AIConversationSchedule $schedule, Account $account, string $operation): void
    {
        DDDService::instance()->getLogger()->info(
            'AgentScheduleAdministrationService: account ' . ($account->id ?? '?') . " runs '{$operation}' on schedule " . ($schedule->id ?? '?')
            . ' of account ' . ($schedule->accountId ?? '?')
        );
    }

    /**
     * The provenance of a call from a settings screen: no conversation (the tools act for the signed-in account), no
     * schedule (the guard against a scheduled run administering schedules lets it through).
     *
     * @return AgentToolCallProvenance
     */
    protected function buildProvenanceOfSettingsCall(): AgentToolCallProvenance
    {
        $agentToolCallProvenance = new AgentToolCallProvenance();
        // the form shows the defaults of a purpose's schedule offer and sends what the owner kept: the tool adds none
        $agentToolCallProvenance->appliesScheduleRunOfferDefaults = false;
        return $agentToolCallProvenance;
    }

    protected function buildScheduleIdRequest(int $scheduleId): TaskScheduleIdRequestDto
    {
        $taskScheduleIdRequestDto = new TaskScheduleIdRequestDto();
        $taskScheduleIdRequestDto->scheduleId = $scheduleId;
        return $taskScheduleIdRequestDto;
    }

    /**
     * The agent's schedule tools: the application's class of the package when it has one.
     *
     * @return AgentTasksMCPPackage
     */
    protected function getScheduleTools(): AgentTasksMCPPackage
    {
        /** @var class-string<AgentTasksMCPPackage> $scheduleToolsClass */
        $scheduleToolsClass = DDDService::instance()->getContainerServiceClassNameForClass(AgentTasksMCPPackage::class) ?? AgentTasksMCPPackage::class;
        return new $scheduleToolsClass();
    }

    protected function getSchedulesService(): AIConversationSchedulesService
    {
        /** @var AIConversationSchedulesService $aIConversationSchedulesService */
        $aIConversationSchedulesService = DDDService::instance()->getService(AIConversationSchedulesService::class);
        return $aIConversationSchedulesService;
    }

    protected function getConversationsService(): AIConversationsService
    {
        /** @var AIConversationsService $aIConversationsService */
        $aIConversationsService = DDDService::instance()->getService(AIConversationsService::class);
        return $aIConversationsService;
    }
}
