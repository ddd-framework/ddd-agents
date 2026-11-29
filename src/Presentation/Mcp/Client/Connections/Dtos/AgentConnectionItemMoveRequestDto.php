<?php

declare(strict_types=1);

namespace DDD\Presentation\Mcp\Client\Connections\Dtos;

use DDD\Presentation\Base\Dtos\RequestDto;
use DDD\Presentation\Base\OpenApi\Attributes\Parameter;

class AgentConnectionItemMoveRequestDto extends RequestDto
{
    /** @var string|null The drive connection by its name or id (listConnections); omitted = the one the item's reference names */
    #[Parameter(in: Parameter::BODY, required: false)]
    public ?string $connection = null;
    /** @var string The file or folder to move: the reference findFiles or listFiles answered (`external/<id>`) or its path (`drivespaces/<name>/…`) */
    #[Parameter(in: Parameter::BODY, required: true)]
    public string $itemId = '';
    /** @var string The folder it moves into, in the same drive: a reference (`external/<id>`) or a path (`drivespaces/<name>/…`) */
    #[Parameter(in: Parameter::BODY, required: true)]
    public string $targetFolderId = '';
}
