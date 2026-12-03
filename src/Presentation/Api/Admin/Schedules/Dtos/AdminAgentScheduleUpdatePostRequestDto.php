<?php

declare(strict_types=1);

namespace DDD\Presentation\Api\Admin\Schedules\Dtos;

use DDD\Domain\AI\Entities\Mandates\ScheduleOrders\ScheduleOrderPermissionProposal;
use DDD\Presentation\Base\Dtos\RequestDto;
use DDD\Presentation\Base\OpenApi\Attributes\Parameter;
use Symfony\Component\Validator\Constraints\Length;
use Symfony\Component\Validator\Constraints\Regex;

/**
 * The change of one schedule: only what is sent is changed. A change of what the order binds (task, done criteria,
 * timing, zone, run purpose) or of the permissions ends an approved order: the schedule waits for its owner's approval of the new
 * draft (PENDING_APPROVAL). Title and cost cap are no part of the order.
 */
class AdminAgentScheduleUpdatePostRequestDto extends RequestDto
{
    /** @var int The id of the schedule */
    #[Parameter(in: Parameter::PATH, required: true)]
    public int $scheduleId;

    /** @var string|null The new title */
    #[Parameter(in: Parameter::BODY, required: false)]
    #[Length(max: 60)]
    public ?string $title = null;

    /** @var string|null The new task text */
    #[Parameter(in: Parameter::BODY, required: false)]
    public ?string $task = null;

    /** @var string|null The new cron expression of a recurring schedule */
    #[Parameter(in: Parameter::BODY, required: false)]
    public ?string $cronSchedule = null;

    /** @var string|null The new moment of a one-time task that has not run, in the schedule's time zone (`YYYY-MM-DD HH:MM`) */
    #[Parameter(in: Parameter::BODY, required: false)]
    #[Regex(pattern: '/^\d{4}-\d{2}-\d{2} \d{2}:\d{2}$/', message: 'runAtLocalTime is a moment in the form YYYY-MM-DD HH:MM.')]
    public ?string $runAtLocalTime = null;

    /** @var string|null The new done criteria; an empty string removes them */
    #[Parameter(in: Parameter::BODY, required: false)]
    public ?string $doneCriteria = null;

    /** @var string|null The new IANA time zone the schedule fires in */
    #[Parameter(in: Parameter::BODY, required: false)]
    public ?string $timezoneIdentifier = null;

    /**
     * @var string|null The new run purpose (a name of `GET /runPurposes`); empty or `Schedule.Run` = the default run of
     * a task; omitted = unchanged. It is part of the order: a change asks the owner for a new approval.
     */
    #[Parameter(in: Parameter::BODY, required: false)]
    public ?string $purposeName = null;

    /** @var float|null The new cost cap of each run in US dollars; 0 removes it; omitted = unchanged */
    #[Parameter(in: Parameter::BODY, required: false)]
    public ?float $perRunCostCapUsd = null;

    /**
     * @var ScheduleOrderPermissionProposal[] The new permissions of the order (the complete list; an empty list
     * = the runs only report); omitted = unchanged. A change asks the owner for a new approval.
     */
    #[Parameter(in: Parameter::BODY, required: false)]
    public ?array $permissions = null;
}
