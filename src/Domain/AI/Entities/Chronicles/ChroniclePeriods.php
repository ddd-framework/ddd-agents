<?php

declare(strict_types=1);

namespace DDD\Domain\AI\Entities\Chronicles;

use DDD\Domain\Base\Entities\ObjectSet;

/**
 * Periods of the chronicle in order (e.g. the due periods, oldest first). One period may appear more than once.
 *
 * @property ChroniclePeriod[] $elements
 * @method ChroniclePeriod[] getElements()
 * @method ChroniclePeriod|null first()
 */
class ChroniclePeriods extends ObjectSet
{
    /**
     * @param ChroniclePeriod[] $chroniclePeriods
     * @return static The periods in the given order
     */
    public static function fromList(array $chroniclePeriods): static
    {
        $chroniclePeriodSet = new static();
        foreach ($chroniclePeriods as $chroniclePeriod) {
            $chroniclePeriodSet->add($chroniclePeriod);
        }
        return $chroniclePeriodSet;
    }
}
