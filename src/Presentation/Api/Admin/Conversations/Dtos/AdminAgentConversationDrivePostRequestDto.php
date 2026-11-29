<?php

declare(strict_types=1);

namespace DDD\Presentation\Api\Admin\Conversations\Dtos;

use DDD\Domain\AI\Entities\Conversations\Messages\RunSettingsOverride;
use DDD\Presentation\Base\Dtos\RequestDto;
use DDD\Presentation\Base\OpenApi\Attributes\Parameter;

/**
 * Drives one agent conversation as an admin: writes a message into it and runs the turn.
 */
class AdminAgentConversationDrivePostRequestDto extends RequestDto
{
    /** @var int The id of the AIConversation */
    #[Parameter(in: Parameter::PATH, required: true)]
    public int $aiConversationId;

    /** @var string The message written into the conversation */
    #[Parameter(in: Parameter::BODY, required: true)]
    public string $message;

    /** @var string|null The model the conversation runs on from now; omitted = unchanged */
    #[Parameter(in: Parameter::BODY, required: false)]
    public ?string $aiModelName = null;

    /** @var bool|null Whether the budget check is lifted for the conversation; omitted = unchanged */
    #[Parameter(in: Parameter::BODY, required: false)]
    public ?bool $budgetBypass = null;

    /** @var int|null Truncate the conversation from this position (`indexInConversation`) before the message is written; omitted = no truncation */
    #[Parameter(in: Parameter::BODY, required: false)]
    public ?int $truncateFromIndex = null;

    /** @var RunSettingsOverride|null Run settings to set on the conversation before the turn; omitted = unchanged */
    #[Parameter(in: Parameter::BODY, required: false)]
    public ?RunSettingsOverride $runSettingsOverride = null;

    /** @var bool Whether the turn runs on a worker (true) or inside this request (false) */
    #[Parameter(in: Parameter::BODY, required: false)]
    public bool $async = true;
}
