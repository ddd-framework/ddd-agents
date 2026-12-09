<?php

declare(strict_types=1);

namespace DDD\Presentation\Api\Admin\Conversations\Dtos;

use DDD\Presentation\Base\Dtos\RestResponseDto;
use DDD\Presentation\Base\OpenApi\Attributes\Parameter;

/**
 * The read grant of a conversation's change signal for a reader who only looks (an admin's inspection, the transcript
 * of a chat connection): a token of the application's realtime transport and the node it reads. The signal carries
 * ids and a status only; the reader reads the content through the routes that check its rights.
 */
class AdminAgentConversationRealtimeTokenGetResponseDto extends RestResponseDto
{
    /** @var string The token of the realtime transport (e.g. a custom token to sign in with) */
    #[Parameter(in: Parameter::RESPONSE, required: true)]
    public string $token;

    /** @var string The node to listen to (use as is, never derive it) */
    #[Parameter(in: Parameter::RESPONSE, required: true)]
    public string $path;

    /** @var int The conversation the node belongs to: the root of the delegation tree */
    #[Parameter(in: Parameter::RESPONSE, required: true)]
    public int $conversationId;

    /** @var int How long the token can be exchanged for a session, in seconds */
    #[Parameter(in: Parameter::RESPONSE, required: true)]
    public int $expiresInSeconds;
}
