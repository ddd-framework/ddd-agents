<?php

declare(strict_types=1);

namespace DDD\Domain\AI\Entities\Connections\Permissions;

use DDD\Domain\AI\Entities\Connections\AgentConnection;
use DDD\Domain\Base\Entities\ValueObject;

/**
 * The permission profile of one connection as a person sees it: what it is for, where the agent may use it, the
 * levels per capability and place with the limit that caps each, who approves, what the agent takes it for first, the
 * preset and its deviations, and the switch "on your explicit request". Read data only: the screens of the list, the
 * profile, the comparison and the cell editor are built from it. Since 0.47.0.
 */
class AgentConnectionPermissionProfile extends ValueObject
{
    public int $agentConnectionId = 0;

    public string $label = '';

    public ?string $provider = null;

    public ?string $externalAddress = null;

    public string $status = AgentConnection::STATUS_CONNECTED;

    public string $ownership = AgentConnection::OWNERSHIP_ACCOUNT_GRANTED;

    /** @var string|null PERSONAL, AGENT, TEAM; null = not chosen yet (the connection is unused) */
    public ?string $purpose = null;

    /** @var bool A person confirmed the purpose ("noch nicht eingeordnet" when false) */
    public bool $isPurposeConfirmed = false;

    /** @var bool The viewer owns the connection (a personal one) */
    public bool $isViewerOwner = false;

    /** @var bool The viewer may change the profile (owner, or the system right for a system connection) */
    public bool $mayChange = false;

    /** @var int|null The owning account of a personal connection */
    public ?int $ownerAccountId = null;

    /** @var string|null The owner's name as the application gives it */
    public ?string $ownerLabel = null;

    /** @var AgentConnectionPermissionPlaces*/
    public AgentConnectionPermissionPlaces $places;

    /** @var AgentConnectionPermissionRows*/
    public AgentConnectionPermissionRows $rows;

    /** @var string OWNER or ASKER: the rule that holds */
    public string $approverRule = AgentConnection::APPROVER_OWNER;

    /** @var bool The rule is the purpose's default (nothing stored) */
    public bool $isApproverRuleDefault = true;

    /** @var string|null The preset the profile last took */
    public ?string $presetPurpose = null;

    /** @var AgentConnectionPermissionDeviations*/
    public AgentConnectionPermissionDeviations $deviations;

    /** @var bool The path "on your explicit request" exists for this connection (a personal one) */
    public bool $isOwnerRequestAvailable = false;

    /** @var bool The switch is on */
    public bool $isOwnerRequestAllowed = false;

    /** @var string|null The kind of the last provider error (a reconnect hint) */
    public ?string $lastErrorKind = null;

    /** @var string[] The capabilities whose own level the application's ceiling caps */
    public array $cappedCapabilities = [];

    /** @var string[] The capabilities whose set level waits for the provider's consent */
    public array $consentMissingCapabilities = [];

    public function __construct()
    {
        parent::__construct();
        $this->places = AgentConnectionPermissionPlaces::newInstance();
        $this->rows = AgentConnectionPermissionRows::newInstance();
        $this->deviations = AgentConnectionPermissionDeviations::newInstance();
    }
}
