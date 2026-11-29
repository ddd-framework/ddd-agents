<?php

declare(strict_types=1);

namespace DDD\Tests\Agents\Presentation\Api\Admin\Schedules;

use DDD\Domain\AI\Entities\Conversations\Schedules\AIConversationSchedule;
use DDD\Domain\AI\Entities\Conversations\Schedules\AIConversationScheduleStatus;
use DDD\Domain\Common\Entities\Accounts\Account;
use DDD\Infrastructure\Exceptions\BadRequestException;
use DDD\Infrastructure\Exceptions\ForbiddenException;
use DDD\Infrastructure\Exceptions\NotFoundException;
use DDD\Presentation\Api\Admin\Schedules\Dtos\AdminAgentScheduleIdRequestDto;
use DDD\Presentation\Api\Admin\Schedules\Dtos\AdminAgentScheduleRunsGetRequestDto;
use DDD\Presentation\Api\Admin\Schedules\Dtos\AdminAgentSchedulesGetRequestDto;
use DDD\Presentation\Api\Admin\Schedules\Dtos\AdminAgentScheduleUpdatePostRequestDto;
use DDD\Tests\Agents\Domain\AI\Services\Conversations\Schedules\ConversationsServiceRecordingScheduleRunReadsDouble;
use DDD\Tests\Agents\Domain\AI\Services\Conversations\Schedules\ScheduleAdministrationServiceWithScriptedCollaboratorsDouble;
use DDD\Tests\Agents\Domain\AI\Services\Conversations\Schedules\SchedulesServiceWithScriptedSchedulesDouble;
use DDD\Tests\Agents\Domain\AI\Services\Conversations\Schedules\ScheduleToolsRecordingCallsDouble;
use DDD\Tests\Agents\Support\IntegrationTestCase;
use PHPUnit\Framework\Attributes\DataProvider;
use ReflectionClass;

/**
 * Whose schedules the schedule routes reach ({@see \DDD\Presentation\Api\Admin\Schedules\AdminAgentSchedulesTrait}):
 * by default the signed-in account's own, exactly as before the list of every account existed — `scope=all` is
 * refused and a schedule of another account stays unknown on every route; with the application's go
 * (`isAgentSchedulesFleetViewAllowed()`) the list holds every account's schedules with their owner and the routes of
 * one schedule reach it.
 */
class AdminAgentSchedulesFleetScopeTest extends IntegrationTestCase
{
    protected const int SIGNED_IN_ACCOUNT_ID = 40;
    protected const int OTHER_ACCOUNT_ID = 41;
    protected const int OWN_SCHEDULE_ID = 1;
    protected const int FOREIGN_SCHEDULE_ID = 3;

    protected AgentSchedulesControllerWithSwitchesDouble $controller;

    protected ScheduleAdministrationServiceWithScriptedCollaboratorsDouble $administrationService;

    protected function setUp(): void
    {
        $schedulesService = new SchedulesServiceWithScriptedSchedulesDouble();
        $schedulesService->storedSchedulesById = [
            self::OWN_SCHEDULE_ID => $this->buildSchedule(self::OWN_SCHEDULE_ID, self::SIGNED_IN_ACCOUNT_ID),
            self::FOREIGN_SCHEDULE_ID => $this->buildSchedule(self::FOREIGN_SCHEDULE_ID, self::OTHER_ACCOUNT_ID),
        ];
        $this->administrationService = new ScheduleAdministrationServiceWithScriptedCollaboratorsDouble(
            $schedulesService,
            new ConversationsServiceRecordingScheduleRunReadsDouble(),
            new ScheduleToolsRecordingCallsDouble()
        );
        $ownerAccount = new Account();
        $ownerAccount->id = self::OTHER_ACCOUNT_ID;
        $this->administrationService->storedAccountsById = [self::OTHER_ACCOUNT_ID => $ownerAccount];
        $signedInAccount = new Account();
        $signedInAccount->id = self::SIGNED_IN_ACCOUNT_ID;
        $this->controller = new AgentSchedulesControllerWithSwitchesDouble($this->administrationService, $signedInAccount);
    }

