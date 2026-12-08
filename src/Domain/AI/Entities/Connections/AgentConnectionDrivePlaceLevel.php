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
}
