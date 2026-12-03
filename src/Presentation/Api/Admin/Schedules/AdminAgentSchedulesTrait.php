<?php

declare(strict_types=1);

namespace DDD\Presentation\Api\Admin\Schedules;

use DDD\Domain\AI\Entities\Conversations\Schedules\AgentScheduleListItem;
use DDD\Domain\AI\Entities\Conversations\Schedules\AgentScheduleListItems;
use DDD\Domain\AI\Entities\Conversations\Schedules\AgentSchedulePlace;
use DDD\Domain\AI\Entities\Conversations\Schedules\AIConversationSchedule;
use DDD\Domain\AI\Entities\Conversations\Schedules\AIConversationSchedules;
use DDD\Domain\AI\Services\Conversations\Schedules\AgentScheduleAdministrationService;
use DDD\Domain\AI\Services\Mandates\AgentScheduleApprovalsService;
use DDD\Presentation\Api\Admin\Schedules\Dtos\AdminAgentScheduleApprovePostRequestDto;
use DDD\Presentation\Api\Admin\Schedules\Dtos\AdminAgentScheduleCreatePostRequestDto;
use DDD\Presentation\Api\Admin\Schedules\Dtos\AdminAgentScheduleApprovePostResponseDto;
use DDD\Presentation\Api\Admin\Schedules\Dtos\AdminAgentScheduleDraftGetResponseDto;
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
use DDD\Presentation\Api\Admin\Schedules\Dtos\AdminAgentScheduleRunPurposesGetRequestDto;
use DDD\Presentation\Api\Admin\Schedules\Dtos\AdminAgentScheduleRunPurposesGetResponseDto;
use DDD\Presentation\Api\Admin\Schedules\Dtos\AdminAgentScheduleRunsGetRequestDto;
use DDD\Presentation\Api\Admin\Schedules\Dtos\AdminAgentScheduleRunsGetResponseDto;
use DDD\Presentation\Api\Admin\Schedules\Dtos\AdminAgentSchedulesGetRequestDto;
use DDD\Presentation\Api\Admin\Schedules\Dtos\AdminAgentSchedulesGetResponseDto;
use DDD\Presentation\Api\Admin\Schedules\Dtos\AdminAgentScheduleUpdatePostRequestDto;
use DDD\Presentation\Base\OpenApi\Attributes\Summary;
use DDD\Presentation\Base\Router\Routes\Delete;
use DDD\Presentation\Base\Router\Routes\Get;
use DDD\Presentation\Base\Router\Routes\Post;
use DDD\Presentation\Mcp\Client\Agents\Dtos\OneTimeTaskScheduleCreateRequestDto;
use DDD\Presentation\Mcp\Client\Agents\Dtos\RecurringTaskScheduleCreateRequestDto;
use DDD\Presentation\Mcp\Client\Agents\Dtos\TaskScheduleUpdateRequestDto;
use Psr\Cache\InvalidArgumentException;
use ReflectionException;

