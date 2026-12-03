<?php

declare(strict_types=1);

namespace DDD\Domain\AI\Exceptions\Connections;

use DDD\Infrastructure\Exceptions\InternalErrorException;

/**
 * The provider answered with an error (network, 5xx, an unexpected answer). Counted against the connection; repeated errors pause it.
 * An answered error carries its status in `getProviderStatus()` ({@see AgentConnectionProviderStatusTrait}; null for the network).
 */
class AgentConnectionProviderException extends InternalErrorException
{
    use AgentConnectionProviderStatusTrait;
}
