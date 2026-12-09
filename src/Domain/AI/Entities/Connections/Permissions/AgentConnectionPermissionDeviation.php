<?php

declare(strict_types=1);

namespace DDD\Domain\AI\Entities\Connections\Permissions;

use DDD\Domain\Base\Entities\ValueObject;

/**
 * One line where a profile differs from the preset it last took. Since 0.47.0.
 */
class AgentConnectionPermissionDeviation extends ValueObject
{
    public const string FIELD_LEVEL = 'LEVEL';
    public const string FIELD_PLACE = 'PLACE';
    public const string FIELD_APPROVER = 'APPROVER';
    public const string FIELD_OWNER_REQUEST = 'OWNER_REQUEST';

    public string $field = self::FIELD_LEVEL;

    public ?string $capability = null;

    public ?int $agentSpaceId = null;

    public ?string $presetValue = null;

    public ?string $currentValue = null;
}
