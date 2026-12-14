<?php

declare(strict_types=1);

namespace DDD\Domain\AI\Entities\Drives;

use DDD\Domain\Base\Entities\ObjectSet;

/**
 * The result sets of one `findFiles` call, one per place, in the order of the places (our drive first)
 * ({@see AgentDriveFindResultSet}). There is no merged list across them.
 *
 * @property AgentDriveFindResultSet[] $elements
 * @method AgentDriveFindResultSet|null first()
 * @method AgentDriveFindResultSet[] getElements()
 */
class AgentDriveFindResultSets extends ObjectSet
{
    public function findByPlaceKey(string $placeKey): ?AgentDriveFindResultSet
    {
        foreach ($this->getElements() as $agentDriveFindResultSet) {
            if ($agentDriveFindResultSet->placeKey === $placeKey) {
                return $agentDriveFindResultSet;
            }
        }
        return null;
    }

    /** The hits of every set, set after set (for readers of the flat list) */
    public function collectHits(): AgentDriveFiles
    {
        $agentDriveFiles = new AgentDriveFiles();
        foreach ($this->getElements() as $agentDriveFindResultSet) {
            foreach ($agentDriveFindResultSet->hits->getElements() as $agentDriveFile) {
                $agentDriveFiles->add($agentDriveFile);
            }
        }
        return $agentDriveFiles;
    }

    /** Whether any set has more hits */
    public function hasMore(): bool
    {
        foreach ($this->getElements() as $agentDriveFindResultSet) {
            if ($agentDriveFindResultSet->hasMore) {
                return true;
            }
        }
        return false;
    }
}
