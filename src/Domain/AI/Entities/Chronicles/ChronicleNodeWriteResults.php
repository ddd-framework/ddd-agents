<?php

declare(strict_types=1);

namespace DDD\Domain\AI\Entities\Chronicles;

use DDD\Domain\Base\Entities\ObjectSet;

/**
 * The outcome of a run of the chronicle writer, one result per area and period, in write order.
 *
 * @property ChronicleNodeWriteResult[] $elements
 * @method ChronicleNodeWriteResult[] getElements()
 * @method ChronicleNodeWriteResult|null first()
 */
class ChronicleNodeWriteResults extends ObjectSet
{
    /**
     * @return int How many entries were written now
     */
    public function countWritten(): int
    {
        $writtenCount = 0;
        foreach ($this->getElements() as $chronicleNodeWriteResult) {
            if ($chronicleNodeWriteResult->written) {
                $writtenCount++;
            }
        }
        return $writtenCount;
    }

    /**
     * @return int How many entries failed
     */
    public function countFailed(): int
    {
        $failedCount = 0;
        foreach ($this->getElements() as $chronicleNodeWriteResult) {
            if ($chronicleNodeWriteResult->hasFailed()) {
                $failedCount++;
            }
        }
        return $failedCount;
    }

    /**
     * @return int How many entries existed already (in a dry run: exist)
     */
    public function countExisting(): int
    {
        $existingCount = 0;
        foreach ($this->getElements() as $chronicleNodeWriteResult) {
            if (!$chronicleNodeWriteResult->written && !$chronicleNodeWriteResult->hasFailed() && $chronicleNodeWriteResult->nodeId !== null) {
                $existingCount++;
            }
        }
        return $existingCount;
    }
}
