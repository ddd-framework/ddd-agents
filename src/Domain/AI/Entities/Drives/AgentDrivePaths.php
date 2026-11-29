<?php

declare(strict_types=1);

namespace DDD\Domain\AI\Entities\Drives;

use DDD\Domain\Base\Entities\ObjectSet;

/**
 * Resolved drive paths, in the order added.
 *
 * @property AgentDrivePath[] $elements
 * @method AgentDrivePath|null first()
 * @method AgentDrivePath[] getElements()
 */
class AgentDrivePaths extends ObjectSet
{
}
