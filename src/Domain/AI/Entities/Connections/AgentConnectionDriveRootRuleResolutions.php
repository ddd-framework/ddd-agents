<?php

declare(strict_types=1);

namespace DDD\Domain\AI\Entities\Connections;

use DDD\Domain\Base\Entities\ObjectSet;

/**
 * What the active rule roots of a connection stand for now, one per rule root
 * ({@see AgentConnectionDriveRootRuleResolution}).
 *
 * @property AgentConnectionDriveRootRuleResolution[] $elements
 * @method AgentConnectionDriveRootRuleResolution[] getElements()
 * @method AgentConnectionDriveRootRuleResolution|null first()
 * @method AgentConnectionDriveRootRuleResolution|null getByUniqueKey(string $uniqueKey)
 */
class AgentConnectionDriveRootRuleResolutions extends ObjectSet
{
}
