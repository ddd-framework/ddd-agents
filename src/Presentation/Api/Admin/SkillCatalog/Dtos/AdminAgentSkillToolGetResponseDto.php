<?php

declare(strict_types=1);

namespace DDD\Presentation\Api\Admin\SkillCatalog\Dtos;

use DDD\Domain\AI\Entities\Skills\Catalog\AISkillToolDocumentation;
use DDD\Presentation\Base\Dtos\RestResponseDto;
use DDD\Presentation\Base\OpenApi\Attributes\Parameter;

/** The documentation of one tool: the wire schema the model receives, where its tokens lie, its skill and package. */
class AdminAgentSkillToolGetResponseDto extends RestResponseDto
{
    /** @var AISkillToolDocumentation The documentation */
    #[Parameter(in: Parameter::RESPONSE, required: true)]
    public AISkillToolDocumentation $documentation;
}
