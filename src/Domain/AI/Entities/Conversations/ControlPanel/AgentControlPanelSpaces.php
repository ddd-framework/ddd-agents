<?php

declare(strict_types=1);

namespace DDD\Domain\AI\Entities\Conversations\ControlPanel;

use DDD\Domain\Base\Entities\ObjectSet;

/**
 * The agent spaces of the control panel with their conversation counts ({@see AgentControlPanelSpace}), the busiest
 * first; the row without a space id counts the conversations at account level.
 *
 * @property AgentControlPanelSpace[] $elements
 * @method AgentControlPanelSpace[] getElements()
 * @method AgentControlPanelSpace|null first()
 * @method AgentControlPanelSpace|null getByUniqueKey(string $uniqueKey)
 */
class AgentControlPanelSpaces extends ObjectSet
{
    /**
     * The ids of the spaces the rows name (the account-level row names none).
     *
     * @return int[]
     */
    public function getAgentSpaceIds(): array
    {
        $agentSpaceIds = [];
        foreach ($this->getElements() as $agentControlPanelSpace) {
            if ($agentControlPanelSpace->agentSpaceId !== null) {
                $agentSpaceIds[] = $agentControlPanelSpace->agentSpaceId;
            }
        }
        return $agentSpaceIds;
    }
}
