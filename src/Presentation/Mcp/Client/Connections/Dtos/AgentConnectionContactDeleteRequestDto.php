<?php

declare(strict_types=1);

namespace DDD\Presentation\Mcp\Client\Connections\Dtos;

use DDD\Presentation\Base\Dtos\RequestDto;
use DDD\Presentation\Base\OpenApi\Attributes\Parameter;

class AgentConnectionContactDeleteRequestDto extends RequestDto
{
    /** @var string|null The connection by its name or id (listConnections); omitted = the only or default one */
    #[Parameter(in: Parameter::BODY, required: false)]
    public ?string $connection = null;
    /** @var string The contactId (My Contacts) */
    #[Parameter(in: Parameter::BODY, required: true)]
    public string $contactId = '';
    /** @var string|null One short line the owner reads on the proposal: why this change (plain text, at most 200 characters) */
    #[Parameter(in: Parameter::BODY, required: false)]
    public ?string $reason = null;
}
