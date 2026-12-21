<?php

declare(strict_types=1);

namespace DDD\Domain\AI\Entities\Chronicles;

use DDD\Domain\Base\Entities\ObjectSet;

/**
 * The numbers of a chronicle entry, in the order the fact sheet lists them.
 *
 * @property ChronicleFact[] $elements
 * @method ChronicleFact[] getElements()
 * @method ChronicleFact|null first()
 */
class ChronicleFacts extends ObjectSet
{
    /**
     * @param string $key
     * @param string $label
     * @param float|int $value
     * @param string|null $unit
     * @return void
     */
    public function addFact(string $key, string $label, float|int $value, ?string $unit = null): void
    {
        $chronicleFact = ChronicleFact::create($key, $label, $value, $unit);
        $this->add($chronicleFact);
    }

    /**
     * @param string $key
     * @return float|null The value of the fact with the key; null without one
     */
    public function findValue(string $key): ?float
    {
        foreach ($this->getElements() as $chronicleFact) {
            if ($chronicleFact->key === $key) {
                return $chronicleFact->value;
            }
        }
        return null;
    }
}
