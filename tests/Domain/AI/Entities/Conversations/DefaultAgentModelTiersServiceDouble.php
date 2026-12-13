<?php

declare(strict_types=1);

namespace DDD\Tests\Agents\Domain\AI\Entities\Conversations;

use DDD\Domain\AI\Services\Conversations\Agent\AgentDelegationModelTiersService;

/** The tiers service with a fixed agent default model, without container. */
class DefaultAgentModelTiersServiceDouble extends AgentDelegationModelTiersService
{
    public function __construct(public ?string $defaultAgentModelName = null)
    {
    }

    protected function findDefaultAgentModelName(): ?string
    {
        return $this->defaultAgentModelName;
    }
}
