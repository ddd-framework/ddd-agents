<?php

declare(strict_types=1);

namespace DDD\Domain\AI\Exceptions\Connections;

/**
 * An answer of the provider passed the cap our client reads (an IMAP answer or literal): refused while it arrived,
 * nothing cut. Our own limit, never counted against the connection.
 */
class AgentConnectionResponseTooLargeException extends AgentConnectionInternalFailureException
{
}
