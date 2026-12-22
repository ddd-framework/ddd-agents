<?php

declare(strict_types=1);

namespace DDD\Domain\AI\Entities\Connections;

use DDD\Domain\Base\Entities\ValueObject;
use DDD\Infrastructure\Validation\Constraints\Choice;

/**
 * A level asked for at an OAuth consent that the provider did not grant in full (the person unticked a permission on
 * the consent screen): the capability, the level asked for and the level the grant covers. The connection works at
 * {@see $grantedLevel}; a host screen names the shortfall in its own words. One per capability.
 */
class AgentConnectionLevelShortfall extends ValueObject
{
    /** @var string One of AgentConnectionPermission::CAPABILITY_* */
    #[Choice(choices: AgentConnectionPermission::CAPABILITIES)]
    public string $capability = AgentConnectionPermission::CAPABILITY_MAIL;

    /** @var string The level asked for at the consent (AgentConnectionPermission::LEVELS) */
    #[Choice(choices: AgentConnectionPermission::LEVELS)]
    public string $requestedLevel = AgentConnectionPermission::LEVEL_READ;

    /** @var string The highest level not above the requested one whose scopes the provider granted; OFF = not even reading */
    #[Choice(choices: AgentConnectionPermission::LEVELS)]
    public string $grantedLevel = AgentConnectionPermission::LEVEL_OFF;

    public static function of(string $capability, string $requestedLevel, string $grantedLevel): static
    {
        $agentConnectionLevelShortfall = static::newInstance();
        $agentConnectionLevelShortfall->capability = $capability;
        $agentConnectionLevelShortfall->requestedLevel = $requestedLevel;
        $agentConnectionLevelShortfall->grantedLevel = $grantedLevel;
        return $agentConnectionLevelShortfall;
    }

    public function uniqueKey(): string
    {
        return static::uniqueKeyStatic($this->capability);
    }
}
