<?php

declare(strict_types=1);

namespace DDD\Domain\AI\Entities\Connections\Permissions;

use DDD\Domain\Base\Entities\ValueObject;

/**
 * One line of a purpose change or a preset reset: what changes from which value to which. A raise is offered and
 * confirmed line by line (unticked lines stay); a lowering applies. Since 0.47.0.
 */
class AgentConnectionPermissionChangeLine extends ValueObject
{
    public const string FIELD_LEVEL = 'LEVEL';
    public const string FIELD_PLACE = 'PLACE';
    public const string FIELD_APPROVER = 'APPROVER';
    public const string FIELD_MAIN = 'MAIN';
    public const string FIELD_OWNER_REQUEST = 'OWNER_REQUEST';

    /**
     * Not a choice, a consequence: a personal account leaves its purpose, so the cap of a personal account in a space
     * ("… with approval") no longer holds there and the release's stored ceiling applies again (`fromValue` the cap,
     * `toValue` the level it then holds). Neither raised nor optional: it comes with the purpose. Since 0.47.0.
     */
    public const string FIELD_PERSONAL_CAP_LIFTED = 'PERSONAL_CAP_LIFTED';

    /** @var string The key a request names to take the line: "<field>:<capability or space id>" */
    public string $lineKey = '';

    public string $field = self::FIELD_LEVEL;

    public ?string $capability = null;

    public ?int $agentSpaceId = null;

    public ?string $placeLabel = null;

    public ?string $fromValue = null;

    public ?string $toValue = null;

    /** @var bool The line widens what the agent may do (offered, never applied silently) */
    public bool $isRaise = false;

    /** @var bool A person may leave the line out */
    public bool $isOptional = false;
}
