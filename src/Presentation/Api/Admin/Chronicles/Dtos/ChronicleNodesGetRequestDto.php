<?php

declare(strict_types=1);

namespace DDD\Presentation\Api\Admin\Chronicles\Dtos;

use DDD\Domain\AI\Entities\Chronicles\ChronicleNodes;
use DDD\Presentation\Base\Dtos\RequestDto;
use DDD\Presentation\Base\QueryOptions\DtoQueryOptions;
use DDD\Presentation\Base\QueryOptions\DtoQueryOptionsTrait;

/** The chronicle entries the account reads: filter on area, periodType, periodFrom, periodTo, importance. */
#[DtoQueryOptions(baseEntity: ChronicleNodes::class)]
class ChronicleNodesGetRequestDto extends RequestDto
{
    use DtoQueryOptionsTrait;
}
