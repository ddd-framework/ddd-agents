<?php

declare(strict_types=1);

namespace DDD\Domain\AI\Services\Eval;

use DDD\Domain\AI\Entities\MCPPackages\MCPPackage;
use DDD\Infrastructure\Services\Service;
use Symfony\Component\DependencyInjection\Attribute\AutowireIterator;
use Symfony\Contracts\Service\Attribute\Required;

/**
 * The harness-only tool packages of every module ({@see AgentEvalHarnessPackagesProvider}), in registration order, each
 * once; a class that is no {@see MCPPackage} is left out.
 */
class AgentEvalHarnessPackagesService extends Service
{
    /** @var iterable<AgentEvalHarnessPackagesProvider> */
    protected iterable $providers = [];

    /** @param iterable<AgentEvalHarnessPackagesProvider> $providers */
    #[Required]
    public function setProviders(
        #[AutowireIterator(AgentEvalHarnessPackagesProvider::TAG)]
        iterable $providers
    ): void {
        $this->providers = $providers;
    }

    /** @return array<int, class-string> */
    public function findHarnessPackageClasses(): array
    {
        $packageClasses = [];
        foreach ($this->providers as $provider) {
            foreach ($provider->findHarnessPackageClasses() as $packageClass) {
                if (is_string($packageClass) && is_a($packageClass, MCPPackage::class, true)) {
                    $packageClasses[$packageClass] = true;
                }
            }
        }
        return array_keys($packageClasses);
    }
}
