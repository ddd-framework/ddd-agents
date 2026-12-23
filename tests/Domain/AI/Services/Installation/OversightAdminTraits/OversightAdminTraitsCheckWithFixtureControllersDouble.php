<?php

declare(strict_types=1);

namespace DDD\Tests\Agents\Domain\AI\Services\Installation\OversightAdminTraits;

use DDD\Domain\AI\Entities\Installation\AgentOversightAdminTrait;
use DDD\Domain\AI\Entities\Installation\AgentOversightAdminTraits;
use DDD\Domain\AI\Services\Installation\AgentOversightAdminTraitsInstallationCheckService;
use DDD\Domain\Common\Entities\Roles\Role;

/** The check over fixture controllers instead of the router, with the operator fixture trait beside the package's. */
class OversightAdminTraitsCheckWithFixtureControllersDouble extends AgentOversightAdminTraitsInstallationCheckService
{
    /** @var string[] */
    public array $controllerClassNames = [];

    protected function findControllerClassNamesOfRoutes(): array
    {
        return $this->controllerClassNames;
    }

    protected function buildOversightAdminTraits(): AgentOversightAdminTraits
    {
        $agentOversightAdminTraits = parent::buildOversightAdminTraits();
        $agentOversightAdminTrait = AgentOversightAdminTrait::create(OperatorScreenFixtureTrait::class, 'throwForbiddenUnlessOperatorScreenAllowed', 'the operators only', [Role::LOGIN, Role::ADMIN]);
        $agentOversightAdminTraits->add($agentOversightAdminTrait);
        return $agentOversightAdminTraits;
    }
}
