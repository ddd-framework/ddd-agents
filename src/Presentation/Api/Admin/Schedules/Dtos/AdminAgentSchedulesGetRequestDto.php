<?php

declare(strict_types=1);

namespace DDD\Presentation\Api\Admin\Schedules\Dtos;

use DDD\Presentation\Base\Dtos\RequestDto;
use DDD\Presentation\Base\OpenApi\Attributes\Parameter;

/** The request for the list of schedules: an optional filter on the place a schedule lives in. */
class AdminAgentSchedulesGetRequestDto extends RequestDto
{
    /** @var string|null Only the schedules of places of this kind (a kind the application names); omitted = every place */
    #[Parameter(in: Parameter::QUERY, required: false)]
    public ?string $placeKind = null;

    /** @var int|null With `placeKind`: only the place of this record of the application */
    #[Parameter(in: Parameter::QUERY, required: false)]
    public ?int $recordId = null;

    /**
     * @var string|null Whose schedules: `own` (the signed-in account's, the default) or `all` (the schedules of every
     * account, with the owner on each row; refused with 403 unless the application allows it for the account)
     */
    #[Parameter(in: Parameter::QUERY, required: false)]
    public ?string $scope = null;
}
