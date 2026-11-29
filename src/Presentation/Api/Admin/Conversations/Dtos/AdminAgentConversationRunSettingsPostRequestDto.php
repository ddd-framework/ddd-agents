<?php

declare(strict_types=1);

namespace DDD\Presentation\Api\Admin\Conversations\Dtos;

use DDD\Domain\AI\Entities\Conversations\Messages\RunSettingsOverride;
use DDD\Presentation\Base\Dtos\RequestDto;
use DDD\Presentation\Base\OpenApi\Attributes\Parameter;

/**
 * Sets run settings on one agent conversation as an admin.
 */
class AdminAgentConversationRunSettingsPostRequestDto extends RequestDto
{
    /** @var int The id of the AIConversation */
    #[Parameter(in: Parameter::PATH, required: true)]
    public int $aiConversationId;

    /** @var RunSettingsOverride The run settings to set; a field left out stays as it is */
    #[Parameter(in: Parameter::BODY, required: true)]
    public RunSettingsOverride $runSettingsOverride;
}
