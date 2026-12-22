<?php

declare(strict_types=1);

namespace DDD\Presentation\Api\Admin\Connections\Dtos;

use DDD\Domain\AI\Entities\Connections\AgentConnectionAccountLinks;
use DDD\Domain\AI\Entities\Connections\AgentConnectionActions;
use DDD\Domain\AI\Entities\Connections\AgentConnectionAddresses;
use DDD\Domain\AI\Entities\Connections\AgentConnectionLevelRequest;
use DDD\Domain\AI\Entities\Connections\AgentConnectionLevelRequests;
use DDD\Domain\AI\Entities\Connections\AgentConnectionPermissions;
use DDD\Domain\AI\Entities\Connections\AgentConnectionReleases;
use DDD\Presentation\Mcp\Client\Connections\Dtos\AgentConnectionSummaryDto;
use DDD\Presentation\Base\Dtos\RestResponseDto;
use DDD\Presentation\Base\OpenApi\Attributes\Parameter;

class AdminAgentConnectionGetResponseDto extends RestResponseDto
{
    #[Parameter(in: Parameter::RESPONSE, required: true)]
    public AgentConnectionSummaryDto $connection;

    #[Parameter(in: Parameter::RESPONSE, required: true)]
    public AgentConnectionPermissions $permissions;

    #[Parameter(in: Parameter::RESPONSE, required: true)]
    public AgentConnectionReleases $releases;

    /**
     * @var int[] The spaces the active release to every space of an account (`targetType` ACCOUNT_SPACES among
     * `releases`) holds in now: the spaces it covers without a release of their own; empty without such a release
     */
    #[Parameter(in: Parameter::RESPONSE, required: false)]
    public array $accountSpacesReleaseAgentSpaceIds = [];

    /** @var AgentConnectionAddresses|null The channels and addresses with their settings; null for an account that may not manage the connection */
    #[Parameter(in: Parameter::RESPONSE, required: false)]
    public ?AgentConnectionAddresses $addresses = null;

    /** @var AgentConnectionAccountLinks|null The chat users linked to accounts (a system connection); null for an account that may not manage it */
    #[Parameter(in: Parameter::RESPONSE, required: false)]
    public ?AgentConnectionAccountLinks $accountLinks = null;

    #[Parameter(in: Parameter::RESPONSE, required: true)]
    public AgentConnectionActions $actions;

    /** @var string[] The scopes the provider granted */
    #[Parameter(in: Parameter::RESPONSE, required: true)]
    public array $grantedScopes = [];

    /** @var AgentConnectionLevelRequest[] per capability the highest level the provider's grant covers; a higher level needs a consent first (OAuth start with connectionId) */
    #[Parameter(in: Parameter::RESPONSE, required: true)]
    public array $grantedLevels = [];

    /** @var AgentConnectionLevelRequests per capability the highest level the application allows (`capabilityLevelCeilings`); no level above it can be set, consented to or released */
    #[Parameter(in: Parameter::RESPONSE, required: true)]
    public AgentConnectionLevelRequests $allowedLevels;

    public function __construct()
    {
        parent::__construct();
        $this->allowedLevels = AgentConnectionLevelRequests::newInstance();
    }
}
