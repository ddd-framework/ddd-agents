<?php

declare(strict_types=1);

namespace DDD\Tests\Agents\Domain\AI\Services\Conversations\Agent\ModelTiers;

use DDD\Domain\AI\Entities\Conversations\Agent\Delegation\AgentSubAgentRequest;
use DDD\Domain\AI\Entities\Conversations\AIConversation;
use DDD\Domain\AI\Services\Conversations\Agent\AgentDelegationModelTiersService;
use DDD\Domain\AI\Services\Conversations\Agent\AIConversationDelegationSpawnService;

/** The spawn's model choice on the tiers double, without container or trace. */
class SpawnServiceWithModelTiersDouble extends AIConversationDelegationSpawnService
{
    public AgentDelegationModelTiersServiceDouble $agentDelegationModelTiersServiceDouble;

    public function __construct()
    {
        $this->agentDelegationModelTiersServiceDouble = new AgentDelegationModelTiersServiceDouble();
    }

    public function chooseModelOfSubAgentRequestForTest(AIConversation $parentConversation, AgentSubAgentRequest $agentSubAgentRequest, ?string $modelNameOverride): void
    {
        $this->chooseModelOfSubAgentRequest($parentConversation, $agentSubAgentRequest, $modelNameOverride);
    }

    protected function delegationModelTiersService(): AgentDelegationModelTiersService
    {
        return $this->agentDelegationModelTiersServiceDouble;
    }

    protected function aiTrace(string $event, array $context = []): void
    {
    }
}
