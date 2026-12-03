<?php

declare(strict_types=1);

namespace DDD\Presentation\Mcp\Client\Agents\Dtos;

use DDD\Domain\AI\Entities\Mandates\ScheduleOrders\ScheduleOrderPermissionProposal;
use DDD\Presentation\Base\Dtos\RequestDto;
use DDD\Presentation\Base\OpenApi\Attributes\Parameter;

/** Input of `createRecurringTaskSchedule`: a recurring background task on a cron. */
class RecurringTaskScheduleCreateRequestDto extends RequestDto
{
    /** @var string|null The task's COMPLETE mission for EVERY run — write it like a full user request; each firing spawns a fresh background run with this as its first message. Required — except with a purpose listed below, which brings its own instruction: then write only what the owner added or narrowed, or omit it */
    #[Parameter(in: Parameter::BODY, required: false)]
    public ?string $task = null;

    /** @var string|null 3-6 word label, ALWAYS provide it */
    #[Parameter(in: Parameter::BODY, required: false)]
    public ?string $title = null;

    /** @var string|null Standard cron expression for the firing times (e.g. "0 7 * * 1" = every Monday 07:00), digits in the local time. Required — except with a purpose listed below that has a default rhythm and a request that names none */
    #[Parameter(in: Parameter::BODY, required: false)]
    public ?string $cronSchedule = null;

    /** @var string|null When the schedule counts as DONE and stops (plain language, judged after each run) — omit for an open-ended recurring task */
    #[Parameter(in: Parameter::BODY, required: false)]
    public ?string $doneCriteria = null;

    /** @var int|null Maximum number of runs before the schedule closes. A task that keeps running has no cap: omit it (0 counts as omitted) */
    #[Parameter(in: Parameter::BODY, required: false)]
    public ?int $maxRuns = null;

    /** @var string|null EMAIL (default) or CHAT, as for scheduleOneTimeTask */
    #[Parameter(in: Parameter::BODY, required: false)]
    public ?string $reportChannel = null;

    /** @var string|null IANA zone, as for scheduleOneTimeTask */
    #[Parameter(in: Parameter::BODY, required: false)]
    public ?string $timezoneIdentifier = null;

    /** @var string|null The purpose every run starts with, picked as for scheduleOneTimeTask (the purposes below) */
    #[Parameter(in: Parameter::BODY, required: false)]
    public ?string $purposeName = null;

    /** @var int|null The space the task works for; omit it for the space this conversation works for */
    #[Parameter(in: Parameter::BODY, required: false)]
    public ?int $agentSpaceId = null;

    /**
     * @var ScheduleOrderPermissionProposal[] What the runs may do WITHOUT asking once the owner approves the task:
     * MAIL_SEND to named addresses, FILE_WRITE into ONE folder (its id), CHAT_POST into named channels (ids) — each
     * through one connection (listConnections); ACTION_CLASS for an action class of this application (actionClass +
     * scope, no connection). Only what the task needs; everything else a run wants waits for a
     * person. Omit it for a task that only reports.
     */
    #[Parameter(in: Parameter::BODY, required: false)]
    public array $permissions = [];
}
