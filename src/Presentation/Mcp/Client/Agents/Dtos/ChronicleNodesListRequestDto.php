<?php

declare(strict_types=1);

namespace DDD\Presentation\Mcp\Client\Agents\Dtos;

use DDD\Infrastructure\Base\DateTime\Date;
use DDD\Presentation\Base\OpenApi\Attributes\Parameter;
use DDD\Presentation\Mcp\Admin\Common\Dtos\AdminListRequestDto;

/** Which chronicle entries to list: every criterion optional. */
class ChronicleNodesListRequestDto extends AdminListRequestDto
{
    /** @var string|null OVERALL (across every area) or an area the description names; empty = every readable area */
    #[Parameter(in: Parameter::BODY, required: false)]
    public ?string $area = null;

    /** @var string|null DAY, WEEK, MONTH or YEAR; empty = every interval */
    #[Parameter(in: Parameter::BODY, required: false)]
    public ?string $interval = null;

    /** @var Date|null Entries whose period ends on or after this day */
    #[Parameter(in: Parameter::BODY, required: false)]
    public ?Date $from = null;

    /** @var Date|null Entries whose period starts on or before this day */
    #[Parameter(in: Parameter::BODY, required: false)]
    public ?Date $to = null;
}
