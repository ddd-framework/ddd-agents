<?php

declare(strict_types=1);

namespace DDD\Domain\AI\Entities\Connections\Permissions;

use DDD\Domain\Base\Entities\ValueObject;

/**
 * The name of something a history entry names (an account, a connection, an agent space), as the application gives
 * it. Since 0.47.0.
 */
class AgentConnectionPermissionName extends ValueObject
{
    public const string KIND_ACCOUNT = 'ACCOUNT';
    public const string KIND_CONNECTION = 'CONNECTION';
    public const string KIND_AGENT_SPACE = 'AGENT_SPACE';

    public string $kind = self::KIND_ACCOUNT;

    public int $referenceId = 0;

    public string $label = '';

    public static function of(string $kind, int $referenceId, string $label): static
    {
        $permissionName = new static();
        $permissionName->kind = $kind;
        $permissionName->referenceId = $referenceId;
        $permissionName->label = $label;
        return $permissionName;
    }
}
