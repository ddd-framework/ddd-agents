<?php

declare(strict_types=1);

namespace DDD\Tests\Agents\Domain\AI\Connections;

use DDD\Domain\AI\Entities\Connections\AgentConnectionAction;
use DDD\Domain\AI\Entities\Connections\AgentConnectionPermission;
use DDD\Domain\AI\Entities\Connections\AgentConnectionToolOperation;
use DDD\Domain\AI\Entities\MCPPackages\MCPTool;
use DDD\Presentation\Mcp\Client\Connections\AgentConnectionsBaseMCPPackage;
use DDD\Presentation\Mcp\Client\Connections\AgentConnectionsCalendarMCPPackage;
use DDD\Presentation\Mcp\Client\Connections\AgentConnectionsChatMCPPackage;
use DDD\Presentation\Mcp\Client\Connections\AgentConnectionsContactsMCPPackage;
use DDD\Presentation\Mcp\Client\Connections\AgentConnectionsDocumentsMCPPackage;
use DDD\Presentation\Mcp\Client\Connections\AgentConnectionsFilesMCPPackage;
use DDD\Presentation\Mcp\Client\Connections\AgentConnectionsMailMCPPackage;
use DDD\Tests\Agents\Support\UnitTestCase;
use LogicException;
use ReflectionClass;
use ReflectionMethod;

/**
 * Every tool of a connection package with a capability declares #[AgentConnectionToolOperation]; the declaration
 * agrees with the steps the tool runs (the operations its body names need exactly the declared level, the needed
 * level coming from AgentConnectionPermission::levelNeededFor() on both sides), and a step above its declaration is
 * refused before anything runs.
 */
class AgentConnectionToolOperationDeclarationsTest extends UnitTestCase
{
    protected const array CONNECTION_PACKAGE_CLASSES = [
        AgentConnectionsCalendarMCPPackage::class,
        AgentConnectionsChatMCPPackage::class,
        AgentConnectionsContactsMCPPackage::class,
        AgentConnectionsDocumentsMCPPackage::class,
        AgentConnectionsFilesMCPPackage::class,
        AgentConnectionsMailMCPPackage::class,
    ];

    public function testEveryConnectionToolDeclaresItsOperation(): void
    {
        foreach (self::CONNECTION_PACKAGE_CLASSES as $packageClass) {
            $packageReflectionClass = new ReflectionClass($packageClass);
            self::assertNotSame('', $packageReflectionClass->getConstant('CAPABILITY'), $packageClass);
            foreach ($packageReflectionClass->getMethods(ReflectionMethod::IS_PUBLIC) as $reflectionMethod) {
                if ($reflectionMethod->getAttributes(MCPTool::class) === []) {
                    continue;
                }
                $agentConnectionToolOperation = AgentConnectionToolOperation::findOnToolMethod($reflectionMethod);
                self::assertNotNull($agentConnectionToolOperation, $packageClass . '::' . $reflectionMethod->getName() . ' declares #[AgentConnectionToolOperation]');
                self::assertSame($packageReflectionClass->getConstant('CAPABILITY'), $agentConnectionToolOperation->resolveCapability($packageReflectionClass));
            }
        }
    }

    public function testTheDeclarationNeedsTheLevelOfTheOperationsTheToolRuns(): void
    {
        $checkedToolCount = 0;
        foreach (self::CONNECTION_PACKAGE_CLASSES as $packageClass) {
            foreach ((new ReflectionClass($packageClass))->getMethods(ReflectionMethod::IS_PUBLIC) as $reflectionMethod) {
                $agentConnectionToolOperation = AgentConnectionToolOperation::findOnToolMethod($reflectionMethod);
                if ($agentConnectionToolOperation === null) {
                    continue;
                }
                $namedOperations = $this->findOperationsNamedInMethodBody($reflectionMethod);
                if ($namedOperations === []) {
                    continue; // the tool passes its operation through a helper: the runtime check covers it
                }
                $highestNeededLevel = AgentConnectionPermission::LEVEL_OFF;
                foreach ($namedOperations as $namedOperation) {
                    $highestNeededLevel = AgentConnectionPermission::rankOfLevel(AgentConnectionPermission::levelNeededFor($namedOperation, false)) > AgentConnectionPermission::rankOfLevel($highestNeededLevel)
                        ? AgentConnectionPermission::levelNeededFor($namedOperation, false)
                        : $highestNeededLevel;
                }
                self::assertSame($highestNeededLevel, $agentConnectionToolOperation->getNeededLevel(), $packageClass . '::' . $reflectionMethod->getName());
                $checkedToolCount++;
            }
        }
        self::assertGreaterThan(20, $checkedToolCount, 'most tools name their operation in their own body');
    }

    public function testAStepAboveItsDeclarationIsRefusedBeforeAnythingRuns(): void
    {
        $filesPackage = new class extends AgentConnectionsFilesMCPPackage {
            public function checkStep(string $toolName, string $capability, string $operation): void
            {
                $this->requireOperationWithinToolDeclaration($toolName, $capability, $operation);
            }
        };

        $filesPackage->checkStep('renameFile', AgentConnectionPermission::CAPABILITY_FILES, AgentConnectionAction::OPERATION_UPDATE);
        $filesPackage->checkStep('renameFile', AgentConnectionPermission::CAPABILITY_FILES, AgentConnectionAction::OPERATION_READ);
        $filesPackage->checkStep('aStepWithoutATool', AgentConnectionPermission::CAPABILITY_FILES, AgentConnectionAction::OPERATION_DELETE);
        try {
            $filesPackage->checkStep('renameFile', AgentConnectionPermission::CAPABILITY_FILES, AgentConnectionAction::OPERATION_DELETE);
            self::fail('a delete step under a write declaration is refused');
        } catch (LogicException $mismatch) {
            self::assertStringContainsString('renameFile declares FILES at WRITE_WITH_APPROVAL', $mismatch->getMessage());
        }
        $this->expectException(LogicException::class);
        $filesPackage->checkStep('renameFile', AgentConnectionPermission::CAPABILITY_MAIL, AgentConnectionAction::OPERATION_READ);
    }

    public function testTheBasePackageNamesNoCapability(): void
    {
        self::assertSame('', AgentConnectionsBaseMCPPackage::CAPABILITY, 'a package without a capability (the overview) declares nothing and is never filtered');
    }

    /** @return string[] the `AgentConnectionAction::OPERATION_*` values named in the method's own body */
    protected function findOperationsNamedInMethodBody(ReflectionMethod $reflectionMethod): array
    {
        $sourceLines = file((string)$reflectionMethod->getFileName());
        $bodyText = implode('', array_slice($sourceLines, $reflectionMethod->getStartLine(), $reflectionMethod->getEndLine() - $reflectionMethod->getStartLine()));
        preg_match_all('/AgentConnectionAction::(OPERATION_[A-Z_]+)/', $bodyText, $operationMatches);
        $namedOperations = [];
        foreach (array_unique($operationMatches[1]) as $operationConstantName) {
            $namedOperations[] = (string)constant(AgentConnectionAction::class . '::' . $operationConstantName);
        }
        return $namedOperations;
    }
}
