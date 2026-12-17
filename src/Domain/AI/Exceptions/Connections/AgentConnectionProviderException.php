<?php

declare(strict_types=1);

namespace DDD\Domain\AI\Exceptions\Connections;

use DDD\Infrastructure\Exceptions\InternalErrorException;
use DDD\Infrastructure\Logging\IssuesGroupDiscriminatorInterface;

/**
 * A call to the provider failed (network, TLS, 5xx, an unexpected answer). Counted against the connection; repeated errors pause it.
 * A failure on our side is {@see AgentConnectionInternalFailureException} and is not counted.
 * An answered error carries its status in `getProviderStatus()` ({@see AgentConnectionProviderStatusTrait}; null for the network).
 *
 * One class thrown at one place (the connection gate wraps every provider failure into it): its issues group is told
 * apart by the classes of its causes and the provider's status ({@see getIssuesGroupDiscriminator()}), so a network
 * error, a provider's 403 and a parse error never merge into one group.
 */
class AgentConnectionProviderException extends InternalErrorException implements IssuesGroupDiscriminatorInterface
{
    use AgentConnectionProviderStatusTrait;

    /** @var int The most causes along `getPrevious()` whose classes join the issues group */
    public const int MAX_CAUSES_IN_ISSUES_GROUP = 3;

    /**
     * The status code, the provider's status (also of a cause) and the classes of the first causes — no message, no ids,
     * so a group stays stable across calls.
     */
    public function getIssuesGroupDiscriminator(): string
    {
        $causeClasses = [];
        for ($cause = $this->getPrevious(); $cause !== null && count($causeClasses) < static::MAX_CAUSES_IN_ISSUES_GROUP; $cause = $cause->getPrevious()) {
            $causeClasses[] = get_class($cause);
        }
        $providerStatus = static::findProviderStatusOf($this);
        return 'code:' . $this->getCode()
            . '|providerStatus:' . ($providerStatus ?? 'none')
            . '|causes:' . ($causeClasses !== [] ? implode('>', $causeClasses) : 'none');
    }
}
