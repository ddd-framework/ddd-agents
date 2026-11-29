<?php

declare(strict_types=1);

namespace DDD\Presentation\Api\Admin\SkillCatalog\Dtos;

use DDD\Presentation\Base\Dtos\RequestDto;
use DDD\Presentation\Base\OpenApi\Attributes\Parameter;

/** The request for the documentation of one tool. */
class AdminAgentSkillToolGetRequestDto extends RequestDto
{
    /** @var string The tool name as the model calls it */
    #[Parameter(in: Parameter::PATH, required: true)]
    public string $toolName = '';

    /** @var bool Build the documentation again instead of answering from the cache (after a change of a skill or tool that is not visible yet) */
    #[Parameter(in: Parameter::QUERY, required: false)]
    public bool $refresh = false;
}
