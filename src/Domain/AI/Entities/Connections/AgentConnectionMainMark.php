<?php

declare(strict_types=1);

namespace DDD\Domain\AI\Entities\Connections;

use DDD\Domain\Base\Entities\ValueObject;
use DDD\Infrastructure\Validation\Constraints\Choice;

/**
 * One agent space in which a connection is the MAIN connection of one capability: the one the agent uses there when the
 * person names none ({@see AgentConnectionCapabilityCeiling::$isMainInAgentSpace}). Since 0.25.0.
 */
class AgentConnectionMainMark extends ValueObject
{
    /** @var int|null The agent space; null = the owner's own conversations (the place "owner") */
    public ?int $agentSpaceId = null;

    /** @var string The capability (MAIL, CALENDAR, CONTACTS, FILES, CHAT) */
    #[Choice(choices: AgentConnectionPermission::CAPABILITIES)]
    public string $capability = AgentConnectionPermission::CAPABILITY_MAIL;

    public static function of(?int $agentSpaceId, string $capability): static
    {
        $agentConnectionMainMark = static::newInstance();
        $agentConnectionMainMark->agentSpaceId = $agentSpaceId;
        $agentConnectionMainMark->capability = $capability;
        return $agentConnectionMainMark;
    }

    public function uniqueKey(): string
    {
        return static::uniqueKeyStatic(($this->agentSpaceId ?? 'owner') . ':' . $this->capability);
    }
}
