<?php

declare(strict_types=1);

namespace DDD\Domain\AI\Entities\Connections;

use DDD\Domain\Base\Entities\ValueObject;

/**
 * The outcome of a completed OAuth consent: the connected connection (for a reconnect of the same external account the
 * row it continues) and the levels asked for that the provider did not grant in full ({@see $levelShortfalls}).
 */
class AgentConnectionOAuthCompletion extends ValueObject
{
    public AgentConnection $agentConnection;

    /** @var AgentConnectionLevelShortfalls Per capability a level asked for that the grant does not cover; empty = all granted */
    public AgentConnectionLevelShortfalls $levelShortfalls;

    /** @var bool Whether the consent was a reconsent of an existing connection (more scopes for higher levels) */
    public bool $isReconsent = false;

    public static function of(AgentConnection $agentConnection, AgentConnectionLevelShortfalls $levelShortfalls, bool $isReconsent): static
    {
        $agentConnectionOAuthCompletion = static::newInstance();
        $agentConnectionOAuthCompletion->agentConnection = $agentConnection;
        $agentConnectionOAuthCompletion->levelShortfalls = $levelShortfalls;
        $agentConnectionOAuthCompletion->isReconsent = $isReconsent;
        return $agentConnectionOAuthCompletion;
    }

    public function hasLevelShortfalls(): bool
    {
        return $this->levelShortfalls->count() > 0;
    }
}
