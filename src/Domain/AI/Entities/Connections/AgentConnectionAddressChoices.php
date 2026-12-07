<?php

declare(strict_types=1);

namespace DDD\Domain\AI\Entities\Connections;

use DDD\Domain\Base\Entities\ObjectSet;

/**
 * The choices of one field of the channel form, each value once, in the host's order
 *
 * @property AgentConnectionAddressChoice[] $elements
 * @method AgentConnectionAddressChoice[] getElements()
 * @method AgentConnectionAddressChoice|null first()
 */
class AgentConnectionAddressChoices extends ObjectSet
{
    public function hasValue(string $value): bool
    {
        return $this->getByUniqueKey(AgentConnectionAddressChoice::uniqueKeyStatic($value)) !== null;
    }
}
