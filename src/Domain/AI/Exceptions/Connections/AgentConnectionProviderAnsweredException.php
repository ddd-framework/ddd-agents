<?php

declare(strict_types=1);

namespace DDD\Domain\AI\Exceptions\Connections;

/**
 * The provider ANSWERED with an error: an IMAP `NO`/`BAD`, an SMTP error code, a Slack `ok: false`, a token endpoint's
 * `error`. Only such answers (and HTTP error responses, {@see \DDD\Domain\AI\Services\Connections\AgentConnectionsService::isProviderAnsweredFailure()})
 * count against the connection and pause it at the limit; a failure of our own before or without an answer (a lock
 * held by another call, a cache without locks, a connect timeout, a closed socket) does not.
 */
class AgentConnectionProviderAnsweredException extends AgentConnectionProviderException
{
}
