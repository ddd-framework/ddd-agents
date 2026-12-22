<?php

declare(strict_types=1);

namespace DDD\Tests\Agents\Integration\AgentSpaces\WorkingContexts;

use DDD\Presentation\Base\Dtos\RequestDto;

/** The request of an application's own tool that works on a project (its space): it declares the space argument. */
class ProjectNoteCreateRequestDto extends RequestDto
{
    /** @var int|null The space (project) the note is written into */
    public ?int $agentSpaceId = null;

    /** @var string The note */
    public string $text = '';
}
