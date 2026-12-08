<?php

declare(strict_types=1);

namespace DDD\Presentation\Api\Admin\Connections\Dtos;

use DDD\Presentation\Base\Dtos\RequestDto;
use DDD\Presentation\Base\OpenApi\Attributes\Parameter;

class AdminAgentConnectionDriveRootReleasePostRequestDto extends RequestDto
{
    #[Parameter(in: Parameter::PATH, required: true)]
    public int $driveRootId;

    /** @var int The agent space that may use the root (one of `releasableAgentSpaceIds`) */
    #[Parameter(in: Parameter::BODY, required: true)]
    public int $agentSpaceId;

    /**
     * @var string|null The FILES level the space gets for its released roots while the whole connection is not shared
     * with it (READ, DRAFT, WRITE_WITH_APPROVAL, …; never above the connection's own FILES level); null keeps the
     * stored level, READ for the first root of the space. Without effect where the whole connection is shared. It is the
     * SPACE's ceiling for all its released roots and never writes a place's own level (`filesLevel` of the root, set with
     * `POST driveRoots/{id}/filesLevel`): in the space the agent works with the lowest of the connection's level, this
     * ceiling and the place's level.
     */
    #[Parameter(in: Parameter::BODY, required: false)]
    public ?string $filesLevel = null;
}
