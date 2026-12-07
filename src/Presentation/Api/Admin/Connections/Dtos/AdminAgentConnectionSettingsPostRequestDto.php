<?php

declare(strict_types=1);

namespace DDD\Presentation\Api\Admin\Connections\Dtos;

use DDD\Domain\AI\Entities\Connections\AgentConnectionScopeBoundaries;
use DDD\Presentation\Base\Dtos\RequestDto;
use DDD\Presentation\Base\OpenApi\Attributes\Parameter;

class AdminAgentConnectionSettingsPostRequestDto extends RequestDto
{
    #[Parameter(in: Parameter::PATH, required: true)]
    public int $connectionId;
    #[Parameter(in: Parameter::BODY, required: false)]
    public ?string $displayName = null;
    /** @var string|null OWNER_ONLY or AGENT_SPACE */
    #[Parameter(in: Parameter::BODY, required: false)]
    public ?string $visibility = null;
    #[Parameter(in: Parameter::BODY, required: false)]
    public ?int $targetAgentSpaceId = null;
    /**
     * @var string[]|null With `visibility` AGENT_SPACE: the capabilities the space gets (MAIL, CALENDAR, CONTACTS,
     * FILES, …), each at READ unless the application lifts it, never above the connection's own level and what the
     * application allows. Required with AGENT_SPACE: null or an
     * empty list is refused (nothing named is nothing shared). The package's screens send it, nothing selected by default.
     */
    #[Parameter(in: Parameter::BODY, required: false)]
    public ?array $sharedCapabilities = null;
    /** @var AgentConnectionScopeBoundaries|null the boundaries (an empty set = the whole granted account); null = unchanged */
    #[Parameter(in: Parameter::BODY, required: false)]
    public ?AgentConnectionScopeBoundaries $scopeBoundaries = null;
    #[Parameter(in: Parameter::BODY, required: false)]
    public ?bool $isDefaultForItsCapabilities = null;
    #[Parameter(in: Parameter::BODY, required: false)]
    public ?bool $paused = null;
}
