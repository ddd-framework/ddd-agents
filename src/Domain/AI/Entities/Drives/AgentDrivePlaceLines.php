<?php

declare(strict_types=1);

namespace DDD\Domain\AI\Entities\Drives;

use DDD\Domain\Base\Entities\ObjectSet;

/**
 * The identity lines of the searched places of one findFiles call, one per mount path.
 *
 * @property AgentDrivePlaceLine[] $elements
 * @method AgentDrivePlaceLine[] getElements()
 */
class AgentDrivePlaceLines extends ObjectSet
{
    public function findByMountPath(string $mountPath): ?AgentDrivePlaceLine
    {
        foreach ($this->getElements() as $agentDrivePlaceLine) {
            if ($agentDrivePlaceLine->mountPath === $mountPath) {
                return $agentDrivePlaceLine;
            }
        }
        return null;
    }
}
