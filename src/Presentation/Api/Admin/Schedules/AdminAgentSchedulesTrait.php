<?php

declare(strict_types=1);

namespace DDD\Presentation\Api\Admin\Schedules;

use DDD\Domain\AI\Entities\Conversations\Schedules\AgentScheduleListItem;
use DDD\Domain\AI\Entities\Conversations\Schedules\AgentSchedulePlace;
use DDD\Domain\AI\Entities\Conversations\Schedules\AIConversationSchedule;
use DDD\Domain\AI\Entities\Conversations\Schedules\AIConversationSchedules;
use DDD\Domain\AI\Services\Conversations\Schedules\AgentScheduleAdministrationService;
use DDD\Domain\Common\Entities\Accounts\Account;
use DDD\Infrastructure\Base\DateTime\DateTime;
use DDD\Infrastructure\Exceptions\BadRequestException;
use DDD\Infrastructure\Exceptions\ForbiddenException;
use DDD\Infrastructure\Exceptions\InternalErrorException;
use DDD\Infrastructure\Exceptions\NotFoundException;
use DDD\Infrastructure\Services\AuthService;
use DDD\Infrastructure\Services\DDDService;
use DDD\Presentation\Api\Admin\Schedules\Dtos\AdminAgentScheduleActionPostResponseDto;
use DDD\Presentation\Api\Admin\Schedules\Dtos\AdminAgentScheduleIdRequestDto;
use DDD\Presentation\Api\Admin\Schedules\Dtos\AdminAgentScheduleRunsGetRequestDto;
use DDD\Presentation\Api\Admin\Schedules\Dtos\AdminAgentScheduleRunsGetResponseDto;
use DDD\Presentation\Api\Admin\Schedules\Dtos\AdminAgentSchedulesGetRequestDto;
use DDD\Presentation\Api\Admin\Schedules\Dtos\AdminAgentSchedulesGetResponseDto;
use DDD\Presentation\Api\Admin\Schedules\Dtos\AdminAgentScheduleUpdatePostRequestDto;
use DDD\Presentation\Base\OpenApi\Attributes\Summary;
use DDD\Presentation\Base\Router\Routes\Delete;
use DDD\Presentation\Base\Router\Routes\Get;
use DDD\Presentation\Base\Router\Routes\Post;
use DDD\Presentation\Mcp\Client\Agents\Dtos\TaskScheduleUpdateRequestDto;
use Psr\Cache\InvalidArgumentException;
use ReflectionException;

/**
 * The schedule endpoints of an admin API: the signed-in account lists its own scheduled tasks with their newest run,
 * reads the runs of one, pauses, resumes, runs now, changes and deletes them. An application mounts them with one
 * controller of its own, which sets the path prefix, the tag and the access:
 *
 *     #[Route('/ai/agentSchedules')]
 *     #[Tag(group: 'AI', name: 'AgentSchedules', description: 'The scheduled tasks of the agent of the signed-in account')]
 *     class AdminAgentSchedulesController extends AdminController
 *     {
 *         use AdminAgentSchedulesTrait;
 *
 *         protected function throwForbiddenUnlessAgentSchedulesAllowed(): void { … who may use the agent … }
 *         protected function describePlaceOfAgentSchedule(AIConversationSchedule $schedule): AgentSchedulePlace { … the application's kinds and names … }
 *     }
 *
 * WHOSE SCHEDULES. By default only the schedules of the signed-in account, whatever its role: a schedule of another
 * account and an archived one answer `404`. The writes are the agent's own schedule tools
 * ({@see AgentScheduleAdministrationService}), so a screen and the agent follow the same rules and texts.
 *
 * THE SCHEDULES OF EVERY ACCOUNT. `GET /list?scope=all` lists the schedules of all accounts with the owner on each
 * row, and the routes of one schedule then also reach a schedule of another account — both only where
 * {@see self::isAgentSchedulesFleetViewAllowed()} answers true for the signed-in account. It answers false by
 * default: `scope=all` is refused with `403` and a schedule of another account stays a `404`. How an owner is named
 * is the application's answer ({@see self::findAgentScheduleOwnerLabels()}).
 *
 * ACCESS. Every route calls {@see self::throwForbiddenUnlessAgentSchedulesAllowed()} first, which refuses by default.
 *
 * WHERE A SCHEDULE LIVES. The package knows the agent space of a schedule by its id; the kind and the name of the
 * place are the application's answer ({@see self::describePlaceOfAgentSchedule()}), and so is how a list filter reads
 * them ({@see self::doesAgentSchedulePlaceMatchFilter()}).
 */
