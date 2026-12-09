<?php

declare(strict_types=1);

namespace DDD\Domain\AI\Entities\Connections\Permissions;

use DDD\Domain\AI\Entities\Connections\AgentConnection;
use DDD\Domain\AI\Entities\Connections\AgentConnectionCapabilityCeilings;
use DDD\Domain\AI\Entities\Connections\AgentConnectionPermission;
use DDD\Domain\Base\Entities\ValueObject;

/**
 * The starting profile of one purpose (PERSONAL, AGENT, TEAM): the level per capability, where the connection may be
 * used, who approves, whether it becomes the main connection of a space, and the default of the switch "on your
 * explicit request". Read from `AI.agentConnections.purposePresets` with the package's default
 * ({@see \DDD\Domain\AI\Entities\Connections\AgentConnectionsConfiguration::getPurposePresets()}). A preset never exceeds the
 * application's ceiling or the provider's consent: it is capped when it is applied. Since 0.47.0.
 */
class AgentConnectionPurposePreset extends ValueObject
{
    /** @var string No space gets the connection (only its owner's own conversations) */
    public const string PLACES_NONE = 'NONE';

    /** @var string Every space the person may share it with, chosen when the preset is applied */
    public const string PLACES_SHAREABLE_SPACES = 'SHAREABLE_SPACES';

    /** @var string The space that owns the connection (a system connection), else the shareable spaces */
    public const string PLACES_OWNING_SPACE = 'OWNING_SPACE';

    public const string MAIN_NEVER = 'NEVER';
    public const string MAIN_ALWAYS = 'ALWAYS';
    /** @var string Only where no connection with the purpose AGENT is the main one */
    public const string MAIN_IF_NO_AGENT_MAIN = 'IF_NO_AGENT_MAIN';

    public string $purpose = AgentConnection::PURPOSE_PERSONAL;

    /** @var AgentConnectionCapabilityCeilings|null The level per capability (a capability not named keeps READ when it is granted) */
    public ?AgentConnectionCapabilityCeilings $levels = null;

    public string $places = self::PLACES_NONE;

    /** @var bool A space the preset releases to follows the connection's level (else: READ) */
    public bool $releaseFollowsConnection = true;

    public string $approverRule = AgentConnection::APPROVER_OWNER;

    public string $becomesMain = self::MAIN_NEVER;

    public bool $ownerRequestAllowed = false;

    /** The level the preset sets for one capability; READ for a capability it does not name */
    public function getLevelOf(string $capability): string
    {
        foreach ($this->levels?->getElements() ?? [] as $capabilityCeiling) {
            if ($capabilityCeiling->capability === $capability) {
                return $capabilityCeiling->level;
            }
        }
        return AgentConnectionPermission::LEVEL_READ;
    }
}
