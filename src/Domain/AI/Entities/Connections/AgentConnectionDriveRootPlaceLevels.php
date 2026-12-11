<?php

declare(strict_types=1);

namespace DDD\Domain\AI\Entities\Connections;

use DDD\Domain\Base\Entities\ObjectSet;

/**
 * The recipients of one folder with their steps ({@see AgentConnectionDriveRootPlaceLevel}), the owner first
 *
 * @property AgentConnectionDriveRootPlaceLevel[] $elements
 * @method AgentConnectionDriveRootPlaceLevel[] getElements()
 * @method AgentConnectionDriveRootPlaceLevel|null first()
 */
class AgentConnectionDriveRootPlaceLevels extends ObjectSet
{
}