trait AdminAgentSchedulesTrait
{
    /** @var string The scope of the list of the signed-in account's own schedules */
    public const string AGENT_SCHEDULES_SCOPE_OWN = 'own';

    /** @var string The scope of the list of every account's schedules */
    public const string AGENT_SCHEDULES_SCOPE_ALL = 'all';

    /**
     * The account's scheduled tasks, newest first, with their place, newest run and the actions allowed now. With
     * `scope=all` the scheduled tasks of every account, each with its owner.
     *
     * @param AdminAgentSchedulesGetRequestDto $requestDto
     * @return AdminAgentSchedulesGetResponseDto
     * @throws BadRequestException for a `scope` that is neither `own` nor `all`
     * @throws ForbiddenException also for `scope=all` without the right to see every account's schedules
     * @throws \Doctrine\DBAL\Exception
     */
    #[Get('/list')]
    #[Summary('AgentSchedules List')]
    public function listAgentSchedules(AdminAgentSchedulesGetRequestDto $requestDto): AdminAgentSchedulesGetResponseDto
    {
        $this->throwForbiddenUnlessAgentSchedulesAllowed();
        $account = $this->findAccountOfAdministeredAgentSchedules();
        $listsSchedulesOfEveryAccount = $this->readAgentSchedulesScope($requestDto->scope) === self::AGENT_SCHEDULES_SCOPE_ALL;
        if ($listsSchedulesOfEveryAccount && !$this->isAgentSchedulesFleetViewAllowed()) {
            throw new ForbiddenException('The scheduled tasks of every account are not available for this account.');
        }
        $agentScheduleAdministrationService = $this->getAgentScheduleAdministrationServiceOfEndpoints();
        $schedules = $listsSchedulesOfEveryAccount
            ? $agentScheduleAdministrationService->findSchedulesOfEveryAccount()
            : $agentScheduleAdministrationService->findSchedulesOfAccount($account);
        $newestRunsByScheduleId = $agentScheduleAdministrationService->findNewestRunsOfSchedules($schedules);
        $now = new DateTime();
        $responseDto = new AdminAgentSchedulesGetResponseDto();
        $responseDto->scope = $listsSchedulesOfEveryAccount ? self::AGENT_SCHEDULES_SCOPE_ALL : self::AGENT_SCHEDULES_SCOPE_OWN;
        foreach ($schedules->getElements() as $schedule) {
            $place = $this->describePlaceOfAgentSchedule($schedule);
            if (!$this->doesAgentSchedulePlaceMatchFilter($place, $requestDto->placeKind, $requestDto->recordId)) {
                continue;
            }
            $responseDto->items[] = AgentScheduleListItem::forSchedule($schedule, $place, $newestRunsByScheduleId[$schedule->id] ?? null, $now);
        }
        if ($listsSchedulesOfEveryAccount) {
            $ownerAccountIds = [];
            foreach ($responseDto->items as $agentScheduleListItem) {
                if ($agentScheduleListItem->ownerAccountId !== null) {
                    $ownerAccountIds[$agentScheduleListItem->ownerAccountId] = $agentScheduleListItem->ownerAccountId;
                }
            }
            $ownerLabelsByAccountId = $ownerAccountIds === [] ? [] : $this->findAgentScheduleOwnerLabels(array_values($ownerAccountIds));
            foreach ($responseDto->items as $agentScheduleListItem) {
                $ownerLabel = trim((string)($ownerLabelsByAccountId[$agentScheduleListItem->ownerAccountId] ?? ''));
                $agentScheduleListItem->ownerAccountLabel = $ownerLabel !== '' ? $ownerLabel : null;
            }
        }
        return $responseDto;
    }

    /**
     * The runs of one of the account's scheduled tasks, newest first.
     *
     * @param AdminAgentScheduleRunsGetRequestDto $requestDto
     * @return AdminAgentScheduleRunsGetResponseDto
     * @throws BadRequestException
     * @throws ForbiddenException
     * @throws InternalErrorException
     * @throws InvalidArgumentException
     * @throws NotFoundException
     * @throws ReflectionException
     * @throws \Doctrine\DBAL\Exception
     */
    #[Get('/{scheduleId}/runs', requirements: ['scheduleId' => '\d+'])]
    #[Summary('AgentSchedule Runs')]
    public function listAgentScheduleRuns(AdminAgentScheduleRunsGetRequestDto $requestDto): AdminAgentScheduleRunsGetResponseDto
    {
        $this->throwForbiddenUnlessAgentSchedulesAllowed();
        $responseDto = new AdminAgentScheduleRunsGetResponseDto();
        $responseDto->runs = $this->getAgentScheduleAdministrationServiceOfEndpoints()->findRunsOfSchedule(
            $this->findAccountOfAdministeredAgentSchedules(),
            $requestDto->scheduleId,
            $requestDto->limit,
            $requestDto->beforeConversationId,
            $this->isAgentSchedulesFleetViewAllowed()
        );
        return $responseDto;
    }

