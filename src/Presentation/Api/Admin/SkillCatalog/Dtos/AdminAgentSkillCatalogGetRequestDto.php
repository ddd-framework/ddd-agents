<?php

declare(strict_types=1);

namespace DDD\Presentation\Api\Admin\SkillCatalog\Dtos;

use DDD\Presentation\Base\Dtos\RequestDto;
use DDD\Presentation\Base\OpenApi\Attributes\Parameter;

/** The request for the skill catalog or its shared blocks. */
class AdminAgentSkillCatalogGetRequestDto extends RequestDto
{
    /**
     * @var bool Build the answer again instead of answering from the cache. The catalog is cached while the skill
     * files, their bound packages and the tool overlays are unchanged, for at most five minutes; a changed tool
     * class or purpose file is visible after that time or with this parameter.
     */
    #[Parameter(in: Parameter::QUERY, required: false)]
    public bool $refresh = false;
}
