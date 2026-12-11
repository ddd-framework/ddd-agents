<?php

declare(strict_types=1);

namespace DDD\Presentation\Api\Admin\Connections\Dtos;

use DDD\Presentation\Base\Dtos\RequestDto;
use DDD\Presentation\Base\OpenApi\Attributes\Parameter;

class AdminAgentConnectionDriveRootTeamLevelPostRequestDto extends RequestDto
{
    #[Parameter(in: Parameter::PATH, required: true)]
    public int $driveRootId;

    /** @var int The team's agent space (the folder must be shared with it) */
    #[Parameter(in: Parameter::BODY, required: true)]
    public int $agentSpaceId;

    /** @var string|null The folder's FILES level for the team (READ … SEND_BY_RULE); null = as the account */
    #[Parameter(in: Parameter::BODY, required: false)]
    public ?string $filesLevel = null;
}