    /**
     * Pauses an active recurring schedule.
     *
     * @param AdminAgentScheduleIdRequestDto $requestDto
     * @return AdminAgentScheduleActionPostResponseDto
     * @throws BadRequestException
     * @throws ForbiddenException
     * @throws InternalErrorException
     * @throws InvalidArgumentException
     * @throws NotFoundException
     * @throws ReflectionException
     * @throws \Doctrine\DBAL\Exception
     */
    #[Post('/{scheduleId}/pause', requirements: ['scheduleId' => '\d+'])]
    #[Summary('AgentSchedule Pause')]
    public function pauseAgentSchedule(AdminAgentScheduleIdRequestDto $requestDto): AdminAgentScheduleActionPostResponseDto
    {
        $this->throwForbiddenUnlessAgentSchedulesAllowed();
        $account = $this->findAccountOfAdministeredAgentSchedules();
        $this->getAgentScheduleAdministrationServiceOfEndpoints()->pauseSchedule($account, $requestDto->scheduleId, $this->isAgentSchedulesFleetViewAllowed());
        return $this->buildAgentScheduleActionResponse($account, $requestDto->scheduleId);
    }

    /**
     * Resumes a paused schedule; the next firing is computed from now.
     *
     * @param AdminAgentScheduleIdRequestDto $requestDto
     * @return AdminAgentScheduleActionPostResponseDto
     * @throws BadRequestException
     * @throws ForbiddenException
     * @throws InternalErrorException
     * @throws InvalidArgumentException
     * @throws NotFoundException
     * @throws ReflectionException
     * @throws \Doctrine\DBAL\Exception
     */
    #[Post('/{scheduleId}/resume', requirements: ['scheduleId' => '\d+'])]
    #[Summary('AgentSchedule Resume')]
    public function resumeAgentSchedule(AdminAgentScheduleIdRequestDto $requestDto): AdminAgentScheduleActionPostResponseDto
    {
        $this->throwForbiddenUnlessAgentSchedulesAllowed();
        $account = $this->findAccountOfAdministeredAgentSchedules();
        $this->getAgentScheduleAdministrationServiceOfEndpoints()->resumeSchedule($account, $requestDto->scheduleId, $this->isAgentSchedulesFleetViewAllowed());
        return $this->buildAgentScheduleActionResponse($account, $requestDto->scheduleId);
    }

    /**
     * Runs a recurring active schedule now, within the manual-run limit; the run is a conversation of its own.
     *
     * @param AdminAgentScheduleIdRequestDto $requestDto
     * @return AdminAgentScheduleActionPostResponseDto
     * @throws BadRequestException
     * @throws ForbiddenException
     * @throws InternalErrorException
     * @throws InvalidArgumentException
     * @throws NotFoundException
     * @throws ReflectionException
     * @throws \Doctrine\DBAL\Exception
     */
    #[Post('/{scheduleId}/runNow', requirements: ['scheduleId' => '\d+'])]
    #[Summary('AgentSchedule Run Now')]
    public function runAgentScheduleNow(AdminAgentScheduleIdRequestDto $requestDto): AdminAgentScheduleActionPostResponseDto
    {
        $this->throwForbiddenUnlessAgentSchedulesAllowed();
        $account = $this->findAccountOfAdministeredAgentSchedules();
        $runConversation = $this->getAgentScheduleAdministrationServiceOfEndpoints()->runScheduleNow($account, $requestDto->scheduleId, $this->isAgentSchedulesFleetViewAllowed());
        $responseDto = $this->buildAgentScheduleActionResponse($account, $requestDto->scheduleId);
        $responseDto->runConversationId = $runConversation !== null && isset($runConversation->id) ? $runConversation->id : null;
        return $responseDto;
    }

