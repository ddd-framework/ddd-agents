<?php

declare(strict_types=1);

namespace DDD\Presentation\Api\Admin\SkillCatalog\Dtos;

use DDD\Domain\AI\Entities\Skills\Catalog\AISkillCatalogSkillLoadCounts;
use DDD\Infrastructure\Base\DateTime\Date;
use DDD\Presentation\Base\Dtos\RestResponseDto;
use DDD\Presentation\Base\OpenApi\Attributes\Parameter;

/**
 * How often each skill was asked for through the skill-loading tool in a period: the loads the model asked for, not
 * the preloads ({@see AISkillCatalogSkillLoadCounts}).
 */
class AdminAgentSkillLoadCountsGetResponseDto extends RestResponseDto
{
    /** @var Date The first day of the period (inclusive) */
    #[Parameter(in: Parameter::RESPONSE, required: true)]
    public Date $rangeFrom;

    /** @var Date The last day of the period (inclusive) */
    #[Parameter(in: Parameter::RESPONSE, required: true)]
    public Date $rangeTo;

    /** @var bool False when the generated tool columns of the message table are missing on this database: no counts */
    #[Parameter(in: Parameter::RESPONSE, required: true)]
    public bool $isLoadCountDataAvailable = true;

    /** @var AISkillCatalogSkillLoadCounts The counts, the most loaded skill first */
    #[Parameter(in: Parameter::RESPONSE, required: true)]
    public AISkillCatalogSkillLoadCounts $loadCounts;
}
