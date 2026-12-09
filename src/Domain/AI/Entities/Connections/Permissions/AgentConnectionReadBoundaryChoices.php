<?php

declare(strict_types=1);

namespace DDD\Domain\AI\Entities\Connections\Permissions;

use DDD\Domain\AI\Entities\Connections\AgentConnectionPermission;
use DDD\Domain\AI\Entities\Connections\AgentConnectionScopeBoundary;
use DDD\Domain\Base\Entities\ValueObject;

/**
 * What a person can pick to narrow the reading of one capability: the mail labels, calendars, contact groups, drive
 * roots or chat channels of the connection, with their names. Where the provider lists nothing the screen takes free
 * entry ({@see $allowsFreeEntry}). Since the permissions release.
 */
class AgentConnectionReadBoundaryChoices extends ValueObject
{
    public string $capability = AgentConnectionPermission::CAPABILITY_MAIL;

    public string $kind = AgentConnectionScopeBoundary::KIND_LABEL;

    /** @var AgentConnectionReadBoundaryValues*/
    public AgentConnectionReadBoundaryValues $choices;

    /** @var bool The connection's provider lists the values (else only free entry) */
    public bool $isListAvailable = false;

    /** @var bool A value that is not listed may be typed in (an id the provider knows) */
    public bool $allowsFreeEntry = true;

    public function __construct()
    {
        parent::__construct();
        $this->choices = AgentConnectionReadBoundaryValues::newInstance();
    }
}
