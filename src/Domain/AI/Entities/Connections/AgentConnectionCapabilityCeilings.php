<?php

declare(strict_types=1);

namespace DDD\Domain\AI\Entities\Connections;

use DDD\Domain\Base\Entities\ObjectSet;

/**
 * The ceilings of one release, one per released capability. A capability not named is not released.
 *
 * @property AgentConnectionCapabilityCeiling[] $elements
 * @method AgentConnectionCapabilityCeiling[] getElements()
 */
class AgentConnectionCapabilityCeilings extends ObjectSet
{
    /** @param array<string, string> $levelsByCapability capability => level; unknown entries and OFF are left out */
    public static function fromLevelsByCapability(array $levelsByCapability): static
    {
        $capabilityCeilings = new static();
        foreach ($levelsByCapability as $capability => $level) {
            if (in_array($capability, AgentConnectionPermission::CAPABILITIES, true) && in_array($level, AgentConnectionPermission::LEVELS, true) && $level !== AgentConnectionPermission::LEVEL_OFF) {
                $capabilityCeiling = AgentConnectionCapabilityCeiling::of((string)$capability, $level);
                $capabilityCeilings->add($capabilityCeiling);
            }
        }
        return $capabilityCeilings;
    }

    /** The ceiling of one capability; OFF when it is not released */
    public function getLevelOf(string $capability): string
    {
        foreach ($this->getElements() as $capabilityCeiling) {
            if ($capabilityCeiling->capability === $capability && in_array($capabilityCeiling->level, AgentConnectionPermission::LEVELS, true)) {
                return $capabilityCeiling->level;
            }
        }
        return AgentConnectionPermission::LEVEL_OFF;
    }

    /** Only known capabilities and levels, OFF left out; the main marks are dropped (only their own route sets them) */
    public function normalized(): static
    {
        $levelsByCapability = [];
        foreach ($this->getElements() as $capabilityCeiling) {
            $levelsByCapability[$capabilityCeiling->capability] = $capabilityCeiling->level;
        }
        return static::fromLevelsByCapability($levelsByCapability);
    }

    /** @return string[] the capabilities whose connection is the main one of the release's space ({@see AgentConnectionCapabilityCeiling::$isMainInAgentSpace}) */
    public function getMainCapabilities(): array
    {
        $mainCapabilities = [];
        foreach ($this->getElements() as $capabilityCeiling) {
            if ($capabilityCeiling->isMainInAgentSpace && $capabilityCeiling->level !== AgentConnectionPermission::LEVEL_OFF) {
                $mainCapabilities[] = $capabilityCeiling->capability;
            }
        }
        return $mainCapabilities;
    }

    public function isMainForCapability(string $capability): bool
    {
        return in_array($capability, $this->getMainCapabilities(), true);
    }

    /**
     * These ceilings with the main mark of `$capability` set or cleared; a capability not released here is never
     * marked (nothing changes). A new set: the stored one is not touched.
     */
    public function withMainCapability(string $capability, bool $isMain): static
    {
        $markedCeilings = new static();
        foreach ($this->getElements() as $capabilityCeiling) {
            $markedCeiling = AgentConnectionCapabilityCeiling::of((string)$capabilityCeiling->capability, (string)$capabilityCeiling->level);
            $markedCeiling->isMainInAgentSpace = $capabilityCeiling->capability === $capability ? $isMain : $capabilityCeiling->isMainInAgentSpace;
            $markedCeiling->mainInAgentSpaceIds = $capabilityCeiling->mainInAgentSpaceIds;
            $markedCeilings->add($markedCeiling);
        }
        return $markedCeilings;
    }

    /**
     * These ceilings of a release to every space of an account with the main mark of `$capability` in `$agentSpaceId`
     * set or cleared ({@see AgentConnectionCapabilityCeiling::$mainInAgentSpaceIds}); a capability not released here is
     * never marked. A new set: the stored one is not touched.
     */
    public function withMainCapabilityInAgentSpace(string $capability, int $agentSpaceId, bool $isMain): static
    {
        $markedCeilings = new static();
        foreach ($this->getElements() as $capabilityCeiling) {
            $markedCeiling = AgentConnectionCapabilityCeiling::of((string)$capabilityCeiling->capability, (string)$capabilityCeiling->level);
            $markedCeiling->isMainInAgentSpace = $capabilityCeiling->isMainInAgentSpace;
            $mainInAgentSpaceIds = array_map('intval', $capabilityCeiling->mainInAgentSpaceIds);
            if ($capabilityCeiling->capability === $capability) {
                $mainInAgentSpaceIds = array_values(array_diff($mainInAgentSpaceIds, [$agentSpaceId]));
                if ($isMain && $capabilityCeiling->level !== AgentConnectionPermission::LEVEL_OFF) {
                    $mainInAgentSpaceIds[] = $agentSpaceId;
                }
            }
            $markedCeiling->mainInAgentSpaceIds = $mainInAgentSpaceIds;
            $markedCeilings->add($markedCeiling);
        }
        return $markedCeilings;
    }

    /**
     * These ceilings with the per-space main marks of `$previousCeilings` kept for every capability still released here:
     * a release to every space of an account written again keeps the main connections of its spaces
     */
    public function withMainAgentSpaceIdsOf(?AgentConnectionCapabilityCeilings $previousCeilings): static
    {
        $markedCeilings = $this;
        foreach ($previousCeilings?->getElements() ?? [] as $previousCeiling) {
            foreach ($previousCeiling->mainInAgentSpaceIds as $mainAgentSpaceId) {
                $markedCeilings = $markedCeilings->withMainCapabilityInAgentSpace((string)$previousCeiling->capability, (int)$mainAgentSpaceId, true);
            }
        }
        return $markedCeilings;
    }

    /**
     * These ceilings as they hold in one space covered by a release to every space of an account: the main mark is that
     * space's ({@see AgentConnectionCapabilityCeiling::$mainInAgentSpaceIds}), the per-space list is dropped
     */
    public function projectedToAgentSpace(int $agentSpaceId): static
    {
        $projectedCeilings = new static();
        foreach ($this->getElements() as $capabilityCeiling) {
            $projectedCeiling = AgentConnectionCapabilityCeiling::of((string)$capabilityCeiling->capability, (string)$capabilityCeiling->level);
            $projectedCeiling->isMainInAgentSpace = in_array($agentSpaceId, array_map('intval', $capabilityCeiling->mainInAgentSpaceIds), true);
            $projectedCeilings->add($projectedCeiling);
        }
        return $projectedCeilings;
    }

    /**
     * These ceilings with the main marks of `$previousCeilings` kept for every capability still released here: a release
     * written again for the same space (a new share, a changed level) keeps its space's main connection.
     */
    public function withMainCapabilitiesOf(?AgentConnectionCapabilityCeilings $previousCeilings): static
    {
        $markedCeilings = $this;
        foreach ($previousCeilings?->getMainCapabilities() ?? [] as $mainCapability) {
            $markedCeilings = $markedCeilings->withMainCapability($mainCapability, true);
        }
        return $markedCeilings;
    }

    public function fingerprintText(): string
    {
        $lines = [];
        foreach ($this->getElements() as $capabilityCeiling) {
            $lines[] = $capabilityCeiling->capability . ':' . $capabilityCeiling->level;
        }
        sort($lines);
        return implode("\n", $lines);
    }
}
