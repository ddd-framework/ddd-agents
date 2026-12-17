<?php

declare(strict_types=1);

namespace DDD\Domain\AI\Entities\Drives;

use DDD\Domain\Base\Entities\ObjectSet;

/**
 * The slices of a background copy, in the order of the call's targets and their folders.
 *
 * @property AgentFileTransferSlice[] $elements
 * @method AgentFileTransferSlice|null getByUniqueKey(string $uniqueKey)
 * @method AgentFileTransferSlice[] getElements()
 */
class AgentFileTransferSlices extends ObjectSet
{
    /** The slices of one target of the call */
    public function findSlicesOfTarget(int $targetIndex): static
    {
        $slicesOfTarget = new static();
        foreach ($this->getElements() as $agentFileTransferSlice) {
            if ($agentFileTransferSlice->targetIndex === $targetIndex) {
                $slicesOfTarget->add($agentFileTransferSlice);
            }
        }
        return $slicesOfTarget;
    }
}
