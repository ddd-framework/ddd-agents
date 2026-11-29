<?php

declare(strict_types=1);

namespace DDD\Presentation\Api\Admin\SkillCatalog\Dtos;

use DDD\Domain\AI\Entities\Skills\Catalog\AISkillCatalog;
use DDD\Presentation\Base\Dtos\RestResponseDto;
use DDD\Presentation\Base\OpenApi\Attributes\Parameter;

/** The skill catalog: every skill with its packages, tools and token figures, grouped by purpose and namespace. */
class AdminAgentSkillCatalogGetResponseDto extends RestResponseDto
{
    /** @var AISkillCatalog The catalog */
    #[Parameter(in: Parameter::RESPONSE, required: true)]
    public AISkillCatalog $catalog;
}
