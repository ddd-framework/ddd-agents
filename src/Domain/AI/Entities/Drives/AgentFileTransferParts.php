<?php

declare(strict_types=1);

namespace DDD\Domain\AI\Entities\Drives;

use DDD\Domain\Base\Entities\ObjectSet;

/**
 * The files of a planned transfer, in the order planned.
 *
 * @property AgentFileTransferPart[] $elements
 * @method AgentFileTransferPart|null first()
 * @method AgentFileTransferPart[] getElements()
 */
class AgentFileTransferParts extends ObjectSet
{
    /** The parts whose source the refusals do not name */
    public function withoutRefusedSources(AgentDriveSaveRefusals $agentDriveSaveRefusals): static
    {
        $agentFileTransferParts = new static();
        foreach ($this->getElements() as $agentFileTransferPart) {
            if (!$agentDriveSaveRefusals->isSourceArgumentRefused((string)$agentFileTransferPart->sourcePath?->argument)) {
                $agentFileTransferParts->add($agentFileTransferPart);
            }
        }
        return $agentFileTransferParts;
    }
}
