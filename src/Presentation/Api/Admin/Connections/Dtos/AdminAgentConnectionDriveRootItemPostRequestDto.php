<?php

declare(strict_types=1);

namespace DDD\Presentation\Api\Admin\Connections\Dtos;

use DDD\Presentation\Base\Dtos\RequestDto;
use DDD\Presentation\Base\OpenApi\Attributes\Parameter;

class AdminAgentConnectionDriveRootItemPostRequestDto extends RequestDto
{
    #[Parameter(in: Parameter::PATH, required: true)]
    public int $connectionId;

    /** @var string The item of the root; not sent for a rule root (`rootKind`) */
    #[Parameter(in: Parameter::BODY, required: false)]
    public string $itemId = '';

    /**
     * @var string|null Removing only: a rule root (ALL_SHARED_DRIVES, WHOLE_ACCOUNT, MY_DRIVE) instead of an item; the active
     * rule root of that kind is removed
     */
    #[Parameter(in: Parameter::BODY, required: false)]
    public ?string $rootKind = null;

    /** Whether the request names a rule root instead of one item */
    public function isRuleRoot(): bool
    {
        return in_array($this->rootKind, AdminAgentConnectionDriveRootPostRequestDto::RULE_ROOT_KINDS, true);
    }
}
