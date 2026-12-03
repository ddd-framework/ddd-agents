<?php

declare(strict_types=1);

namespace DDD\Presentation\Mcp\Client\Agents\Dtos;

use DDD\Domain\AI\Entities\Mandates\ScheduleOrders\ScheduleOrderPermissionProposal;
use DDD\Presentation\Base\Dtos\RequestDto;
use DDD\Presentation\Base\OpenApi\Attributes\Parameter;

/** Input of `startBackgroundTask`: the one-off background task's mission, its label and its report channel. */
class BackgroundTaskStartRequestDto extends RequestDto
{
    /** @var string|null The task's COMPLETE mission — write it like a full user request (the subject, the period and the result the owner wants), never a fragment; it becomes the background run's first message. Required — except with a purpose listed below, which brings its own instruction: then write only what the owner added or narrowed, or omit it */
    #[Parameter(in: Parameter::BODY, required: false)]
    public ?string $task = null;

    /** @var string|null 3-6 word label in the user's language shown in the owner's task list — ALWAYS provide it */
    #[Parameter(in: Parameter::BODY, required: false)]
    public ?string $title = null;

    /** @var string|null How the run's final report reaches the owner: EMAIL (default — mail to the owner's own address) or CHAT (the report appears only in the task list) */
    #[Parameter(in: Parameter::BODY, required: false)]
    public ?string $reportChannel = null;

    /** @var string|null The purpose every run starts with (its model, skills, seeded plan): pick one of the purposes listed below when the request fits its criteria, ask the owner when unsure; omit for the default */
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
