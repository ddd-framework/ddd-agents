<?php

declare(strict_types=1);

namespace DDD\Presentation\Api\Admin\Connections\Dtos;

use DDD\Presentation\Base\Dtos\RequestDto;
use DDD\Presentation\Base\OpenApi\Attributes\Parameter;

/** Makes a connection the main (standard) connection of one capability in one place, or clears that (since 0.25.0; the owner's place since the connections redesign) */
class AdminAgentConnectionMainPostRequestDto extends RequestDto
{
    /** @var int The connection */
    #[Parameter(in: Parameter::PATH, required: true)]
    public int $connectionId;

    /** @var int|null The agent space the connection is shared with; null = the owner's own conversations */
    #[Parameter(in: Parameter::BODY, required: false)]
    public ?int $agentSpaceId = null;

    /** @var string The capability (MAIL, CALENDAR, CONTACTS, FILES, CHAT) */
    #[Parameter(in: Parameter::BODY, required: true)]
    public string $capability = '';

    /** @var bool True: the main connection there (the former main one of that space and capability is cleared); false: no longer */
    #[Parameter(in: Parameter::BODY, required: true)]
    public bool $isMain = true;
}