    /**
     * Changes title, task and timing of a schedule in place.
     *
     * @param AdminAgentScheduleUpdatePostRequestDto $requestDto
     * @return AdminAgentScheduleActionPostResponseDto
     * @throws BadRequestException
     * @throws ForbiddenException
     * @throws InternalErrorException
     * @throws InvalidArgumentException
     * @throws NotFoundException
     * @throws ReflectionException
     * @throws \Doctrine\DBAL\Exception
     */
    #[Post('/{scheduleId}/update', requirements: ['scheduleId' => '\d+'])]
    #[Summary('AgentSchedule Update')]
    public function updateAgentSchedule(AdminAgentScheduleUpdatePostRequestDto $requestDto): AdminAgentScheduleActionPostResponseDto
    {
        $this->throwForbiddenUnlessAgentSchedulesAllowed();
        $account = $this->findAccountOfAdministeredAgentSchedules();
        $taskScheduleUpdateRequestDto = new TaskScheduleUpdateRequestDto();
        $taskScheduleUpdateRequestDto->scheduleId = $requestDto->scheduleId;
        $taskScheduleUpdateRequestDto->title = $requestDto->title;
        $taskScheduleUpdateRequestDto->task = $requestDto->task;
        $taskScheduleUpdateRequestDto->cronSchedule = $requestDto->cronSchedule;
        $taskScheduleUpdateRequestDto->runAtLocalTime = $requestDto->runAtLocalTime;
        $this->prepareAgentScheduleUpdate($taskScheduleUpdateRequestDto);
        $this->getAgentScheduleAdministrationServiceOfEndpoints()->updateSchedule($account, $taskScheduleUpdateRequestDto, $this->isAgentSchedulesFleetViewAllowed());
        return $this->buildAgentScheduleActionResponse($account, $requestDto->scheduleId);
    }

    /**
     * Deletes a schedule by the archive policy (never ran: gone; recurring with runs: archived; one-time that ran:
     * kept as history, and returned).
     *
     * @param AdminAgentScheduleIdRequestDto $requestDto
     * @return AdminAgentScheduleActionPostResponseDto
     * @throws BadRequestException
     * @throws ForbiddenException
     * @throws InternalErrorException
     * @throws InvalidArgumentException
     * @throws NotFoundException
     * @throws ReflectionException
     * @throws \Doctrine\DBAL\Exception
     */
    #[Delete('/{scheduleId}', requirements: ['scheduleId' => '\d+'])]
    #[Summary('AgentSchedule Delete')]
    public function deleteAgentSchedule(AdminAgentScheduleIdRequestDto $requestDto): AdminAgentScheduleActionPostResponseDto
    {
        $this->throwForbiddenUnlessAgentSchedulesAllowed();
        $account = $this->findAccountOfAdministeredAgentSchedules();
        $deleteResponseDto = $this->getAgentScheduleAdministrationServiceOfEndpoints()->deleteSchedule($account, $requestDto->scheduleId, $this->isAgentSchedulesFleetViewAllowed());
        if ($deleteResponseDto->actionTaken === AIConversationSchedule::DELETE_ACTION_KEEP_HISTORY) {
            $responseDto = $this->buildAgentScheduleActionResponse($account, $requestDto->scheduleId);
        } else {
            $responseDto = new AdminAgentScheduleActionPostResponseDto();
        }
        $responseDto->actionTaken = $deleteResponseDto->actionTaken;
        return $responseDto;
    }

    /**
     * The access hook of every schedule route, called first. Refuses by default; the application overrides it and
     * returns for the accounts that may use the agent's schedules.
     *
     * @return void
     * @throws ForbiddenException
     */
    protected function throwForbiddenUnlessAgentSchedulesAllowed(): void
    {
        throw new ForbiddenException('The scheduled tasks of the agent are not available for this account.');
    }

    /**
     * Whether the signed-in account may see and administer the scheduled tasks of every account: the list with
     * `scope=all`, and every route of one schedule for a schedule of another account. Default: false — the routes
     * reach the signed-in account's own schedules only. An application answers true for its operators; a write on
     * another account's schedule then runs as that account's own change would and is logged with both accounts
     * ({@see AgentScheduleAdministrationService}).
     *
     * @return bool
     */
    protected function isAgentSchedulesFleetViewAllowed(): bool
    {
        return false;
    }

    /**
     * How the application names the owners of schedules, for the list of every account's schedules. Default: none —
     * a row then carries the owner's account id only.
     *
     * @param int[] $accountIds
     * @return array<int, string> account id => label; an account without a label is left out
     */
    protected function findAgentScheduleOwnerLabels(array $accountIds): array
    {
        return [];
    }

