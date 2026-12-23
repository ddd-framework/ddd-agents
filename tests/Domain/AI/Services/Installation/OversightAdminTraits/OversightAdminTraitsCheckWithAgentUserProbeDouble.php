<?php

declare(strict_types=1);

namespace DDD\Tests\Agents\Domain\AI\Services\Installation\OversightAdminTraits;

use DDD\Domain\AI\Entities\Installation\AgentOversightProbeAccount;
use DDD\Domain\AI\Entities\Installation\AgentOversightProbeAccounts;

/** The check over fixture controllers with a host's own probe account that may use the agent without the oversight right. */
class OversightAdminTraitsCheckWithAgentUserProbeDouble extends OversightAdminTraitsCheckWithFixtureControllersDouble
{
    protected function buildAgentUserProbeAccountsWithoutOversightRight(): AgentOversightProbeAccounts
    {
        $agentOversightProbeAccounts = AgentOversightProbeAccounts::newInstance();
        $agentOversightProbeAccount = AgentOversightProbeAccount::create(
            $this->buildProbeAccountWithRoles([EvalsBehindTheAgentRoleFixtureController::AGENT_USER_ROLE]),
            'an agent user of the host',
            true
        );
        $agentOversightProbeAccounts->add($agentOversightProbeAccount);
        return $agentOversightProbeAccounts;
    }
}
