<?php

declare(strict_types=1);

namespace DDD\Domain\AI\Exceptions\Connections;

use DDD\Infrastructure\Exceptions\InternalErrorException;

/**
 * A call to the provider failed (network, 5xx, an unexpected answer, a lock of our own). Only a failure the provider
 * answered counts against the connection and pauses it at the limit: {@see AgentConnectionProviderAnsweredException},
 * an exception carrying the provider's status (`getProviderStatus()`, {@see AgentConnectionProviderStatusTrait}), or
 * an HTTP error response in its chain ({@see \DDD\Domain\AI\Services\Connections\AgentConnectionsService::isProviderAnsweredFailure()}).
 */
class AgentConnectionProviderException extends InternalErrorException
{
    use AgentConnectionProviderStatusTrait;
}
