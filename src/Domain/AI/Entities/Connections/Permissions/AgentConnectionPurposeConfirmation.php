<?php

declare(strict_types=1);

namespace DDD\Domain\AI\Entities\Connections\Permissions;

use DDD\Domain\AI\Entities\Connections\AgentConnection;
use DDD\Domain\Base\Entities\ValueObject;
use Symfony\Component\Validator\Constraints\Choice;

/**
 * What one account is for, confirmed once for an account connected before purposes existed: stores the purpose only,
 * never a level ({@see \DDD\Domain\AI\Services\Connections\AgentConnectionPermissionSettingsService::confirmPurpose()}).
 * Since the connections redesign.
 */
class AgentConnectionPurposeConfirmation extends ValueObject
{
    /** @var int The connection */
    public int $connectionId = 0;

    /** @var string PERSONAL, AGENT or TEAM */
    #[Choice(choices: AgentConnection::PURPOSES)]
    public string $purpose = AgentConnection::PURPOSE_PERSONAL;
}
