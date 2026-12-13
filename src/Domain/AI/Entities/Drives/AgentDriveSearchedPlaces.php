<?php

declare(strict_types=1);

namespace DDD\Domain\AI\Entities\Drives;

use DDD\Domain\Base\Entities\ObjectSet;

/**
 * The places one `findFiles` call searched, in the order it asked them (the own drive first).
 *
 * @property AgentDriveSearchedPlace[] $elements
 * @method AgentDriveSearchedPlace[] getElements()
 */
class AgentDriveSearchedPlaces extends ObjectSet
{
    /** @return string[] The names of the places, in order */
    public function getNames(): array
    {
        return array_values(array_map(static fn (AgentDriveSearchedPlace $agentDriveSearchedPlace): string => $agentDriveSearchedPlace->name, $this->getElements()));
    }
}
