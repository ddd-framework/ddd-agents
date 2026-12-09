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
     * with it (the space's team share: READ, DRAFT, WRITE_WITH_APPROVAL, …). The share follows the connection: the
     * connection's own FILES level is stored "as the connection" (`teamFilesLevel` null: it follows every later change
     * of the connection's level, up and down); a lower level is a fixed cap; a level above the connection's is refused
     * (400). Null keeps the stored level, "as the connection" for the first root of the space. Without effect where the
     * whole connection is shared. It is the SPACE's ceiling for all its released roots and never writes a place's own
     * level (`filesLevel` of the root, set with `POST driveRoots/{id}/filesLevel`): in the space the agent works with
     * the lowest of the connection's level, this ceiling and the place's level (`effectiveTeamFilesLevel`).
     */
    #[Parameter(in: Parameter::BODY, required: false)]
    public ?string $filesLevel = null;
}
