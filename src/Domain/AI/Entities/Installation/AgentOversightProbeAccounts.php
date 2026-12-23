<?php

declare(strict_types=1);

namespace DDD\Domain\AI\Entities\Installation;

use DDD\Domain\Base\Entities\ObjectSet;

/**
 * The probe accounts the installation check `oversightAdminTraits` calls an access hook with
 * ({@see AgentOversightProbeAccount}), one per description, in the order they are tried.
 *
 * @property AgentOversightProbeAccount[] $elements
 * @method AgentOversightProbeAccount[] getElements()
 * @method AgentOversightProbeAccount|null getByUniqueKey(string $uniqueKey)
 */
class AgentOversightProbeAccounts extends ObjectSet
{
    /** Whether one of the probe accounts may use the agent without the oversight right */
    public function hasAgentUserWithoutOversightRight(): bool
    {
        foreach ($this->getElements() as $agentOversightProbeAccount) {
            if ($agentOversightProbeAccount->isAgentUserWithoutOversightRight) {
                return true;
            }
        }
        return false;
    }
}
