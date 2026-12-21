<?php

declare(strict_types=1);

namespace DDD\Domain\AI\Entities\Chronicles;

use DDD\Domain\Base\Entities\ObjectSet;

/**
 * Areas of the chronicle, in write order (the host's areas, then {@see ChronicleNode::AREA_OVERALL}).
 *
 * @property ChronicleArea[] $elements
 * @method ChronicleArea[] getElements()
 * @method ChronicleArea|null first()
 */
class ChronicleAreas extends ObjectSet
{
    /**
     * @return string[] The names
     */
    public function getNames(): array
    {
        $names = [];
        foreach ($this->getElements() as $chronicleArea) {
            $names[] = $chronicleArea->name;
        }
        return $names;
    }

    /**
     * @param string $name
     * @return bool Whether the set holds the area
     */
    public function hasArea(string $name): bool
    {
        return $this->getByUniqueKey(ChronicleArea::uniqueKeyStatic($name)) instanceof ChronicleArea;
    }
}
