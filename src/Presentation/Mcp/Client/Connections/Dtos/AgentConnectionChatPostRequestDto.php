<?php

declare(strict_types=1);

namespace DDD\Presentation\Mcp\Client\Connections\Dtos;

use DDD\Presentation\Base\Dtos\RequestDto;
use DDD\Presentation\Base\OpenApi\Attributes\Parameter;

class AgentConnectionChatPostRequestDto extends RequestDto
{
    /** @var string|null The connection by its name or id (listConnections); omitted = the only or default one */
    #[Parameter(in: Parameter::BODY, required: false)]
    public ?string $connection = null;
    #[Parameter(in: Parameter::BODY, required: true)]
    public string $channelId = '';
    /** @var string|null Reply into this thread */
    #[Parameter(in: Parameter::BODY, required: false)]
    public ?string $threadId = null;
    /** @var string The message; with files it is the comment above them (may be empty then) */
    #[Parameter(in: Parameter::BODY, required: false)]
    public string $text = '';
    /**
     * @var string[] Files posted with the message, in ONE message (at most 20 by default; Slack shows 10 per message, more follow in further messages of the thread): each a file reference (drive/812,
     * images/901, chatfile/…) or a path of the own drive
     */
    #[Parameter(in: Parameter::BODY, required: false)]
    public array $files = [];
}