    public function testTheListOfEveryAccountIsRefusedByDefaultBeforeAnythingIsRead(): void
    {
        try {
            $this->controller->listAgentSchedules($this->buildListRequest('all'));
            self::fail('scope=all needs the application to allow it');
        } catch (ForbiddenException) {
            self::assertNull($this->administrationService->scriptedSchedulesService->listReadArguments, 'no schedule was read');
        }
        self::assertSame(0, $this->controller->ownerLabelReads);
    }

    /** @return array<string, array{0: string|null}> */
    public static function scopesOfTheOwnList(): array
    {
        return ['no scope' => [null], 'the empty scope' => [''], 'own' => ['own'], 'own in other case' => [' OWN ']];
    }

    #[DataProvider('scopesOfTheOwnList')]
    public function testWithoutTheScopeTheListIsTheSignedInAccountsOwnAsBefore(?string $scope): void
    {
        $responseDto = $this->controller->listAgentSchedules($this->buildListRequest($scope));

        self::assertSame('own', $responseDto->scope);
        self::assertSame([self::OWN_SCHEDULE_ID], $this->readScheduleIds($responseDto->items->getElements()));
        self::assertSame(self::SIGNED_IN_ACCOUNT_ID, $this->administrationService->scriptedSchedulesService->listReadArguments['accountId'] ?? null);
        self::assertSame(self::SIGNED_IN_ACCOUNT_ID, $responseDto->items->getElements()[0]->ownerAccountId);
        self::assertNull($responseDto->items->getElements()[0]->ownerAccountLabel, 'the own list names no owner');
        self::assertSame(0, $this->controller->ownerLabelReads);
    }

    public function testAnAccountThatMaySeeEveryAccountStillGetsItsOwnListWithoutTheScope(): void
    {
        $this->controller->isFleetViewAllowed = true;

        $responseDto = $this->controller->listAgentSchedules($this->buildListRequest(null));

        self::assertSame('own', $responseDto->scope);
        self::assertSame([self::OWN_SCHEDULE_ID], $this->readScheduleIds($responseDto->items->getElements()));
    }

    public function testAScopeThatIsNoScopeIsABadRequest(): void
    {
        $this->controller->isFleetViewAllowed = true;

        $this->expectException(BadRequestException::class);
        $this->controller->listAgentSchedules($this->buildListRequest('everyone'));
    }

    public function testWithTheApplicationsGoTheListHoldsEveryAccountsSchedulesWithTheirOwner(): void
    {
        $this->controller->isFleetViewAllowed = true;
        $this->controller->ownerLabelsByAccountId = [self::OTHER_ACCOUNT_ID => ' Ada Example '];

        $responseDto = $this->controller->listAgentSchedules($this->buildListRequest('all'));

        self::assertSame('all', $responseDto->scope);
        self::assertSame([self::OWN_SCHEDULE_ID, self::FOREIGN_SCHEDULE_ID], $this->readScheduleIds($responseDto->items->getElements()));
        self::assertNull($this->administrationService->scriptedSchedulesService->listReadArguments['accountId'] ?? null);
        self::assertSame([self::SIGNED_IN_ACCOUNT_ID, self::OTHER_ACCOUNT_ID], $this->controller->ownerAccountIdsAsked, 'the owners are named in one call');
        self::assertSame(1, $this->controller->ownerLabelReads);
        self::assertSame(
            [[self::SIGNED_IN_ACCOUNT_ID, null], [self::OTHER_ACCOUNT_ID, 'Ada Example']],
            [[$responseDto->items->getElements()[0]->ownerAccountId, $responseDto->items->getElements()[0]->ownerAccountLabel], [$responseDto->items->getElements()[1]->ownerAccountId, $responseDto->items->getElements()[1]->ownerAccountLabel]],
            'an owner the application does not name keeps its id only'
        );
    }

    public function testEveryRouteOfOneScheduleRefusesAnotherAccountsScheduleByDefault(): void
    {
        $refusedRoutes = [];
        foreach ($this->buildRoutesOfOneSchedule(self::FOREIGN_SCHEDULE_ID) as $routeName => $route) {
            try {
                $route();
            } catch (NotFoundException) {
                $refusedRoutes[] = $routeName;
            }
        }

        self::assertSame(['runs', 'pause', 'resume', 'runNow', 'update', 'delete'], $refusedRoutes);
        self::assertSame([], $this->administrationService->scriptedScheduleTools->calls, 'no tool was called');
        self::assertSame([], $this->administrationService->scriptedSchedulesService->firedScheduleIds);
        self::assertSame([], $this->administrationService->loggedAdministrationsOfOtherAccounts);
    }

