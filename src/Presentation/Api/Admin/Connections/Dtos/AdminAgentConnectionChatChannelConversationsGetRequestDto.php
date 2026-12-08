<?php

declare(strict_types=1);

namespace DDD\Presentation\Api\Admin\Connections\Dtos;

use DDD\Presentation\Base\Dtos\RequestDto;
use DDD\Presentation\Base\OpenApi\Attributes\Parameter;

/** The chat conversations of one channel (its own conversation and its threads), newest first */
class AdminAgentConnectionChatChannelConversationsGetRequestDto extends RequestDto
{
    #[Parameter(in: Parameter::PATH, required: true)]
    public int $connectionId;

    /** @var string The channel id (Slack `C…`) */
    #[Parameter(in: Parameter::PATH, required: true)]
    public string $channelId = '';

    #[Parameter(in: Parameter::QUERY, required: false)]
    public int $limit = 200;
}
