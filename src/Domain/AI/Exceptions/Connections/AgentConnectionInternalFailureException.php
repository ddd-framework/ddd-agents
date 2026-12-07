<?php

declare(strict_types=1);

namespace DDD\Domain\AI\Exceptions\Connections;

/**
 * A provider call failed on our side, never reaching an outcome of the provider: the token refresh lock held by
 * another call, a cap of our own on an answer. Logged, never counted against the connection
 * ({@see \DDD\Domain\AI\Services\Connections\AgentConnectionsService::isInternalProviderCallFailure()}); a subclass of
 * {@see AgentConnectionProviderException}, so every existing catch still holds.
 */
class AgentConnectionInternalFailureException extends AgentConnectionProviderException
{
}
