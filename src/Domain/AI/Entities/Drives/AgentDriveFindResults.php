<?php

declare(strict_types=1);

namespace DDD\Domain\AI\Entities\Drives;

use DDD\Domain\Base\Entities\ObjectSet;

/**
 * The results of several mounts searched together ({@see \DDD\Domain\AI\Services\Drives\AgentDriveGroupedFileFinder}),
 * each naming its mount ({@see AgentDriveFindResult::$agentDriveMount})
 *
 * @property AgentDriveFindResult[] $elements
 * @method AgentDriveFindResult[] getElements()
 */
class AgentDriveFindResults extends ObjectSet
{
    /** The result of the mount with this key ({@see AgentDriveMount::uniqueKey()}); null when the finder gave none */
    public function findByMountKey(string $mountKey): ?AgentDriveFindResult
    {
        foreach ($this->getElements() as $agentDriveFindResult) {
            if ($agentDriveFindResult->agentDriveMount !== null && $agentDriveFindResult->agentDriveMount->uniqueKey() === $mountKey) {
                return $agentDriveFindResult;
            }
        }
        return null;
    }
}
