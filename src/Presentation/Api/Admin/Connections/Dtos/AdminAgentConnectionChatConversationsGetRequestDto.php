<?php

declare(strict_types=1);

namespace DDD\Presentation\Api\Admin\Connections\Dtos;

use DDD\Presentation\Base\Dtos\RequestDto;
use DDD\Presentation\Base\OpenApi\Attributes\Parameter;

/** The chat conversations of a connection, filtered */
class AdminAgentConnectionChatConversationsGetRequestDto extends RequestDto
{
    #[Parameter(in: Parameter::PATH, required: true)]
    public int $connectionId;

    /** @var string|null The channel id (Slack `C…`) */
    #[Parameter(in: Parameter::QUERY, required: false)]
    public ?string $channelId = null;

    /** @var string|null CHANNEL, THREAD or DIRECT */
    #[Parameter(in: Parameter::QUERY, required: false)]
    public ?string $scope = null;

    /** @var string|null RUNNING, ENDED or LASTING (a conversation of an ALWAYS channel) */
    #[Parameter(in: Parameter::QUERY, required: false)]
    public ?string $state = null;

    /** @var int|null The person's account */
    #[Parameter(in: Parameter::QUERY, required: false)]
    public ?int $accountId = null;

    /** @var string|null The model of the conversation's newest answer */
    #[Parameter(in: Parameter::QUERY, required: false)]
    public ?string $aiModelName = null;

    /** @var string|null From this time (ISO 8601) */
    #[Parameter(in: Parameter::QUERY, required: false)]
    public ?string $from = null;

    /** @var string|null Until this time (ISO 8601) */
    #[Parameter(in: Parameter::QUERY, required: false)]
    public ?string $to = null;

    #[Parameter(in: Parameter::QUERY, required: false)]
    public int $limit = 100;
}
