<?php

declare(strict_types=1);

namespace DDD\Domain\AI\Entities\Connections;

use DDD\Domain\Base\Entities\ValueObject;
use DDD\Infrastructure\Validation\Constraints\Choice;

/**
 * The level of one capability of a connection as the asking account may use it, with its cap. Since 0.25.0; the same
 * facts as the text `levels` of the summary ({@see \DDD\Presentation\Mcp\Client\Connections\Dtos\AgentConnectionSummaryDto::$levels}).
 */
class AgentConnectionCapabilityLevel extends ValueObject
{
    /** @var string MAIL, CALENDAR, CONTACTS, FILES or CHAT */
    #[Choice(choices: AgentConnectionPermission::CAPABILITIES)]
    public string $capability = AgentConnectionPermission::CAPABILITY_MAIL;

    /** @var string The level usable here: the connection's level, never above {@see $ceiling} */
    #[Choice(choices: AgentConnectionPermission::LEVELS)]
    public string $level = AgentConnectionPermission::LEVEL_OFF;

    /**
     * @var string The effective cap of the level here: the application's capability ceilings
     * (`capabilityLevelCeilings`, per provider too) and, for an account that reaches the connection through a share, the
     * ceiling the share stored (decided by the share-ceiling hook `buildShareCeilingsOfCapabilities()` at share time).
     * OFF where the account does not reach the connection
     */
    #[Choice(choices: AgentConnectionPermission::LEVELS)]
    public string $ceiling = AgentConnectionPermission::LEVEL_OFF;

    public static function of(string $capability, string $level, string $ceiling): static
    {
        $agentConnectionCapabilityLevel = static::newInstance();
        $agentConnectionCapabilityLevel->capability = $capability;
        $agentConnectionCapabilityLevel->level = $level;
        $agentConnectionCapabilityLevel->ceiling = $ceiling;
        return $agentConnectionCapabilityLevel;
    }

    public function uniqueKey(): string
    {
        return static::uniqueKeyStatic($this->capability);
    }
}
