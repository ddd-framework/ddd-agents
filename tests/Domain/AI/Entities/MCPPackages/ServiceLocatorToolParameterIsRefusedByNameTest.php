<?php

declare(strict_types=1);

namespace DDD\Tests\Agents\Domain\AI\Entities\MCPPackages;

use DDD\Domain\AI\Entities\MCPPackages\MCPPackageDocumentation;
use DDD\Infrastructure\Exceptions\InternalErrorException;
use DDD\Infrastructure\Services\DDDService;
use DDD\Presentation\Mcp\Services\MCPToolExecutorService;
use ReflectionMethod;
use DDD\Presentation\Base\OpenApi\Exceptions\TypeDefinitionMissingOrWrong;
use DDD\Tests\Agents\Domain\AI\Entities\MCPPackages\Probes\ProbeLocatorParameterMCPPackage;
use DDD\Tests\Agents\Domain\AI\Entities\MCPPackages\Probes\ProbeLocatorSubclass;
use DDD\Tests\Agents\Support\UnitTestCase;

/**
 * A tool parameter typed on the service locator (a subclass of DDDService) is not injected: the documentation build
 * refuses it with a message that names the parameter, the cause and the way out, not the generic "inputs of type
 * RequestDTO, ValueObject or Entity" line.
 */
class ServiceLocatorToolParameterIsRefusedByNameTest extends UnitTestCase
{
    public function testTheRefusalNamesTheParameterTheLocatorAndTheWayOut(): void
    {
        try {
            MCPPackageDocumentation::createFromClassName(ProbeLocatorParameterMCPPackage::class);
            self::fail('a locator parameter is refused');
        } catch (TypeDefinitionMissingOrWrong $typeDefinitionMissingOrWrong) {
            $message = $typeDefinitionMissingOrWrong->getMessage();
            self::assertStringContainsString('$probeLocatorSubclass', $message);
            self::assertStringContainsString('probeReadNotesThroughTheLocator', $message);
            self::assertStringContainsString(DDDService::class, $message);
            self::assertStringContainsString('::instance()', $message);
        }
    }

    public function testACallOfSuchAToolIsRefusedWithTheSameSentence(): void
    {
        $this->expectException(InternalErrorException::class);
        $this->expectExceptionMessage('$probeLocatorSubclass of ' . ProbeLocatorParameterMCPPackage::class . '::probeReadNotesThroughTheLocator() is typed ' . ProbeLocatorSubclass::class . ', the service locator');
        (new MCPToolExecutorService())->buildMethodArguments(new ReflectionMethod(ProbeLocatorParameterMCPPackage::class, 'probeReadNotesThroughTheLocator'), []);
    }
}
