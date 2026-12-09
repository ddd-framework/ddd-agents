<?php

declare(strict_types=1);

namespace DDD\Domain\AI\Entities\Connections\Permissions;

use DDD\Domain\Base\Entities\ValueObject;

/**
 * One value of a read boundary as a person reads it: the provider's id of the label, calendar, contact group, folder or
 * channel, and its name (the id when no name is known). Since the permissions release.
 */
class AgentConnectionReadBoundaryValue extends ValueObject
{
    /** @var string The provider's id (what the boundary stores) */
    public string $value = '';

    /** @var string The name a person reads; the id when none is known */
    public string $label = '';

    public static function of(string $value, ?string $label = null): static
    {
        $boundaryValue = new static();
        $boundaryValue->value = $value;
        $boundaryValue->label = $label !== null && trim($label) !== '' ? $label : $value;
        return $boundaryValue;
    }
}
