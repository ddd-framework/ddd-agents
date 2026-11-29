<?php

declare(strict_types=1);

namespace DDD\Presentation\Api\Admin\Conversations\Dtos;

use DDD\Domain\AI\Entities\Conversations\Messages\RunSettings;
use DDD\Presentation\Base\Dtos\RestResponseDto;
use DDD\Presentation\Base\OpenApi\Attributes\Parameter;

/**
 * The run settings of an agent conversation after an admin set some of them.
 */
class AdminAgentConversationRunSettingsPostResponseDto extends RestResponseDto
{
    /** @var RunSettings|null The run settings of the conversation; null when it has none */
    #[Parameter(in: Parameter::RESPONSE, required: false)]
    public ?RunSettings $runSettings = null;
}
