<?php

declare(strict_types=1);

namespace DDD\Domain\AI\Entities\Connections;

use DDD\Domain\Base\Entities\ValueObject;
use DDD\Infrastructure\Validation\Constraints\Choice;

/** The highest level one capability of a connection may be used at through one release */
class AgentConnectionCapabilityCeiling extends ValueObject
{
    #[Choice(choices: AgentConnectionPermission::CAPABILITIES)]
    public string $capability = AgentConnectionPermission::CAPABILITY_MAIL;

    #[Choice(choices: AgentConnectionPermission::LEVELS)]
    public string $level = AgentConnectionPermission::LEVEL_READ;

    /**
     * @var bool Whether the connection is the MAIN connection of this capability in the release's agent space: the one
     * the agent uses there when the person names none. One per space and capability, set only through
     * {@see \DDD\Domain\AI\Services\Connections\AgentConnectionsService::setMainConnectionOfAgentSpace()} (a request's
     * ceilings never carry it: {@see AgentConnectionCapabilityCeilings::normalized()} drops it). Stored in the release's
     * JSON column; a release stored before 0.25.0 reads false. Since 0.25.0.
     */
    public bool $isMainInAgentSpace = false;

    /**
     * @var int[] On a release to every space of an account ({@see AgentConnectionRelease::TARGET_ACCOUNT_SPACES}): the
     * covered spaces in which the connection is the main one of this capability (that release names no single space,
     * so the mark is kept per space; {@see $isMainInAgentSpace} stays false there). Empty on every other release, and on
     * a ceiling stored before the field existed.
     */
    public array $mainInAgentSpaceIds = [];

    public static function of(string $capability, string $level): static
    {
        $capabilityCeiling = static::newInstance();
        $capabilityCeiling->capability = $capability;
        $capabilityCeiling->level = $level;
        return $capabilityCeiling;
    }

    public function uniqueKey(): string
    {
        return static::uniqueKeyStatic($this->capability);
    }
}