    /**
     * The scope a list request names: `own` when it names none.
     *
     * @param string|null $scope
     * @return string {@see self::AGENT_SCHEDULES_SCOPE_OWN} or {@see self::AGENT_SCHEDULES_SCOPE_ALL}
     * @throws BadRequestException for any other word
     */
    protected function readAgentSchedulesScope(?string $scope): string
    {
        $scope = strtolower(trim((string)$scope));
        if ($scope === '' || $scope === self::AGENT_SCHEDULES_SCOPE_OWN) {
            return self::AGENT_SCHEDULES_SCOPE_OWN;
        }
        if ($scope === self::AGENT_SCHEDULES_SCOPE_ALL) {
            return self::AGENT_SCHEDULES_SCOPE_ALL;
        }
        throw new BadRequestException('`scope` is `own` or `all`.');
    }

    /**
     * The account whose schedules the routes handle: the signed-in account. The writes run the agent's schedule
     * tools, which act for the signed-in account; an application does not answer another account here.
     *
     * @return Account
     * @throws ForbiddenException without a signed-in account
     */
    protected function findAccountOfAdministeredAgentSchedules(): Account
    {
        $account = AuthService::instance()->getAccount();
        if (!$account instanceof Account || !isset($account->id)) {
            throw new ForbiddenException('The scheduled tasks of the agent need a signed-in account.');
        }
        return $account;
    }

    /**
     * Where a schedule lives, for the list. Default: what the package knows — the account, or the agent space by its
     * id ({@see AgentSchedulePlace::ofSchedule()}). The application answers with its own kinds, record ids and names.
     *
     * @param AIConversationSchedule $schedule
     * @return AgentSchedulePlace
     */
    protected function describePlaceOfAgentSchedule(AIConversationSchedule $schedule): AgentSchedulePlace
    {
        return AgentSchedulePlace::ofSchedule($schedule);
    }

    /**
     * Whether a place passes the list filter of the request. Default: {@see AgentSchedulePlace::matchesFilter()} —
     * the kind as sent, and with a record id that record. An application whose kinds need another reading (a
     * spelling to normalise, a kind that always needs its record id) overrides it.
     *
     * @param AgentSchedulePlace $agentSchedulePlace
     * @param string|null $placeKind
     * @param int|null $recordId
     * @return bool
     */
    protected function doesAgentSchedulePlaceMatchFilter(AgentSchedulePlace $agentSchedulePlace, ?string $placeKind, ?int $recordId): bool
    {
        return $agentSchedulePlace->matchesFilter($placeKind !== null ? trim($placeKind) : null, $recordId);
    }

    /**
     * The last word on a schedule change before it is handed to the agent's update tool. Default: nothing. An
     * application that fixes a field for every schedule (its only report channel) sets it here.
     *
     * @param TaskScheduleUpdateRequestDto $taskScheduleUpdateRequestDto
     * @return void
     */
    protected function prepareAgentScheduleUpdate(TaskScheduleUpdateRequestDto $taskScheduleUpdateRequestDto): void
    {
    }

    /**
     * The answer of an action: the schedule as it is after it, read again.
     *
     * @param Account $account
     * @param int $scheduleId
     * @return AdminAgentScheduleActionPostResponseDto
     * @throws BadRequestException
     * @throws InternalErrorException
     * @throws InvalidArgumentException
     * @throws NotFoundException
     * @throws ReflectionException
     * @throws \Doctrine\DBAL\Exception
     */
    protected function buildAgentScheduleActionResponse(Account $account, int $scheduleId): AdminAgentScheduleActionPostResponseDto
    {
        $agentScheduleAdministrationService = $this->getAgentScheduleAdministrationServiceOfEndpoints();
        $schedule = $agentScheduleAdministrationService->findScheduleOfAccount($account, $scheduleId, false, $this->isAgentSchedulesFleetViewAllowed());
        $schedules = AIConversationSchedules::newInstance();
        $schedules->add($schedule);
        $newestRunsByScheduleId = $agentScheduleAdministrationService->findNewestRunsOfSchedules($schedules);
        $responseDto = new AdminAgentScheduleActionPostResponseDto();
        $responseDto->item = AgentScheduleListItem::forSchedule(
            $schedule,
            $this->describePlaceOfAgentSchedule($schedule),
            $newestRunsByScheduleId[$schedule->id] ?? null,
            new DateTime()
        );
        return $responseDto;
    }

    protected function getAgentScheduleAdministrationServiceOfEndpoints(): AgentScheduleAdministrationService
    {
        /** @var AgentScheduleAdministrationService $agentScheduleAdministrationService */
        $agentScheduleAdministrationService = DDDService::instance()->getService(AgentScheduleAdministrationService::class);
        return $agentScheduleAdministrationService;
    }
}
