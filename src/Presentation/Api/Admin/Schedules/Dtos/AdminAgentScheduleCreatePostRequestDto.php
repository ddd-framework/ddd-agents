<?php

declare(strict_types=1);

namespace DDD\Presentation\Api\Admin\Schedules\Dtos;

use DDD\Domain\AI\Entities\Mandates\ScheduleOrders\ScheduleOrderPermissionProposal;
use DDD\Presentation\Base\Dtos\RequestDto;
use DDD\Presentation\Base\OpenApi\Attributes\Parameter;
use Symfony\Component\Validator\Constraints\Length;
use Symfony\Component\Validator\Constraints\NotBlank;
use Symfony\Component\Validator\Constraints\Regex;

/**
 * A new scheduled task from the owner's form: what it does, when, where it lives, what it may spend and what its runs
 * may do without asking. Exactly one of `cronSchedule` (recurring) and `runAtLocalTime` (one-time) is sent. The task
 * is saved as a DRAFT of its order; it runs only after its owner approved the draft the screen showed.
 */
class AdminAgentScheduleCreatePostRequestDto extends RequestDto
{
    /** @var string|null The title the lists show */
    #[Parameter(in: Parameter::BODY, required: false)]
    #[Length(max: 60)]
    public ?string $title = null;

    /** @var string|null What the runs do, in the owner's words (mission only: the timing has its own fields) */
    #[Parameter(in: Parameter::BODY, required: true)]
    #[NotBlank]
    public ?string $task = null;

    /** @var string|null When a run counts as done (optional) */
    #[Parameter(in: Parameter::BODY, required: false)]
    public ?string $doneCriteria = null;

    /** @var string|null The cron expression of a recurring task, in `timezoneIdentifier` (within the account's firing cap per day) */
    #[Parameter(in: Parameter::BODY, required: false)]
    public ?string $cronSchedule = null;

    /** @var string|null The moment of a one-time task in `timezoneIdentifier` (`YYYY-MM-DD HH:MM`) */
    #[Parameter(in: Parameter::BODY, required: false)]
    #[Regex(pattern: '/^\d{4}-\d{2}-\d{2} \d{2}:\d{2}$/', message: 'runAtLocalTime is a moment in the form YYYY-MM-DD HH:MM.')]
    public ?string $runAtLocalTime = null;

    /** @var string|null The IANA time zone the task fires in (e.g. `Europe/Berlin`); omitted = the zone of its place */
    #[Parameter(in: Parameter::BODY, required: false)]
    public ?string $timezoneIdentifier = null;

    /** @var string|null How each run reports: `CHAT` or `EMAIL` (an application may fix one) */
    #[Parameter(in: Parameter::BODY, required: false)]
    public ?string $reportChannel = null;

    /** @var float|null The cost cap of each run in US dollars; omitted or 0 = the plan-adaptive default */
    #[Parameter(in: Parameter::BODY, required: false)]
    public ?float $perRunCostCapUsd = null;

    /** @var int|null The most runs of a recurring task; omitted = until it is stopped */
    #[Parameter(in: Parameter::BODY, required: false)]
    public ?int $maxRuns = null;

    /** @var string|null Where the task lives: a kind of place the application names; omitted = the account itself */
    #[Parameter(in: Parameter::BODY, required: false)]
    public ?string $placeKind = null;

    /** @var int|null With `placeKind`: the record of the application the place belongs to */
    #[Parameter(in: Parameter::BODY, required: false)]
    public ?int $recordId = null;

    /**
     * @var string|null How the runs work: a run purpose of `GET /runPurposes` (e.g. `Stock.Reorder`); omitted, empty
     * or `Schedule.Run` = the default run of a task. A purpose the account may not give a task is refused (400).
     */
    #[Parameter(in: Parameter::BODY, required: false)]
    public ?string $purposeName = null;

    /**
     * @var ScheduleOrderPermissionProposal[] What the runs may do WITHOUT asking once the owner approved the task:
     * MAIL_SEND to named addresses, FILE_WRITE into ONE folder, CHAT_POST into named channels — each through one
     * connection of the account; ACTION_CLASS for an action class of the application (actionClass, scope, no connection). Empty = the runs only report; every outward step waits for a person.
     */
    #[Parameter(in: Parameter::BODY, required: false)]
    public array $permissions = [];
}
