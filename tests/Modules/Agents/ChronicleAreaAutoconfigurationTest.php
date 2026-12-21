<?php

declare(strict_types=1);

namespace DDD\Tests\Agents\Modules\Agents;

use DDD\Domain\AI\Interfaces\ChronicleAreaInterface;
use DDD\Modules\Agents\AgentsModule;
use DDD\Symfony\CompilerPasses\ModuleCompilerPass;
use DDD\Tests\Agents\Domain\AI\Services\Chronicles\ChronicleAreaSourceDouble;
use PHPUnit\Framework\TestCase;
use ReflectionProperty;
use Symfony\Component\DependencyInjection\Compiler\RegisterAutoconfigureAttributesPass;
use Symfony\Component\DependencyInjection\Compiler\ResolveInstanceofConditionalsPass;
use Symfony\Component\DependencyInjection\ContainerBuilder;

/**
 * A host service implementing {@see ChronicleAreaInterface} gets the tag `ai.chronicle.area` by autoconfiguration: the
 * module no longer excludes its `Interfaces` namespaces, so the module pass registers the interface and Symfony reads
 * its `#[AutoconfigureTag]`. A tag the host writes by hand as well stays one tag.
 */
class ChronicleAreaAutoconfigurationTest extends TestCase
{
    protected function setUp(): void
    {
        $this->forgetDiscoveredModules();
    }

    protected function tearDown(): void
    {
        $this->forgetDiscoveredModules();
    }

    /** discoverModules() caches Composer's list per process; the test project below has no installed.json */
    protected function forgetDiscoveredModules(): void
    {
        (new ReflectionProperty(ModuleCompilerPass::class, 'discoveredModules'))->setValue(null, null);
    }

    /**
     * The module pass over the agents module, then Symfony's autoconfiguration passes, as the kernel runs them.
     *
     * @param bool $tagByHand Whether the host also tags its area service in its own configuration
     * @return ContainerBuilder
     */
    protected function buildContainerWithHostAreaSource(bool $tagByHand): ContainerBuilder
    {
        $containerBuilder = new ContainerBuilder();
        $containerBuilder->setParameter('kernel.project_dir', sys_get_temp_dir() . '/agents-chronicle-area-autoconfiguration');
        $containerBuilder->setParameter(ModuleCompilerPass::ADDITIONAL_MODULES_PARAMETER, [AgentsModule::class]);
        $hostDefinition = $containerBuilder->register('host.chronicle_area.orders', ChronicleAreaSourceDouble::class)
            ->setArguments(['ORDERS'])
            ->setAutoconfigured(true);
        if ($tagByHand) {
            $hostDefinition->addTag(ChronicleAreaInterface::TAG);
        }
        (new ModuleCompilerPass())->process($containerBuilder);
        (new RegisterAutoconfigureAttributesPass())->process($containerBuilder);
        (new ResolveInstanceofConditionalsPass())->process($containerBuilder);
        return $containerBuilder;
    }

    public function testTheModuleNoLongerExcludesItsInterfaces(): void
    {
        $this->assertNotContains('Interfaces', AgentsModule::getExcludePatterns());
    }

    public function testAHostAreaSourceIsTaggedByAutoconfiguration(): void
    {
        $containerBuilder = $this->buildContainerWithHostAreaSource(false);

        $this->assertTrue($containerBuilder->hasDefinition('.abstract.' . ChronicleAreaInterface::class));
        $this->assertSame([[]], $containerBuilder->getDefinition('host.chronicle_area.orders')->getTag(ChronicleAreaInterface::TAG));
    }

    public function testATagWrittenByHandStaysOneTag(): void
    {
        $containerBuilder = $this->buildContainerWithHostAreaSource(true);

        $this->assertSame([[]], $containerBuilder->getDefinition('host.chronicle_area.orders')->getTag(ChronicleAreaInterface::TAG));
    }
}
