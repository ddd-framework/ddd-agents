<?php

declare(strict_types=1);

namespace DDD\Presentation\Mcp\Client\Agents\Dtos;

use DDD\Domain\AI\Entities\MCPPackages\MCPEmptyStringIsValue;
use DDD\Domain\AI\Entities\Mandates\ScheduleOrders\ScheduleOrderPermissionProposal;
use DDD\Presentation\Base\Dtos\RequestDto;
use DDD\Presentation\Base\OpenApi\Attributes\Parameter;
use Symfony\Component\Validator\Constraints\NotNull;

/** Input of `updateTaskSchedule`: an IN-PLACE edit of an existing task schedule. Only the sent fields change. */
class TaskScheduleUpdateRequestDto extends RequestDto
{
    /** @var int|null The schedule id to change (from getTaskSchedules) */
    #[Parameter(in: Parameter::BODY, required: true)]
    #[NotNull]
    public ?int $scheduleId = null;

    /** @var string|null New COMPLETE task mission (replaces the old one entirely — write it like a full user request); omit to keep the current task */
    #[Parameter(in: Parameter::BODY, required: false)]
    public ?string $task = null;

    /** @var string|null New 3-6 word label */
    #[Parameter(in: Parameter::BODY, required: false)]
    public ?string $title = null;

    /** @var string|null New cron expression (e.g. "0 8 * * 5") — RECURRING schedules only; within the account's firing cap per day (the tool names it when exceeded) */
    #[Parameter(in: Parameter::BODY, required: false)]
    public ?string $cronSchedule = null;

    /** @var string|null ONE-TIME, not run yet: new LOCAL time "YYYY-MM-DD HH:MM"; or runInMinutes */
    #[Parameter(in: Parameter::BODY, required: false)]
    public ?string $runAtLocalTime = null;

    /** @var int|null ONE-TIME, not run yet: new start in minutes from now; or runAtLocalTime */
    #[Parameter(in: Parameter::BODY, required: false)]
    public ?int $runInMinutes = null;

    /** @var string|null New done criteria (plain language, judged after each run); pass an empty string to remove them (the schedule then runs until expiry or cancel) */
    #[Parameter(in: Parameter::BODY, required: false)]
    #[MCPEmptyStringIsValue]
    public ?string $doneCriteria = null;

    /** @var string|null New report channel EMAIL or CHAT (future runs) */
    #[Parameter(in: Parameter::BODY, required: false)]
    public ?string $reportChannel = null;

    /** @var string|null IANA zone, as for scheduleOneTimeTask */
    #[Parameter(in: Parameter::BODY, required: false)]
    public ?string $timezoneIdentifier = null;

    /** @var string|null New purpose of the future runs, picked as for scheduleOneTimeTask (the purposes below); "Schedule.Run" = the default */
    #[Parameter(in: Parameter::BODY, required: false)]
    public ?string $purposeName = null;

    /**
     * @var ScheduleOrderPermissionProposal[] What the runs may do WITHOUT asking once the owner approves the task:
     * MAIL_SEND to named addresses, FILE_WRITE into ONE folder (its id), CHAT_POST into named channels (ids) — each
     * through one connection (listConnections); ACTION_CLASS for an action class of this application (actionClass +
     * scope, no connection). Only what the task needs; everything else a run wants waits for a
     * person. Send it only to change them (the task then waits for a new approval); [] removes every permission.
     */
    #[Parameter(in: Parameter::BODY, required: false)]
    public ?array $permissions = null;
}
