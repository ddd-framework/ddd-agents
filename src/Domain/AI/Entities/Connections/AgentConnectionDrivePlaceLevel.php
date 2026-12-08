<?php

declare(strict_types=1);

namespace DDD\Domain\AI\Entities\Connections;

use DDD\Domain\Base\Entities\ValueObject;

/**
 * The place (a root of a connected drive) whose FILES level decides a file write, and that level: the strictest of
 * the places the write touches (the item's and, for a create or a move, the target folder's). Read by the outward
 * gate ({@see \DDD\Domain\AI\Services\Connections\AgentConnectionOperationsService::runOutwardStep()}) and by the gate
 * of a person's own step ({@see \DDD\Domain\AI\Services\Connections\AgentConnectionOperationsService::runPersonStep()}).
 */
class AgentConnectionDrivePlaceLevel extends ValueObject
{
    /** @var int The root that is the place */
    public int $agentConnectionDriveRootId = 0;

    /** @var string The place as the owner reads it: the root's name, or its rule ("My Drive") */
    public string $placeName = '';

    /** @var string The place's own FILES level, one of {@see AgentConnectionDriveRoot::PLACE_FILES_LEVELS} */
    public string $filesLevel = AgentConnectionPermission::LEVEL_READ;

    public static function of(AgentConnectionDriveRoot $agentConnectionDriveRoot, string $filesLevel): static
    {
        $agentConnectionDrivePlaceLevel = new static();
        $agentConnectionDrivePlaceLevel->agentConnectionDriveRootId = (int)$agentConnectionDriveRoot->id;
        $itemName = trim((string)($agentConnectionDriveRoot->itemName ?? ''));
        $agentConnectionDrivePlaceLevel->placeName = $itemName !== '' ? $itemName : (string)($agentConnectionDriveRoot->rootKind ?? '');
        $agentConnectionDrivePlaceLevel->filesLevel = $filesLevel;
        return $agentConnectionDrivePlaceLevel;
    }

    /** The place lets the agent read only: every write is refused */
    public function isReadOnly(): bool
    {
        return !in_array($this->filesLevel, [AgentConnectionPermission::LEVEL_WRITE_WITH_APPROVAL, AgentConnectionPermission::LEVEL_SEND_BY_RULE], true);
    }

    /** Every write in the place waits for the owner's consent */
    public function needsConsentForWrites(): bool
    {
        return $this->filesLevel === AgentConnectionPermission::LEVEL_WRITE_WITH_APPROVAL;
    }

    /**
     * The FILES level a person works with in this place under the level of the person's reach: READ in a read-only
     * place (never above `$personFilesLevel`: OFF stays OFF), else `$personFilesLevel` unchanged (the person's click is
     * the yes, so WRITE_WITH_APPROVAL and SEND_BY_RULE take nothing away)
     */
    public function findPersonFilesLevelUnder(string $personFilesLevel): string
    {
        return AgentConnectionPermission::lowerLevel($personFilesLevel, AgentConnectionDriveRoot::personCeilingOfPlaceFilesLevel($this->filesLevel));
    }

    /** The owner chose writes without consent for the place (effective only under a connection at SEND_BY_RULE) */
    public function allowsWritesWithoutConsent(): bool
    {
        return $this->filesLevel === AgentConnectionPermission::LEVEL_SEND_BY_RULE;
    }

    /**
     * Whether the levels alone make an outward step of the agent wait for a person's yes, as the outward gate decides
     * it ({@see \DDD\Domain\AI\Services\Connections\AgentConnectionOperationsService::runOutwardStep()} calls this):
     * a place with consent (WRITE_WITH_APPROVAL) always asks; a place without consent decides without a yes while
     * `$level` is SEND_BY_RULE ({@see placeDecidesWithoutConsentUnder()}); every other step follows the connection's
     * rule: below SEND_BY_RULE it asks, a removal ({@see AgentConnectionPermission::REMOVING_OPERATIONS}) always asks.
     * The signals of the turn come on top in the gate (an untrusted read, a step the connection's rule does not cover).
     *
     * @param string|null $placeFilesLevel the level of the place that decides the step; null = no place level decides
     * @param string $level the level the agent works with (the connection's level, lowered by a release where one applies)
     * @param string $operation the step's operation ({@see AgentConnectionAction} `OPERATION_*`)
     */
    public static function levelsRequireConsentForStep(?string $placeFilesLevel, string $level, string $operation): bool
    {
        if ($placeFilesLevel === AgentConnectionPermission::LEVEL_WRITE_WITH_APPROVAL) {
            return true;
        }
        if (static::placeDecidesWithoutConsentUnder($placeFilesLevel, $level)) {
            return false;
        }
        return $level !== AgentConnectionPermission::LEVEL_SEND_BY_RULE
            || in_array($operation, AgentConnectionPermission::REMOVING_OPERATIONS, true);
    }

    /**
     * Whether the place's own "without consent" decides the step (a place at SEND_BY_RULE while `$level` is
     * SEND_BY_RULE): it writes, a removal included, without a yes and without the connection's rule; only an untrusted
     * read of the turn makes it ask.
     */
    public static function placeDecidesWithoutConsentUnder(?string $placeFilesLevel, string $level): bool
    {
        return $placeFilesLevel === AgentConnectionPermission::LEVEL_SEND_BY_RULE && $level === AgentConnectionPermission::LEVEL_SEND_BY_RULE;
    }

    /**
     * Whether a file step of the agent (`$operation`: UPDATE for a write, DELETE for a trash) in a place waits for a
     * person's yes, from the levels alone, through {@see levelsRequireConsentForStep()}: null = the agent may not make
     * the step there at all (the place is READ or holds a value no level knows, or `$level` is below what the step needs,
     * {@see AgentConnectionPermission::levelNeededFor()}); true = it asks; false = it runs without a yes (an untrusted
     * read of the turn still makes it ask).
     */
    public static function findConsentNeedOfFileStepUnder(?string $placeFilesLevel, string $level, string $operation): ?bool
    {
        $placeAllowsWrites = $placeFilesLevel === null
            || in_array($placeFilesLevel, [AgentConnectionPermission::LEVEL_WRITE_WITH_APPROVAL, AgentConnectionPermission::LEVEL_SEND_BY_RULE], true);
        if (!$placeAllowsWrites || AgentConnectionPermission::rankOfLevel($level) < AgentConnectionPermission::rankOfLevel(AgentConnectionPermission::levelNeededFor($operation, false))) {
            return null;
        }
        return static::levelsRequireConsentForStep($placeFilesLevel, $level, $operation);
    }
}
