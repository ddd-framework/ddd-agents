<?php

declare(strict_types=1);

namespace DDD\Domain\AI\Exceptions\Connections;

/**
 * The stored credentials of a connection cannot be used here: none stored, a system secret not set in this stage, a
 * key that does not decrypt them. A failure on our side, never counted against the connection; a subclass of
 * {@see AgentConnectionRefusedException}, so every existing catch still holds.
 */
class AgentConnectionCredentialsUnavailableException extends AgentConnectionRefusedException
{
}
