<?php

declare(strict_types=1);

namespace DDD\Domain\AI\Exceptions\Connections;

use DDD\Infrastructure\Exceptions\InternalErrorException;

/**
 * A call to the provider failed (network, TLS, 5xx, an unexpected answer). Counted against the connection; repeated errors pause it.
 * A failure on our side is {@see AgentConnectionInternalFailureException} and is not counted.
 * An answered error carries its status in `getProviderStatus()` ({@see AgentConnectionProviderStatusTrait}; null for the network).
 */
class AgentConnectionProviderException extends InternalErrorException
{
    use AgentConnectionProviderStatusTrait;
}
