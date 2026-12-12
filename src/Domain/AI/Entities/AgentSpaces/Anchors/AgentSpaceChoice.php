<?php

declare(strict_types=1);

namespace DDD\Domain\AI\Entities\AgentSpaces\Anchors;

use DDD\Domain\Base\Entities\ValueObject;
use DDD\Infrastructure\Validation\Constraints\Choice;

/**
 * One space an account may choose (the chip's list) or the description of the space a conversation works in (the
 * expand `agentSpace(expand=agentSpaceChoice)`): its key, kind, label, icon and group. The record fields are RESERVED
 * for the record spaces of a later release and always empty in this one, so that release adds rows, not a new shape.
 */
class AgentSpaceChoice extends ValueObject
{
    /** @var string The key to start in or move to ({@see AgentSpaceKey}), e.g. `shared:INTERNAL_ADMINS`, `personal` */
    public string $agentSpaceKey;

    /** @var string SHARED, PERSONAL or RECORD (reserved) */
    #[Choice(choices: AgentSpaceAnchor::KINDS)]
    public string $kind;

    /** @var string The name the owner reads */
    public string $label;

    /** @var string|null The icon name (the application's icon set) */
    public ?string $icon = null;

    /** @var string The group of the list (`shared`, `personal`; a record kind later), in the order Shared, Personal, records */
    public string $groupKey;

    /** @var string The group's heading */
    public string $groupLabel;

    /** @var int|null The space's id; null until its first use (the list never creates a space) */
    public ?int $agentSpaceId = null;

    /** @var bool Whether others than the conversation's owner read the conversations of this space */
    public bool $isReadByOthers = false;

    /** @var bool Whether this is the account's default space for a start without a named space */
    public bool $isDefault = false;

    /** @var string|null RESERVED: the record kind of a record space */
    public ?string $recordKind = null;

    /** @var int|null RESERVED: the record id of a record space */
    public ?int $recordId = null;

    public function uniqueKey(): string
    {
        return static::uniqueKeyStatic($this->agentSpaceKey);
    }
}
