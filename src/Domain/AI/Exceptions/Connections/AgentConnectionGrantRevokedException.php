<?php

declare(strict_types=1);

namespace DDD\Domain\AI\Exceptions\Connections;

/**
 * The provider refused the refresh of the grant: OAuth `invalid_grant` (revoked at the provider, password changed,
 * consent removed, a refresh token that ran out) or the provider's equivalent "refused" answer. The connection becomes
 * GRANT_REVOKED ({@see \DDD\Domain\AI\Entities\Connections\AgentConnection::STATUS_GRANT_REVOKED}) and its account must
 * connect again. A transient failure of the refresh (no answer, 5xx, 408, 429) is an
 * {@see AgentConnectionProviderException} instead and never ends the connection.
 *
 * Extends {@see AgentConnectionExpiredException}, so a caller that catches the expired case keeps catching this one.
 */
class AgentConnectionGrantRevokedException extends AgentConnectionExpiredException
{
}
