<?php

declare(strict_types=1);

namespace DDD\Domain\AI\Entities\Connections;

use DDD\Domain\Base\Entities\ValueObject;

/**
 * Where a new OAuth connection is shared once its consent completes: the visibility (`OWNER_ONLY` or `AGENT_SPACE`)
 * and the agent space of a share. Decided per connect start by
 * {@see \DDD\Presentation\Api\Admin\Connections\AdminAgentConnectionsTrait::resolveConnectShareTarget()}.
 */
class AgentConnectionShareTarget extends ValueObject
{
    /** @var string|null OWNER_ONLY or AGENT_SPACE; null = OWNER_ONLY */
    public ?string $visibility = null;

    /** @var int|null The agent space a share goes to (with AGENT_SPACE) */
    public ?int $targetAgentSpaceId = null;

    public static function of(?string $visibility, ?int $targetAgentSpaceId): static
    {
        $agentConnectionShareTarget = new static();
        $agentConnectionShareTarget->visibility = $visibility;
        $agentConnectionShareTarget->targetAgentSpaceId = $targetAgentSpaceId;
        return $agentConnectionShareTarget;
    }
}
