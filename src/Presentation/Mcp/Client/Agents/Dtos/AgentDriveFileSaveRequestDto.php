<?php

declare(strict_types=1);

namespace DDD\Presentation\Mcp\Client\Agents\Dtos;

use DDD\Domain\AI\Entities\Drives\AgentDriveCopyOrders;
use DDD\Presentation\Base\Dtos\RequestDto;
use DDD\Presentation\Base\OpenApi\Attributes\Parameter;

/**
 * Input of `copyFiles`: files copied into a folder of another drive space (or of the own drive), on the server — one
 * target (`paths` + `to`) or several (`copies`), never both.
 */
class AgentDriveFileSaveRequestDto extends RequestDto
{
    /** @var string[] The files to copy: workspace paths (`reports/Assignments.xlsx`, `drivespaces/library/Brand/Logo.svg`) or references (`drive/<id>`, or `<source>/<id>` of another file source such as `images/901`); at most 50. Leave it out when you pass `copies` */
    #[Parameter(in: Parameter::BODY, required: false)]
    public array $paths = [];

    /** @var string The target folder: `drivespaces/<space>/<folder>` or a folder of the own drive (`lib/brand`). Leave it out when you pass `copies` */
    #[Parameter(in: Parameter::BODY, required: false)]
    public string $to = '';

    /** @var AgentDriveCopyOrders|null Several targets in one call instead of `paths` + `to`: each `{paths, to}`; at most 10 targets and 200 files and folders over all of them by default (a refusal names this server's limits); one yes of the owner covers every target that needs one */
    #[Parameter(in: Parameter::BODY, required: false)]
    public ?AgentDriveCopyOrders $copies = null;
}
