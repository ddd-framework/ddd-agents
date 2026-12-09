<?php

declare(strict_types=1);

namespace DDD\Presentation\Api\Admin\Connections\Dtos;

use DDD\Presentation\Base\Dtos\RequestDto;
use DDD\Presentation\Base\OpenApi\Attributes\Parameter;

class AdminAgentConnectionReadBoundaryPostRequestDto extends RequestDto
{
    #[Parameter(in: Parameter::PATH, required: true)]
    public int $connectionId;

    /** @var string "owner" (the connection's own boundary) or "space-<id>" (the boundary of its release there) */
    #[Parameter(in: Parameter::BODY, required: true)]
    public string $placeKey = '';

    /** @var string MAIL, CALENDAR, CONTACTS, FILES or CHAT */
    #[Parameter(in: Parameter::BODY, required: true)]
    public string $capability = '';

    /** @var string[] The label, calendar, contact group, folder or channel ids; empty = everything the level allows */
    #[Parameter(in: Parameter::BODY, required: false)]
    public array $values = [];
}