/**
 * The schedule endpoints of an admin API: the signed-in account lists its own scheduled tasks with their newest run,
 * reads the runs of one, pauses, resumes, runs now, changes and deletes them, and reads the run purposes its form
 * offers. An application mounts them with one controller of its own, which sets the path prefix, the tag and the access:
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
        $newestRunsOfSchedules = $agentScheduleAdministrationService->findNewestRunsOfSchedules($schedules);
        $now = new DateTime();
        $responseDto = new AdminAgentSchedulesGetResponseDto();
        $responseDto->scope = $listsSchedulesOfEveryAccount ? self::AGENT_SCHEDULES_SCOPE_ALL : self::AGENT_SCHEDULES_SCOPE_OWN;
        $responseDto->items = new AgentScheduleListItems();
        foreach ($schedules->getElements() as $schedule) {
            $place = $this->describePlaceOfAgentSchedule($schedule);
            if (!$this->doesAgentSchedulePlaceMatchFilter($place, $requestDto->placeKind, $requestDto->recordId)) {
                continue;
            }
            $agentScheduleListItem = AgentScheduleListItem::forSchedule($schedule, $place, $newestRunsOfSchedules->getByScheduleId($schedule->id), $now);
            $responseDto->items->add($agentScheduleListItem);
        }
        if ($listsSchedulesOfEveryAccount) {
            $ownerAccountIds = $responseDto->items->getOwnerAccountIds();
            $ownerLabelsByAccountId = $ownerAccountIds === [] ? [] : $this->findAgentScheduleOwnerLabels($ownerAccountIds);
            foreach ($responseDto->items->getElements() as $agentScheduleListItem) {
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
     * Changes title, task, done criteria, timing, time zone, run purpose, permissions and the cost cap of a schedule in
     * place. A change of what an approved order binds (task, done criteria, timing, zone, run purpose, permissions) ends
     * the order: the schedule waits for its owner's approval of the new draft (PENDING_APPROVAL), the answer shows that
     * status. A run purpose the account may not give the task is refused ({@see self::listAgentScheduleRunPurposes()}).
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
        $taskScheduleUpdateRequestDto->doneCriteria = $requestDto->doneCriteria;
        $taskScheduleUpdateRequestDto->timezoneIdentifier = $requestDto->timezoneIdentifier;
        $taskScheduleUpdateRequestDto->permissions = $requestDto->permissions;
        $taskScheduleUpdateRequestDto->purposeName = $requestDto->purposeName;
        $this->prepareAgentScheduleUpdate($taskScheduleUpdateRequestDto);
        $agentScheduleAdministrationService = $this->getAgentScheduleAdministrationServiceOfEndpoints();
        $changesTheTask = $this->doesAgentScheduleUpdateChangeTheTask($taskScheduleUpdateRequestDto);
        if (!$changesTheTask && $requestDto->perRunCostCapUsd === null) {
            throw new BadRequestException('Nothing to change: send at least one field besides the id.');
        }
        if ($changesTheTask) {
            $agentScheduleAdministrationService->updateSchedule($account, $taskScheduleUpdateRequestDto, $this->isAgentSchedulesFleetViewAllowed());
        }
        if ($requestDto->perRunCostCapUsd !== null) {
            $agentScheduleAdministrationService->setPerRunCostCapOfSchedule($account, $requestDto->scheduleId, $requestDto->perRunCostCapUsd, $this->isAgentSchedulesFleetViewAllowed());
        }
        return $this->buildAgentScheduleActionResponse($account, $requestDto->scheduleId);
    }

    /**
     * A new scheduled task of the signed-in account from the owner's form: saved as a DRAFT of its order
     * (PENDING_APPROVAL; the permissions as proposed rows) through the agent's own schedule tool, so the same limits
     * and validation apply; `purposeName` is checked like the tool's (only a run purpose of
     * {@see self::listAgentScheduleRunPurposes()}, else 400). It runs only after the owner approved exactly the draft
     * the screen shows (`GET /{scheduleId}/draft`, then `POST /{scheduleId}/approve` with its hash) — never unseen.
     *
     * @param AdminAgentScheduleCreatePostRequestDto $requestDto
     * @return AdminAgentScheduleActionPostResponseDto the new task as the list shows it
     * @throws BadRequestException without exactly one of `cronSchedule` and `runAtLocalTime`, and for every refusal of the tool
     * @throws ForbiddenException
     * @throws InternalErrorException
     * @throws InvalidArgumentException
     * @throws NotFoundException
     * @throws ReflectionException
     * @throws \Doctrine\DBAL\Exception
     */
    #[Post('/create')]
    #[Summary('AgentSchedule Create')]
    public function createAgentSchedule(AdminAgentScheduleCreatePostRequestDto $requestDto): AdminAgentScheduleActionPostResponseDto
    {
        $this->throwForbiddenUnlessAgentSchedulesAllowed();
        $account = $this->findAccountOfAdministeredAgentSchedules();
        $cronSchedule = trim((string)($requestDto->cronSchedule ?? ''));
        $runAtLocalTime = trim((string)($requestDto->runAtLocalTime ?? ''));
        if (($cronSchedule === '') === ($runAtLocalTime === '')) {
            throw new BadRequestException('A scheduled task has either a cron (recurring) or a moment (one-time), exactly one of them.');
        }
        $agentSpaceId = $this->findAgentSpaceIdOfNewAgentSchedule($requestDto->placeKind, $requestDto->recordId);
        $agentScheduleAdministrationService = $this->getAgentScheduleAdministrationServiceOfEndpoints();
        if ($cronSchedule !== '') {
            $recurringTaskScheduleCreateRequestDto = new RecurringTaskScheduleCreateRequestDto();
            $recurringTaskScheduleCreateRequestDto->task = $requestDto->task;
            $recurringTaskScheduleCreateRequestDto->title = $requestDto->title;
            $recurringTaskScheduleCreateRequestDto->cronSchedule = $cronSchedule;
            $recurringTaskScheduleCreateRequestDto->doneCriteria = $requestDto->doneCriteria;
            $recurringTaskScheduleCreateRequestDto->maxRuns = $requestDto->maxRuns;
            $recurringTaskScheduleCreateRequestDto->reportChannel = $requestDto->reportChannel;
            $recurringTaskScheduleCreateRequestDto->timezoneIdentifier = $requestDto->timezoneIdentifier;
            $recurringTaskScheduleCreateRequestDto->agentSpaceId = $agentSpaceId;
            $recurringTaskScheduleCreateRequestDto->permissions = $requestDto->permissions;
            $recurringTaskScheduleCreateRequestDto->purposeName = $requestDto->purposeName;
            $this->prepareAgentScheduleCreation($recurringTaskScheduleCreateRequestDto);
            $taskScheduleCreateMcpResponseDto = $agentScheduleAdministrationService->createRecurringSchedule($recurringTaskScheduleCreateRequestDto);
        } else {
            $oneTimeTaskScheduleCreateRequestDto = new OneTimeTaskScheduleCreateRequestDto();
            $oneTimeTaskScheduleCreateRequestDto->task = $requestDto->task;
            $oneTimeTaskScheduleCreateRequestDto->title = $requestDto->title;
            $oneTimeTaskScheduleCreateRequestDto->runAtLocalTime = $runAtLocalTime;
            $oneTimeTaskScheduleCreateRequestDto->reportChannel = $requestDto->reportChannel;
            $oneTimeTaskScheduleCreateRequestDto->timezoneIdentifier = $requestDto->timezoneIdentifier;
            $oneTimeTaskScheduleCreateRequestDto->agentSpaceId = $agentSpaceId;
            $oneTimeTaskScheduleCreateRequestDto->permissions = $requestDto->permissions;
            $oneTimeTaskScheduleCreateRequestDto->purposeName = $requestDto->purposeName;
            $this->prepareAgentScheduleCreation($oneTimeTaskScheduleCreateRequestDto);
            $taskScheduleCreateMcpResponseDto = $agentScheduleAdministrationService->createOneTimeSchedule($oneTimeTaskScheduleCreateRequestDto);
        }
        $scheduleId = (int)($taskScheduleCreateMcpResponseDto->scheduleId ?? 0);
        if ($scheduleId <= 0) {
            throw new InternalErrorException('The scheduled task was not stored.');
        }
        if ($requestDto->perRunCostCapUsd !== null && $requestDto->perRunCostCapUsd > 0) {
            $agentScheduleAdministrationService->setPerRunCostCapOfSchedule($account, $scheduleId, $requestDto->perRunCostCapUsd);
        }
        return $this->buildAgentScheduleActionResponse($account, $scheduleId);
    }

    /**
     * The ways the runs of a task may work that the signed-in account may choose (the run purposes of
     * {@see \DDD\Domain\AI\Services\Conversations\AIConversationSchedulesService::findPurposesAllowedForScheduleRuns()},
     * the default `Schedule.Run` first), each with the permissions it proposes for the task's order — what the form
     * fills in when the owner picks it. For a new task, or with `scheduleId` for the change of one stored task.
     *
     * @param AdminAgentScheduleRunPurposesGetRequestDto $requestDto
     * @return AdminAgentScheduleRunPurposesGetResponseDto
     * @throws BadRequestException
     * @throws ForbiddenException
     * @throws InternalErrorException
     * @throws InvalidArgumentException
     * @throws NotFoundException
     * @throws ReflectionException
     */
    #[Get('/runPurposes')]
    #[Summary('AgentSchedule Run Purposes')]
    public function listAgentScheduleRunPurposes(AdminAgentScheduleRunPurposesGetRequestDto $requestDto): AdminAgentScheduleRunPurposesGetResponseDto
    {
        $this->throwForbiddenUnlessAgentSchedulesAllowed();
        $account = $this->findAccountOfAdministeredAgentSchedules();
        $responseDto = new AdminAgentScheduleRunPurposesGetResponseDto();
        $responseDto->runPurposes = $this->getAgentScheduleAdministrationServiceOfEndpoints()->findRunPurposeOptions(
            $account,
            $requestDto->scheduleId,
            $this->isAgentSchedulesFleetViewAllowed()
        );
        return $responseDto;
    }

    /**
     * The approval view of a scheduled task's order: its hashed fields, the waiting draft with its hash and
     * permissions, the order in force. Read by the approval widget and the schedules dialog.
     *
     * @param AdminAgentScheduleIdRequestDto $requestDto
     * @return AdminAgentScheduleDraftGetResponseDto
     * @throws ForbiddenException
     * @throws NotFoundException
     */
    #[Get('/{scheduleId}/draft', requirements: ['scheduleId' => '\d+'])]
    #[Summary('AgentSchedule Draft')]
    public function getAgentScheduleDraft(AdminAgentScheduleIdRequestDto $requestDto): AdminAgentScheduleDraftGetResponseDto
    {
        $this->throwForbiddenUnlessAgentSchedulesAllowed();
        $account = $this->findAccountOfAdministeredAgentSchedules();
        $schedule = $this->getAgentScheduleAdministrationServiceOfEndpoints()->findScheduleOfAccount($account, $requestDto->scheduleId, false, $this->isAgentSchedulesFleetViewAllowed());
        $responseDto = new AdminAgentScheduleDraftGetResponseDto();
        $responseDto->draft = $this->getScheduleApprovalsServiceOfEndpoints()->buildDraftView($schedule);
        return $responseDto;
    }

    /**
     * Prepares the approval of a task that runs from before the approved orders (a legacy task): writes the draft of
     * its order — the stored task, its timing and the permissions its run purpose proposes — and returns it as the
     * approval shows it. Nothing changes for the task until its owner approves exactly this draft (`/approve` with its
     * hash); from then on it runs only under that order. Refused for a task under an order already.
     *
     * @param AdminAgentScheduleIdRequestDto $requestDto
     * @return AdminAgentScheduleDraftGetResponseDto
     * @throws BadRequestException
     * @throws ForbiddenException
     * @throws NotFoundException
     */
    #[Post('/{scheduleId}/draftOrder', requirements: ['scheduleId' => '\d+'])]
    #[Summary('AgentSchedule Draft Order')]
    public function draftAgentScheduleOrder(AdminAgentScheduleIdRequestDto $requestDto): AdminAgentScheduleDraftGetResponseDto
    {
        $this->throwForbiddenUnlessAgentSchedulesAllowed();
        $account = $this->findAccountOfAdministeredAgentSchedules();
        $schedule = $this->getAgentScheduleAdministrationServiceOfEndpoints()->findScheduleOfAccount($account, $requestDto->scheduleId, false, $this->isAgentSchedulesFleetViewAllowed());
        $responseDto = new AdminAgentScheduleDraftGetResponseDto();
        $responseDto->draft = $this->getScheduleApprovalsServiceOfEndpoints()->draftOrderOfLegacySchedule($schedule);
        return $responseDto;
    }

    /**
     * The owner approves the draft of a scheduled task's order — the one way an order comes into force from a screen.
     * The account is the session's own, read before anything else (never an owner another account acts as); only the
     * schedule's owner approves, and only the draft whose hash the screen was given (a changed draft is refused and
     * returned as it stands now).
     *
     * @param AdminAgentScheduleApprovePostRequestDto $requestDto
     * @return AdminAgentScheduleApprovePostResponseDto
     * @throws ForbiddenException when the signed-in account is not the owner
     * @throws NotFoundException
     */
    #[Post('/{scheduleId}/approve', requirements: ['scheduleId' => '\d+'])]
    #[Summary('AgentSchedule Approve')]
    public function approveAgentScheduleDraft(AdminAgentScheduleApprovePostRequestDto $requestDto): AdminAgentScheduleApprovePostResponseDto
    {
        $this->throwForbiddenUnlessAgentSchedulesAllowed();
        $sessionAccount = $this->findAccountOfAdministeredAgentSchedules();
        $scheduleOrderApprovalOutcome = $this->getScheduleApprovalsServiceOfEndpoints()->approveDraft(
            $requestDto->scheduleId,
            (string)$requestDto->draftHash,
            $sessionAccount
        );
        $responseDto = new AdminAgentScheduleApprovePostResponseDto();
        $responseDto->approved = $scheduleOrderApprovalOutcome->approved;
        $responseDto->refusalReason = $scheduleOrderApprovalOutcome->refusalReason;
        $responseDto->refusalText = $scheduleOrderApprovalOutcome->refusalText;
        $responseDto->orderMandateId = $scheduleOrderApprovalOutcome->orderMandateId;
        $responseDto->draft = $scheduleOrderApprovalOutcome->draft;
        return $responseDto;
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
     * The agent space a new task of the owner's form lives in, from the place the request names. Default: none — the
     * task lives at the account itself. An application with places of its own (a personal space, a space of a record)
     * answers the id of that space, creating it when it may.
     *
     * @param string|null $placeKind
     * @param int|null $recordId
     * @return int|null
     */
    protected function findAgentSpaceIdOfNewAgentSchedule(?string $placeKind, ?int $recordId): ?int
    {
        return null;
    }

    /**
     * The last word on a new task of the owner's form before it is handed to the agent's create tool (a
     * {@see RecurringTaskScheduleCreateRequestDto} or a {@see OneTimeTaskScheduleCreateRequestDto}). Default: nothing. An
     * application that fixes a field for every schedule (its only report channel) sets it here.
     *
     * @param RecurringTaskScheduleCreateRequestDto|OneTimeTaskScheduleCreateRequestDto $taskScheduleCreateRequestDto
     * @return void
     */
    protected function prepareAgentScheduleCreation(RecurringTaskScheduleCreateRequestDto|OneTimeTaskScheduleCreateRequestDto $taskScheduleCreateRequestDto): void
    {
    }

    /**
     * Whether a change sends anything the agent's update tool changes (everything but the cost cap).
     *
     * @param TaskScheduleUpdateRequestDto $taskScheduleUpdateRequestDto
     * @return bool
     */
    protected function doesAgentScheduleUpdateChangeTheTask(TaskScheduleUpdateRequestDto $taskScheduleUpdateRequestDto): bool
    {
        foreach (['title', 'task', 'cronSchedule', 'runAtLocalTime', 'doneCriteria', 'reportChannel', 'timezoneIdentifier', 'purposeName'] as $fieldName) {
            if (trim((string)($taskScheduleUpdateRequestDto->{$fieldName} ?? '')) !== '') {
                return true;
            }
        }
        // an empty purpose name is a change too: back to the default run of a task
        return $taskScheduleUpdateRequestDto->doneCriteria !== null
            || $taskScheduleUpdateRequestDto->permissions !== null
            || $taskScheduleUpdateRequestDto->purposeName !== null;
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
        $newestRunsOfSchedules = $agentScheduleAdministrationService->findNewestRunsOfSchedules($schedules);
        $responseDto = new AdminAgentScheduleActionPostResponseDto();
        $responseDto->item = AgentScheduleListItem::forSchedule(
            $schedule,
            $this->describePlaceOfAgentSchedule($schedule),
            $newestRunsOfSchedules->getByScheduleId($schedule->id),
            new DateTime()
        );
        return $responseDto;
    }

    protected function getScheduleApprovalsServiceOfEndpoints(): AgentScheduleApprovalsService
    {
        /** @var AgentScheduleApprovalsService $agentScheduleApprovalsService */
        $agentScheduleApprovalsService = DDDService::instance()->getService(AgentScheduleApprovalsService::class);
        return $agentScheduleApprovalsService;
    }

    protected function getAgentScheduleAdministrationServiceOfEndpoints(): AgentScheduleAdministrationService
    {
        /** @var AgentScheduleAdministrationService $agentScheduleAdministrationService */
        $agentScheduleAdministrationService = DDDService::instance()->getService(AgentScheduleAdministrationService::class);
        return $agentScheduleAdministrationService;
    }
}
