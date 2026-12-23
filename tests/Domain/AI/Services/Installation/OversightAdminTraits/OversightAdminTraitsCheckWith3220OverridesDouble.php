<?php

declare(strict_types=1);

namespace DDD\Tests\Agents\Domain\AI\Services\Installation\OversightAdminTraits;

use DDD\Domain\AI\Entities\Installation\AgentInstallationFindings;
use DDD\Domain\AI\Entities\Installation\AgentOversightAdminTrait;

/**
 * A host subclass written against 3.22.0: it overrides addFindingsOfMountedTrait() and isProbeAccountRefusedByAccessHook()
 * with their 3.22.0 signatures. It must load, and both overrides must still be called.
 */
class OversightAdminTraitsCheckWith3220OverridesDouble extends OversightAdminTraitsCheckWithFixtureControllersDouble
{
    /** @var string[] The controllers addFindingsOfMountedTrait() was called for */
    public array $controllerClassNamesOfMountedTraitCalls = [];

    /** @var string[] The roles isProbeAccountRefusedByAccessHook() was asked about */
    public array $probeRoleNamesAsked = [];

    /** @var string[] The roles the host's own judgement counts as refused (its hooks refuse them in a way the probe cannot see) */
    public array $probeRoleNamesRefusedByTheHost = [];

    protected function addFindingsOfMountedTrait(
        AgentInstallationFindings $agentInstallationFindings,
        string $controllerClassName,
        AgentOversightAdminTrait $agentOversightAdminTrait
    ): void {
        $this->controllerClassNamesOfMountedTraitCalls[] = $controllerClassName;
        parent::addFindingsOfMountedTrait($agentInstallationFindings, $controllerClassName, $agentOversightAdminTrait);
    }

    protected function isProbeAccountRefusedByAccessHook(string $controllerClassName, string $accessHookMethodName, string $probeRoleName): bool
    {
        $this->probeRoleNamesAsked[] = $probeRoleName;
        if (in_array($probeRoleName, $this->probeRoleNamesRefusedByTheHost, true)) {
            return true;
        }
        return parent::isProbeAccountRefusedByAccessHook($controllerClassName, $accessHookMethodName, $probeRoleName);
    }
}
