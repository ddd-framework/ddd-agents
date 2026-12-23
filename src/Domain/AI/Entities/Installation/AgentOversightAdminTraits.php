<?php

declare(strict_types=1);

namespace DDD\Domain\AI\Entities\Installation;

use DDD\Domain\Base\Entities\ObjectSet;

/**
 * The oversight admin traits the installation check looks for ({@see AgentOversightAdminTrait}), one per trait.
 *
 * @property AgentOversightAdminTrait[] $elements
 * @method AgentOversightAdminTrait[] getElements()
 * @method AgentOversightAdminTrait|null getByUniqueKey(string $uniqueKey)
 */
class AgentOversightAdminTraits extends ObjectSet
{
}
