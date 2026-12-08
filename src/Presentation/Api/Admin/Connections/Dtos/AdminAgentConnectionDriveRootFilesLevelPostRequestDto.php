<?php

declare(strict_types=1);

namespace DDD\Presentation\Api\Admin\Connections\Dtos;

use DDD\Presentation\Base\Dtos\RequestDto;
use DDD\Presentation\Base\OpenApi\Attributes\Parameter;

class AdminAgentConnectionDriveRootFilesLevelPostRequestDto extends RequestDto
{
    /** @var int The place (a root of the connection) */
    #[Parameter(in: Parameter::PATH, required: true)]
    public int $driveRootId;

    /**
     * @var string|null The FILES level of the place: READ (the agent reads, every write is refused), WRITE_WITH_APPROVAL
     * (every write the connection allows, a delete included, each with the owner's consent) or SEND_BY_RULE (every
     * write the connection allows without consent; only while the connection's own FILES level is SEND_BY_RULE).
     * Null or left out: as the connection. A level above the connection's own FILES level is refused (400).
     */
    #[Parameter(in: Parameter::BODY, required: false)]
    public ?string $filesLevel = null;
}
