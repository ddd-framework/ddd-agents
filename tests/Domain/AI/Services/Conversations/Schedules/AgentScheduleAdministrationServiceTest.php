<?php

declare(strict_types=1);

namespace DDD\Tests\Agents\Domain\AI\Services\Conversations\Schedules;

use DDD\Domain\AI\Entities\Conversations\AIConversation;
use DDD\Domain\AI\Entities\Conversations\Schedules\AIConversationSchedule;
use DDD\Domain\AI\Entities\Conversations\Schedules\AIConversationScheduleStatus;
use DDD\Domain\AI\Services\Conversations\Schedules\AgentScheduleAdministrationService;
use DDD\Domain\Common\Entities\Accounts\Account;
use DDD\Infrastructure\Exceptions\BadRequestException;
use DDD\Infrastructure\Exceptions\NotFoundException;
use DDD\Infrastructure\Services\AuthService;
use DDD\Presentation\Mcp\Client\Agents\Dtos\TaskScheduleUpdateRequestDto;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * The schedule administration behind the admin endpoints: an account handles only its own schedules that are not
 * archived, every write goes through the agent's schedule tools as a call outside of a conversation, and a manual run
 * passes the run-now rule first. A schedule of another account is reached only when the caller says it may be (the
 * operator's view): its writes run as its owner and are logged.
 */
class AgentScheduleAdministrationServiceTest extends TestCase
{
    protected const int ACCOUNT_ID = 40;
    protected const int OWN_SCHEDULE_ID = 1;
    protected const int ARCHIVED_SCHEDULE_ID = 2;
    protected const int FOREIGN_SCHEDULE_ID = 3;

    protected ScheduleAdministrationServiceWithScriptedCollaboratorsDouble $administrationService;

    protected Account $account;

    protected function setUp(): void
    {
        $schedulesService = new SchedulesServiceWithScriptedSchedulesDouble();
        $schedulesService->storedSchedulesById = [
            self::OWN_SCHEDULE_ID => $this->buildSchedule(self::OWN_SCHEDULE_ID, self::ACCOUNT_ID, AIConversationScheduleStatus::ACTIVE),
            self::ARCHIVED_SCHEDULE_ID => $this->buildSchedule(self::ARCHIVED_SCHEDULE_ID, self::ACCOUNT_ID, AIConversationScheduleStatus::ARCHIVED),
            self::FOREIGN_SCHEDULE_ID => $this->buildSchedule(self::FOREIGN_SCHEDULE_ID, 41, AIConversationScheduleStatus::ACTIVE),
        ];
        $this->administrationService = new ScheduleAdministrationServiceWithScriptedCollaboratorsDouble(
            $schedulesService,
            new ConversationsServiceRecordingScheduleRunReadsDouble(),
            new ScheduleToolsRecordingCallsDouble()
        );
        $this->account = new Account();
        $this->account->id = self::ACCOUNT_ID;
    }

    public function testTheListHoldsTheAccountsOwnSchedulesWithoutArchivedOnes(): void
    {
        $schedules = $this->administrationService->findSchedulesOfAccount($this->account);

        self::assertSame([self::OWN_SCHEDULE_ID], array_map(static fn(AIConversationSchedule $schedule): int|string|null => $schedule->id, $schedules->getElements()));
        self::assertSame(self::ACCOUNT_ID, $this->administrationService->scriptedSchedulesService->listReadArguments['accountId'] ?? null);
        self::assertSame(AgentScheduleAdministrationService::MAX_LISTED_SCHEDULES, $this->administrationService->scriptedSchedulesService->listReadArguments['limit'] ?? null);
    }

    public function testTheNewestRunsAreReadOnceForAllSchedulesAndNotAtAllForNone(): void
    {
        $schedules = $this->administrationService->findSchedulesOfAccount($this->account);
        $this->administrationService->findNewestRunsOfSchedules($schedules);
        self::assertSame([self::OWN_SCHEDULE_ID], $this->administrationService->scriptedConversationsService->newestRunReadScheduleIds);

        $this->administrationService->scriptedConversationsService->newestRunReadScheduleIds = null;
        $this->administrationService->scriptedSchedulesService->storedSchedulesById = [];
        self::assertSame([], $this->administrationService->findNewestRunsOfSchedules($this->administrationService->findSchedulesOfAccount($this->account))->getElements());
        self::assertNull($this->administrationService->scriptedConversationsService->newestRunReadScheduleIds, 'no schedule, no read');
    }

    /** @return array<string, array{0: int}> */
    public static function schedulesTheAccountDoesNotHandle(): array
    {
        return [
            'an archived schedule of the account' => [self::ARCHIVED_SCHEDULE_ID],
            'a schedule of another account' => [self::FOREIGN_SCHEDULE_ID],
            'a schedule that does not exist' => [999],
        ];
    }

    #[DataProvider('schedulesTheAccountDoesNotHandle')]
    public function testAScheduleTheAccountDoesNotHandleAnswersLikeOneThatDoesNotExist(int $scheduleId): void
    {
        $refusedOperations = [];
        $operations = [
            'find' => fn() => $this->administrationService->findScheduleOfAccount($this->account, $scheduleId),
            'runs' => fn() => $this->administrationService->findRunsOfSchedule($this->account, $scheduleId, null, null),
            'pause' => fn() => $this->administrationService->pauseSchedule($this->account, $scheduleId),
            'resume' => fn() => $this->administrationService->resumeSchedule($this->account, $scheduleId),
            'delete' => fn() => $this->administrationService->deleteSchedule($this->account, $scheduleId),
            'update' => fn() => $this->administrationService->updateSchedule($this->account, $this->buildUpdateRequest($scheduleId)),
            'runNow' => fn() => $this->administrationService->runScheduleNow($this->account, $scheduleId),
        ];
        foreach ($operations as $operationName => $operation) {
            try {
                $operation();
            } catch (NotFoundException $notFoundException) {
                self::assertSame(AgentScheduleAdministrationService::SCHEDULE_NOT_FOUND_MESSAGE, $notFoundException->getMessage());
                $refusedOperations[] = $operationName;
            }
        }

        self::assertSame(array_keys($operations), $refusedOperations);
        self::assertSame([], $this->administrationService->scriptedScheduleTools->calls, 'no tool was called');
        self::assertSame([], $this->administrationService->scriptedSchedulesService->firedScheduleIds);
        self::assertNull($this->administrationService->scriptedConversationsService->runsReadArguments);
    }

    public function testTheLookupLeavesTheThrowErrorsSwitchOfTheSharedServiceAsItWas(): void
    {
        $this->administrationService->scriptedSchedulesService->throwErrors = true;

        $this->administrationService->findScheduleOfAccount($this->account, self::OWN_SCHEDULE_ID);

        self::assertTrue($this->administrationService->scriptedSchedulesService->throwErrors);
    }

    public function testEveryWriteGoesThroughTheScheduleToolsAsACallOutsideOfAConversation(): void
    {
        $this->administrationService->pauseSchedule($this->account, self::OWN_SCHEDULE_ID);
        $this->administrationService->resumeSchedule($this->account, self::OWN_SCHEDULE_ID);
        $this->administrationService->updateSchedule($this->account, $this->buildUpdateRequest(self::OWN_SCHEDULE_ID));
        $deleteResponse = $this->administrationService->deleteSchedule($this->account, self::OWN_SCHEDULE_ID);

        self::assertSame(
            [
                ['tool' => 'pauseTaskSchedule', 'scheduleId' => self::OWN_SCHEDULE_ID, 'hasConversation' => false],
                ['tool' => 'resumeTaskSchedule', 'scheduleId' => self::OWN_SCHEDULE_ID, 'hasConversation' => false],
                ['tool' => 'updateTaskSchedule', 'scheduleId' => self::OWN_SCHEDULE_ID, 'hasConversation' => false, 'title' => 'A new title'],
                ['tool' => 'deleteTaskSchedule', 'scheduleId' => self::OWN_SCHEDULE_ID, 'hasConversation' => false],
            ],
            $this->administrationService->scriptedScheduleTools->calls
        );
        self::assertSame(AIConversationSchedule::DELETE_ACTION_ARCHIVE, $deleteResponse->actionTaken);
    }

    /** @return array<string, array{0: int|null, 1: int}> */
    public static function runPageSizes(): array
    {
        return [
            'no size asked' => [null, AgentScheduleAdministrationService::DEFAULT_RUNS_PER_PAGE],
            'a size within the limit' => [7, 7],
            'a size above the limit' => [5000, AgentScheduleAdministrationService::MAX_RUNS_PER_PAGE],
            'a size below one' => [0, 1],
        ];
    }

    #[DataProvider('runPageSizes')]
    public function testTheRunsOfAScheduleAreReadInPagesOfABoundedSize(?int $askedLimit, int $expectedLimit): void
    {
        $this->administrationService->findRunsOfSchedule($this->account, self::OWN_SCHEDULE_ID, $askedLimit, 880);

        self::assertSame(
            ['scheduleId' => self::OWN_SCHEDULE_ID, 'limit' => $expectedLimit, 'beforeConversationId' => 880],
            $this->administrationService->scriptedConversationsService->runsReadArguments
        );
    }

    public function testAManualRunFiresTheScheduleAndAnswersItsRunConversation(): void
    {
        $runConversation = new AIConversation();
        $runConversation->id = 7001;
        $this->administrationService->scriptedSchedulesService->runConversationOfAFiring = $runConversation;

        self::assertSame($runConversation, $this->administrationService->runScheduleNow($this->account, self::OWN_SCHEDULE_ID));
        self::assertSame([self::OWN_SCHEDULE_ID], $this->administrationService->scriptedSchedulesService->firedScheduleIds);
    }

    public function testAManualRunTheRunNowRuleRefusesFiresNothing(): void
    {
        $this->administrationService->scriptedSchedulesService->doesRunNowRuleRefuse = true;

        try {
            $this->administrationService->runScheduleNow($this->account, self::OWN_SCHEDULE_ID);
            self::fail('the run-now rule refuses');
        } catch (BadRequestException) {
            self::assertSame([], $this->administrationService->scriptedSchedulesService->firedScheduleIds);
        }
    }

    public function testTheListOfEveryAccountHoldsEveryAccountsSchedulesWithoutArchivedOnes(): void
    {
        $schedules = $this->administrationService->findSchedulesOfEveryAccount();

        self::assertSame(
            [self::OWN_SCHEDULE_ID, self::FOREIGN_SCHEDULE_ID],
            array_map(static fn(AIConversationSchedule $schedule): int|string|null => $schedule->id, $schedules->getElements())
        );
        self::assertNull($this->administrationService->scriptedSchedulesService->listReadArguments['accountId'] ?? null, 'no account narrows the read');
        self::assertSame(AgentScheduleAdministrationService::MAX_LISTED_SCHEDULES, $this->administrationService->scriptedSchedulesService->listReadArguments['limit'] ?? null);
    }

    public function testAScheduleOfAnotherAccountIsReachedOnlyWhenTheCallerSaysItMayBe(): void
    {
        $foreignSchedule = $this->administrationService->findScheduleOfAccount($this->account, self::FOREIGN_SCHEDULE_ID, true, true);
        self::assertSame(self::FOREIGN_SCHEDULE_ID, $foreignSchedule->id);

        $this->administrationService->findRunsOfSchedule($this->account, self::FOREIGN_SCHEDULE_ID, null, null, true);
        self::assertSame(self::FOREIGN_SCHEDULE_ID, $this->administrationService->scriptedConversationsService->runsReadArguments['scheduleId'] ?? null);

        foreach ([self::ARCHIVED_SCHEDULE_ID, 999] as $scheduleId) {
            try {
                $this->administrationService->findScheduleOfAccount($this->account, $scheduleId, true, true);
                self::fail('an archived schedule and one that does not exist stay unknown for every caller');
            } catch (NotFoundException $notFoundException) {
                self::assertSame(AgentScheduleAdministrationService::SCHEDULE_NOT_FOUND_MESSAGE, $notFoundException->getMessage());
            }
        }
    }

    public function testAWriteOnAnotherAccountsScheduleRunsAsItsOwnerAndPutsTheSignedInAccountBack(): void
    {
        $ownerAccount = new Account();
        $ownerAccount->id = 41;
        $this->administrationService->storedAccountsById = [41 => $ownerAccount];
        $signedInBefore = AuthService::instance()->getAccount();
        AuthService::instance()->setAccount($this->account);
        try {
            $this->administrationService->pauseSchedule($this->account, self::FOREIGN_SCHEDULE_ID, true);
            $this->administrationService->resumeSchedule($this->account, self::FOREIGN_SCHEDULE_ID, true);
            $this->administrationService->updateSchedule($this->account, $this->buildUpdateRequest(self::FOREIGN_SCHEDULE_ID), true);
            $this->administrationService->deleteSchedule($this->account, self::FOREIGN_SCHEDULE_ID, true);
            // a schedule of the account itself: nobody else is signed in for it, nothing is logged
            $this->administrationService->pauseSchedule($this->account, self::OWN_SCHEDULE_ID, true);

            self::assertSame([41, 41, 41, 41, self::ACCOUNT_ID], $this->administrationService->scriptedScheduleTools->signedInAccountIdsOfCalls);
            self::assertSame($this->account, AuthService::instance()->getAccount(), 'the signed-in account is back after each write');
            self::assertSame(
                ['40 pause 3 of 41', '40 resume 3 of 41', '40 update 3 of 41', '40 delete 3 of 41'],
                $this->administrationService->loggedAdministrationsOfOtherAccounts
            );

            $this->administrationService->runScheduleNow($this->account, self::FOREIGN_SCHEDULE_ID, true);
            self::assertSame([self::FOREIGN_SCHEDULE_ID], $this->administrationService->scriptedSchedulesService->firedScheduleIds);
            self::assertContains('40 run now 3 of 41', $this->administrationService->loggedAdministrationsOfOtherAccounts);
        } finally {
            AuthService::instance()->setAccount($signedInBefore);
        }
    }

    public function testAWriteOnAScheduleWhoseOwnerIsGoneChangesNothing(): void
    {
        $signedInBefore = AuthService::instance()->getAccount();
        AuthService::instance()->setAccount($this->account);
        try {
            $this->administrationService->pauseSchedule($this->account, self::FOREIGN_SCHEDULE_ID, true);
            self::fail('the owner of the schedule does not exist');
        } catch (NotFoundException) {
            self::assertSame([], $this->administrationService->scriptedScheduleTools->calls);
            self::assertSame($this->account, AuthService::instance()->getAccount());
        } finally {
            AuthService::instance()->setAccount($signedInBefore);
        }
    }

    protected function buildSchedule(int $scheduleId, int $accountId, string $status): AIConversationSchedule
    {
        $schedule = new AIConversationSchedule();
        $schedule->id = $scheduleId;
        $schedule->accountId = $accountId;
        $schedule->status = $status;
        return $schedule;
    }

    protected function buildUpdateRequest(int $scheduleId): TaskScheduleUpdateRequestDto
    {
        $taskScheduleUpdateRequestDto = new TaskScheduleUpdateRequestDto();
        $taskScheduleUpdateRequestDto->scheduleId = $scheduleId;
        $taskScheduleUpdateRequestDto->title = 'A new title';
        return $taskScheduleUpdateRequestDto;
    }
}
