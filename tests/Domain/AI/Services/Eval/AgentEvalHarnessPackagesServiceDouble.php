<?php

declare(strict_types=1);

namespace DDD\Tests\Agents\Domain\AI\Services\Eval;

use DDD\Domain\AI\Services\Eval\AgentEvalHarnessPackagesService;

/** The harness-only packages of the test's modules */
class AgentEvalHarnessPackagesServiceDouble extends AgentEvalHarnessPackagesService
{
    /** @var array<int, class-string> */
    public array $harnessPackageClasses = [];

    public function findHarnessPackageClasses(): array
    {
        return $this->harnessPackageClasses;
    }
}
