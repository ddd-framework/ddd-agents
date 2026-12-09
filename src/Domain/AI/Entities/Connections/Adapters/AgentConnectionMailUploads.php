<?php

declare(strict_types=1);

namespace DDD\Domain\AI\Entities\Connections\Adapters;

use DDD\Domain\Base\Entities\ObjectSet;

/**
 * The files of one mail with their bytes, in order, read right before the provider call; never stored. Since 0.43.0.
 *
 * @property AgentConnectionMailUpload[] $elements
 * @method AgentConnectionMailUpload[] getElements()
 */
class AgentConnectionMailUploads extends ObjectSet
{
    public function getTotalSizeBytes(): int
    {
        $totalSizeBytes = 0;
        foreach ($this->getElements() as $mailUpload) {
            $totalSizeBytes += $mailUpload->getSizeBytes();
        }
        return $totalSizeBytes;
    }
}
