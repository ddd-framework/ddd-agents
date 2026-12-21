<?php

declare(strict_types=1);

namespace DDD\Tests\Agents\Domain\AI\Services\Installation;

use DDD\Domain\AI\Services\Installation\AgentInstallationCheckService;

/** The installation check over a fixed list of installed modules. */
class AgentInstallationCheckWithInstalledModulesDouble extends AgentInstallationCheckService
{
    /**
     * @param string[] $installedModuleClasses
     */
    public function __construct(public array $installedModuleClasses)
    {
    }

    protected function findInstalledModuleClasses(): array
    {
        return $this->installedModuleClasses;
    }
}
