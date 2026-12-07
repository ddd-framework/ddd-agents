<?php

declare(strict_types=1);

namespace DDD\Domain\AI\Exceptions\Connections;

use DDD\Infrastructure\Exceptions\BadRequestException;

/**
 * The grant cannot be refreshed: the connection is EXPIRED and its account must connect again (no refresh token).
 * A refusal of the refresh by the provider is the subclass {@see AgentConnectionGrantRevokedException} (since 0.25.0).
 */
class AgentConnectionExpiredException extends BadRequestException
{
}
