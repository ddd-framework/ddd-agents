<?php

declare(strict_types=1);

namespace DDD\Presentation\Mcp\Client\Connections\Dtos;

use DDD\Presentation\Base\Dtos\RequestDto;
use DDD\Presentation\Base\OpenApi\Attributes\Parameter;

class AgentConnectionFileCreateRequestDto extends RequestDto
{
    /** @var string|null The connection by its name or id (listConnections); omitted = the only or default one */
    #[Parameter(in: Parameter::BODY, required: false)]
    public ?string $connection = null;
    #[Parameter(in: Parameter::BODY, required: true)]
    public string $name = '';
    #[Parameter(in: Parameter::BODY, required: true)]
    public string $text = '';
    /** @var string|null The target folder: its path (`drivespaces/Sales/Notes`) or reference (`external/23`); omitted = the released root */
    #[Parameter(in: Parameter::BODY, required: false)]
    public ?string $parentFolderId = null;
}
