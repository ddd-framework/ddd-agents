<?php

declare(strict_types=1);

namespace DDD\Presentation\Mcp\Client\Connections\Dtos;

use DDD\Presentation\Base\Dtos\RequestDto;
use DDD\Presentation\Base\OpenApi\Attributes\Parameter;

class AgentConnectionItemRenameRequestDto extends RequestDto
{
    /** @var string|null The drive connection by its name or id (listConnections); omitted = the one the item's reference names */
    #[Parameter(in: Parameter::BODY, required: false)]
    public ?string $connection = null;
    /** @var string The file or folder: the reference findFiles or listFiles answered (`external/<id>`) or its path (`drivespaces/<name>/…`) */
    #[Parameter(in: Parameter::BODY, required: true)]
    public string $itemId = '';
    /** @var string The new name, with its extension (e.g. "Logo Stadtwerke alt.png") */
    #[Parameter(in: Parameter::BODY, required: true)]
    public string $newName = '';
}
