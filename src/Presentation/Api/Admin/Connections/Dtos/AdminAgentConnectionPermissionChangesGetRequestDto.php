<?php

declare(strict_types=1);

namespace DDD\Presentation\Api\Admin\Connections\Dtos;

use DDD\Presentation\Base\Dtos\RequestDto;
use DDD\Presentation\Base\OpenApi\Attributes\Parameter;

class AdminAgentConnectionPermissionChangesGetRequestDto extends RequestDto
{
    /** @var int|null Only this connection; empty = every connection the account sees, and the application's ceilings */
    #[Parameter(in: Parameter::QUERY, required: false)]
    public ?int $connectionId = null;

    /** @var string|null Comma-separated kinds (PURPOSE, LEVEL, RELEASE, REFUSED, ON_REQUEST, …) */
    #[Parameter(in: Parameter::QUERY, required: false)]
    public ?string $kinds = null;

    #[Parameter(in: Parameter::QUERY, required: false)]
    public ?string $capability = null;

    #[Parameter(in: Parameter::QUERY, required: false)]
    public ?int $agentSpaceId = null;

    /** @var bool Without the refusals */
    #[Parameter(in: Parameter::QUERY, required: false)]
    public bool $withoutRefusals = false;

    /** @var string|null From this moment on (inclusive): a date `2030-12-01` (its start) or a time with offset (ISO 8601) */
    #[Parameter(in: Parameter::QUERY, required: false)]
    public ?string $since = null;

    /** @var string|null Up to this moment (exclusive): a date `2030-12-09` (the whole day included) or a time with offset (ISO 8601) */
    #[Parameter(in: Parameter::QUERY, required: false)]
    public ?string $until = null;

    /** @var int|null Only entries this person changed or the agent acted for */
    #[Parameter(in: Parameter::QUERY, required: false)]
    public ?int $accountId = null;

    /** @var int At most this many (the export ignores it and reads up to its own maximum) */
    #[Parameter(in: Parameter::QUERY, required: false)]
    public int $limit = 100;

    #[Parameter(in: Parameter::QUERY, required: false)]
    public int $offset = 0;
}
