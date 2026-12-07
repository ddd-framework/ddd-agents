<?php

declare(strict_types=1);

namespace DDD\Presentation\Api\Admin\Connections\Dtos;

use DDD\Domain\AI\Entities\Connections\Adapters\AgentConnectionSlackChannels;
use DDD\Domain\AI\Entities\Connections\Adapters\AgentConnectionSlackWorkspaceRead;
use DDD\Presentation\Base\Dtos\RestResponseDto;
use DDD\Presentation\Base\OpenApi\Attributes\Parameter;

class AdminAgentConnectionSlackChannelsGetResponseDto extends RestResponseDto
{
    /** @var AgentConnectionSlackChannels The workspace's channels with the bot's membership; the released ones with their address and last activity */
    #[Parameter(in: Parameter::RESPONSE, required: true)]
    public AgentConnectionSlackChannels $channels;

    /** @var AgentConnectionSlackWorkspaceRead How the read went: read, missing scopes, rate limited, unavailable */
    #[Parameter(in: Parameter::RESPONSE, required: true)]
    public AgentConnectionSlackWorkspaceRead $workspaceRead;

    /** @var string|null The bot's name in the workspace (the handle of `/invite @…`); null when it could not be read */
    #[Parameter(in: Parameter::RESPONSE, required: false)]
    public ?string $botName = null;
}
