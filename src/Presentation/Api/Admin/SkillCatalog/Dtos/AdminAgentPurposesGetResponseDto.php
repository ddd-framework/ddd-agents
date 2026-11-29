<?php

declare(strict_types=1);

namespace DDD\Presentation\Api\Admin\SkillCatalog\Dtos;

use DDD\Domain\AI\Entities\Skills\Catalog\AISkillCatalogPurposeUsage;
use DDD\Domain\AI\Entities\Skills\Catalog\AISkillCatalogPurposeUsages;
use DDD\Infrastructure\Base\DateTime\Date;
use DDD\Presentation\Base\Dtos\RestResponseDto;
use DDD\Presentation\Base\OpenApi\Attributes\Parameter;

/**
 * The registered purposes with their runs of a period. A run is a root conversation started with the purpose; it
 * counts as finished when the conversation is closed as completed
 * ({@see AISkillCatalogPurposeUsage}).
 */
class AdminAgentPurposesGetResponseDto extends RestResponseDto
{
    /** @var Date The first day of the period (inclusive) */
    #[Parameter(in: Parameter::RESPONSE, required: true)]
    public Date $rangeFrom;

    /** @var Date The last day of the period (inclusive) */
    #[Parameter(in: Parameter::RESPONSE, required: true)]
    public Date $rangeTo;

    /** @var AISkillCatalogPurposeUsages The purposes, in the order of the registry */
    #[Parameter(in: Parameter::RESPONSE, required: true)]
    public AISkillCatalogPurposeUsages $purposes;
}