    public function testWithTheApplicationsGoTheRoutesOfOneScheduleReachAnotherAccountsSchedule(): void
    {
        $this->controller->isFleetViewAllowed = true;

        foreach ($this->buildRoutesOfOneSchedule(self::FOREIGN_SCHEDULE_ID) as $route) {
            $route();
        }

        self::assertSame(
            ['pauseTaskSchedule', 'resumeTaskSchedule', 'updateTaskSchedule', 'deleteTaskSchedule'],
            array_column($this->administrationService->scriptedScheduleTools->calls, 'tool')
        );
        self::assertSame(
            [self::OTHER_ACCOUNT_ID, self::OTHER_ACCOUNT_ID, self::OTHER_ACCOUNT_ID, self::OTHER_ACCOUNT_ID],
            $this->administrationService->scriptedScheduleTools->signedInAccountIdsOfCalls,
            'each write runs as the owner of the schedule'
        );
        self::assertSame([self::FOREIGN_SCHEDULE_ID], $this->administrationService->scriptedSchedulesService->firedScheduleIds);
        self::assertCount(5, $this->administrationService->loggedAdministrationsOfOtherAccounts, 'every write and the manual run are logged with both accounts');
    }

    /**
     * @param int $scheduleId
     * @return array<string, callable(): mixed> the route => its call
     */
    protected function buildRoutesOfOneSchedule(int $scheduleId): array
    {
        $controller = $this->controller;
        $runsRequestDto = $this->buildRequestDto(AdminAgentScheduleRunsGetRequestDto::class, $scheduleId);
        $updateRequestDto = $this->buildRequestDto(AdminAgentScheduleUpdatePostRequestDto::class, $scheduleId);
        $updateRequestDto->title = 'A new title';
        return [
            'runs' => static fn() => $controller->listAgentScheduleRuns($runsRequestDto),
            'pause' => fn() => $controller->pauseAgentSchedule($this->buildRequestDto(AdminAgentScheduleIdRequestDto::class, $scheduleId)),
            'resume' => fn() => $controller->resumeAgentSchedule($this->buildRequestDto(AdminAgentScheduleIdRequestDto::class, $scheduleId)),
            'runNow' => fn() => $controller->runAgentScheduleNow($this->buildRequestDto(AdminAgentScheduleIdRequestDto::class, $scheduleId)),
            'update' => static fn() => $controller->updateAgentSchedule($updateRequestDto),
            'delete' => fn() => $controller->deleteAgentSchedule($this->buildRequestDto(AdminAgentScheduleIdRequestDto::class, $scheduleId)),
        ];
    }

    /**
     * A request DTO as the router would hand it over, without reading a request.
     *
     * @template T of object
     * @param class-string<T> $requestDtoClass
     * @param int $scheduleId
     * @return T
     */
    protected function buildRequestDto(string $requestDtoClass, int $scheduleId): object
    {
        $requestDto = (new ReflectionClass($requestDtoClass))->newInstanceWithoutConstructor();
        $requestDto->scheduleId = $scheduleId;
        return $requestDto;
    }

    protected function buildListRequest(?string $scope): AdminAgentSchedulesGetRequestDto
    {
        $requestDto = (new ReflectionClass(AdminAgentSchedulesGetRequestDto::class))->newInstanceWithoutConstructor();
        $requestDto->scope = $scope;
        $requestDto->placeKind = null;
        $requestDto->recordId = null;
        return $requestDto;
    }

    /**
     * @param \DDD\Domain\AI\Entities\Conversations\Schedules\AgentScheduleListItem[] $items
     * @return array<int, int|string|null>
     */
    protected function readScheduleIds(array $items): array
    {
        $scheduleIds = [];
        foreach ($items as $agentScheduleListItem) {
            $scheduleIds[] = $agentScheduleListItem->schedule->id;
        }
        return $scheduleIds;
    }

    protected function buildSchedule(int $scheduleId, int $accountId): AIConversationSchedule
    {
        $schedule = new AIConversationSchedule();
        $schedule->id = $scheduleId;
        $schedule->accountId = $accountId;
        $schedule->status = AIConversationScheduleStatus::ACTIVE;
        $schedule->task = 'Send the weekly digest';
        return $schedule;
    }
}
