<?php

declare(strict_types=1);

namespace DDD\Domain\AI\Entities\Connections\Permissions;

use DDD\Domain\AI\Entities\Connections\AgentConnectionPermission;
use DDD\Domain\Base\Entities\ValueObject;

/**
 * The name of one level of one capability ({@see AgentConnectionPermission::labelOfLevel()}): "invite with approval"
 * for SEND_WITH_APPROVAL of CALENDAR, "send with approval" of MAIL. Since the permissions release.
 */
class AgentConnectionLevelName extends ValueObject
{
    public string $capability = AgentConnectionPermission::CAPABILITY_MAIL;

    public string $level = AgentConnectionPermission::LEVEL_OFF;

    public string $label = '';

    /** @return static[] every level of every capability, in the order of the capabilities and levels */
    public static function buildAll(): array
    {
        $levelNames = [];
        foreach (AgentConnectionPermission::CAPABILITIES as $capability) {
            foreach (AgentConnectionPermission::LEVELS as $level) {
                $levelName = new static();
                $levelName->capability = $capability;
                $levelName->level = $level;
                $levelName->label = AgentConnectionPermission::labelOfLevel($capability, $level);
                $levelNames[] = $levelName;
            }
        }
        return $levelNames;
    }
}
