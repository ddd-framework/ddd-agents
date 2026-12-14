<?php

declare(strict_types=1);

namespace DDD\Domain\AI\Entities\Drives;

use DDD\Domain\Base\Entities\ObjectSet;

/**
 * The outcomes of the mounts of one `findFiles` call, in the order of the mounts ({@see AgentDriveMountFindOutcome})
 *
 * @property AgentDriveMountFindOutcome[] $elements
 * @method AgentDriveMountFindOutcome[] getElements()
 */
class AgentDriveMountFindOutcomes extends ObjectSet
{
    /** The mounts this call asks (those an earlier answer did not finish) */
    public function countAsked(): int
    {
        $askedCount = 0;
        foreach ($this->getElements() as $agentDriveMountFindOutcome) {
            if (!$agentDriveMountFindOutcome->isDone) {
                $askedCount++;
            }
        }
        return $askedCount;
    }
}
