<?php

declare(strict_types=1);

namespace DDD\Domain\AI\Entities\Drives;

use DDD\Domain\Base\Entities\ObjectSet;

/**
 * The connected drives one drive search left out, one per connection
 * ({@see \DDD\Domain\AI\Services\Connections\AgentConnectionOperationsService::findSkippedConnectionDrivesOfCall()}).
 *
 * @property AgentDriveSkippedConnectionDrive[] $elements
 * @method AgentDriveSkippedConnectionDrive[] getElements()
 */
class AgentDriveSkippedConnectionDrives extends ObjectSet
{
    /** @return string[] One result line per left-out drive */
    public function buildResultLines(): array
    {
        $resultLines = [];
        foreach ($this->getElements() as $agentDriveSkippedConnectionDrive) {
            $resultLines[] = $agentDriveSkippedConnectionDrive->buildResultLine();
        }
        return $resultLines;
    }

    /** @return string[] One platform-note line per left-out drive: the gate's refusal, prefixed with the drive */
    public function buildGuidanceLines(): array
    {
        $guidanceLines = [];
        foreach ($this->getElements() as $agentDriveSkippedConnectionDrive) {
            $guidanceLines[] = sprintf('Connected drive "%s" not searched: %s', $agentDriveSkippedConnectionDrive->connectionLabel, $agentDriveSkippedConnectionDrive->refusalText);
        }
        return $guidanceLines;
    }
}
