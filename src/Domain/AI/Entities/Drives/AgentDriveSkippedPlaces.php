<?php

declare(strict_types=1);

namespace DDD\Domain\AI\Entities\Drives;

use DDD\Domain\Base\Entities\ObjectSet;

/**
 * The places one `findFiles` call left out, each with its reason.
 *
 * @property AgentDriveSkippedPlace[] $elements
 * @method AgentDriveSkippedPlace[] getElements()
 */
class AgentDriveSkippedPlaces extends ObjectSet
{
}
