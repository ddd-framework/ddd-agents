<?php

declare(strict_types=1);

namespace DDD\Domain\AI\Entities\Connections;

use DDD\Domain\AI\Entities\Connections\Adapters\AgentConnectionDriveItems;
use DDD\Domain\Base\Entities\ValueObject;

/**
 * What an active rule root of a drive connection stands for now ({@see AgentConnectionDriveRoot::RULE_KINDS}): the
 * shared drives it covers and, for the whole account and for My Drive, the account's own drive, as a management view
 * lists them.
 */
class AgentConnectionDriveRootRuleResolution extends ValueObject
{
    /** @var int The rule root */
    public int $agentConnectionDriveRootId = 0;

    /** @var string ALL_SHARED_DRIVES, WHOLE_ACCOUNT or MY_DRIVE */
    public string $rootKind = '';

    /** @var int|null How many shared drives the rule covers now (0 for MY_DRIVE); null when the provider could not be asked (no drive adapter, an unusable connection) */
    public ?int $resolvedDriveCount = null;

    /** @var AgentConnectionDriveItems|null The items it stands for now: the shared drives, and for the whole account first the account's own drive; for MY_DRIVE that drive alone */
    public ?AgentConnectionDriveItems $resolvedItems = null;
}
