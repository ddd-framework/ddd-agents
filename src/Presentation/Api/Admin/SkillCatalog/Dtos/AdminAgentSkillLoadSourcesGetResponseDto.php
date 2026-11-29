<?php

declare(strict_types=1);

namespace DDD\Presentation\Api\Admin\SkillCatalog\Dtos;

use DDD\Domain\AI\Entities\Skills\Catalog\AISkillCatalogSkillLoadSources;
use DDD\Infrastructure\Base\DateTime\Date;
use DDD\Presentation\Base\Dtos\RestResponseDto;
use DDD\Presentation\Base\OpenApi\Attributes\Parameter;

/**
 * How the skills came into conversations in a period, by source (the decision model's preloads, first pass and
 * follow-up passes, and the chat model's own loads), and the share of the preloading turns that used the preload
 * ({@see AISkillCatalogSkillLoadSources}).
 */
class AdminAgentSkillLoadSourcesGetResponseDto extends RestResponseDto
{
    /** @var Date The first day of the period (inclusive) */
    #[Parameter(in: Parameter::RESPONSE, required: true)]
    public Date $rangeFrom;

    /** @var Date The last day of the period (inclusive) */
    #[Parameter(in: Parameter::RESPONSE, required: true)]
    public Date $rangeTo;

    /** @var bool False when the turn events could not be read on this database: no figures */
    #[Parameter(in: Parameter::RESPONSE, required: true)]
    public bool $isLoadSourceDataAvailable = true;

    /** @var AISkillCatalogSkillLoadSources The sources, the skill the chat model loaded most often first */
    #[Parameter(in: Parameter::RESPONSE, required: true)]
    public AISkillCatalogSkillLoadSources $loadSources;
}
