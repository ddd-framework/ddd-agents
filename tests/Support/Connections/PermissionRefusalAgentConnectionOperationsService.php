<?php

declare(strict_types=1);

namespace DDD\Tests\Agents\Support\Connections;

use DDD\Domain\AI\Services\Connections\AgentConnectionOperation;
use DDD\Domain\AI\Services\Connections\AgentConnectionPermissionProfilesService;

/** The gate of the skipped drives with a scripted explainer: the permission refusal is built without a database */
class PermissionRefusalAgentConnectionOperationsService extends SkippedDrivesAgentConnectionOperationsService
{
    public ?ExplainedPermissionProfilesService $explainedPermissionProfilesService = null;

    protected function getPermissionProfilesService(): AgentConnectionPermissionProfilesService
    {
        return $this->explainedPermissionProfilesService ?? parent::getPermissionProfilesService();
    }

    /** The ways out a refusal names for the model (the gate's protected text), for a test to read */
    public function buildWaysOutGuidanceOfRefusal(AgentConnectionOperation $agentConnectionOperation, string $neededLevel): string
    {
        return $this->buildWaysOutGuidance($agentConnectionOperation, $neededLevel);
    }
}
