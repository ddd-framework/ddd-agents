<?php

declare(strict_types=1);

namespace DDD\Presentation\Api\Admin\SkillCatalog\Dtos;

use DDD\Domain\AI\Entities\Skills\Catalog\AISkillCatalogSharedBlocks;
use DDD\Presentation\Base\Dtos\RestResponseDto;
use DDD\Presentation\Base\OpenApi\Attributes\Parameter;

/** The system-context blocks that are sent once per turn instead of once per tool, with their token cost. */
class AdminAgentSkillSharedBlocksGetResponseDto extends RestResponseDto
{
    /** @var AISkillCatalogSharedBlocks The blocks */
    #[Parameter(in: Parameter::RESPONSE, required: true)]
    public AISkillCatalogSharedBlocks $sharedBlocks;
}
