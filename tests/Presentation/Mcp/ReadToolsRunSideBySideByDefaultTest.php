<?php

declare(strict_types=1);

namespace DDD\Tests\Agents\Presentation\Mcp;

use DDD\Domain\AI\Entities\MCPPackages\MCPTool;
use DDD\Domain\AI\Entities\MCPPackages\MCPToolNotParallelSafe;
use DDD\Domain\AI\Entities\MCPPackages\MCPToolParallelSafe;
use DDD\Tests\Agents\Support\UnitTestCase;
use ReflectionClass;
use ReflectionMethod;
use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;

/**
 * The audit as a test: every READ tool of the package runs side by side with the other calls of a response unless it
 * opts out with #[MCPToolNotParallelSafe] and a code. A READ that writes a widget, pushes to the owner's screen or
 * attaches pictures without opting out fails here; so does a new READ added to the list below without an audit.
 */
class ReadToolsRunSideBySideByDefaultTest extends UnitTestCase
{
    /** @var string[] READ tools that opt out, with the code each declares */
    public const array OPTED_OUT_READ_TOOLS = [
        'actOnScreen' => MCPToolNotParallelSafe::CODE_OWNERS_SCREEN,
        'setAgentWindowMode' => MCPToolNotParallelSafe::CODE_OWNERS_SCREEN,
        'getCurrentScreen' => MCPToolNotParallelSafe::CODE_OWNERS_SCREEN,
        'listScreens' => MCPToolNotParallelSafe::CODE_OWNERS_SCREEN,
        'openScreen' => MCPToolNotParallelSafe::CODE_OWNERS_SCREEN,
        'highlightOnScreen' => MCPToolNotParallelSafe::CODE_OWNERS_SCREEN,
        'showFiles' => MCPToolNotParallelSafe::CODE_WRITES_CONVERSATION,
        'showImages' => MCPToolNotParallelSafe::CODE_WRITES_CONVERSATION,
        'viewDocumentPages' => MCPToolNotParallelSafe::CODE_ATTACHES_IMAGES,
        'viewImages' => MCPToolNotParallelSafe::CODE_ATTACHES_IMAGES,
        'searchMail' => MCPToolNotParallelSafe::CODE_WRITES_CONVERSATION,
        'readMailThread' => MCPToolNotParallelSafe::CODE_WRITES_CONVERSATION,
        'deriveMailSignature' => MCPToolNotParallelSafe::CODE_WRITES_SHARED_ROW,
        'proposeMailSignatureDesign' => MCPToolNotParallelSafe::CODE_WRITES_SHARED_ROW,
        'showConnections' => MCPToolNotParallelSafe::CODE_WRITES_CONVERSATION,
        'findContacts' => MCPToolNotParallelSafe::CODE_WRITES_CONVERSATION,
        'getContact' => MCPToolNotParallelSafe::CODE_WRITES_CONVERSATION,
        'listContactGroupMembers' => MCPToolNotParallelSafe::CODE_WRITES_CONVERSATION,
        'findFreeSlots' => MCPToolNotParallelSafe::CODE_WRITES_CONVERSATION,
        'listCalendarEvents' => MCPToolNotParallelSafe::CODE_WRITES_CONVERSATION,
        'listAgenda' => MCPToolNotParallelSafe::CODE_WRITES_CONVERSATION,
        'listCalendarInvitations' => MCPToolNotParallelSafe::CODE_WRITES_CONVERSATION,
    ];

    public function testEveryAuditedReadToolOptsOutWithItsCode(): void
    {
        $toolMethodsByToolName = $this->findToolMethodsOfThePackage();
        foreach (self::OPTED_OUT_READ_TOOLS as $toolName => $expectedCode) {
            $toolMethod = $toolMethodsByToolName[$toolName] ?? null;
            self::assertNotNull($toolMethod, $toolName);
            $optOutAttributes = $toolMethod->getAttributes(MCPToolNotParallelSafe::class);
            self::assertCount(1, $optOutAttributes, $toolName);
            self::assertSame($expectedCode, $optOutAttributes[0]->newInstance()->code, $toolName);
            self::assertNotSame('', $optOutAttributes[0]->newInstance()->reason, $toolName);
            self::assertFalse(MCPToolNotParallelSafe::isAdmittedByDefault($toolMethod->getDeclaringClass(), $toolMethod), $toolName);
        }
    }

    public function testEveryOptOutIsAudited(): void
    {
        foreach ($this->findToolMethodsOfThePackage() as $toolName => $toolMethod) {
            if ($toolMethod->getAttributes(MCPToolNotParallelSafe::class) === []) {
                continue;
            }
            self::assertArrayHasKey($toolName, self::OPTED_OUT_READ_TOOLS, $toolName . ' opts out: add it to the audit list');
        }
    }

    public function testNoToolDeclaresTheAdmissionBesideTheOptOut(): void
    {
        foreach ($this->findToolMethodsOfThePackage() as $toolName => $toolMethod) {
            $packageReflectionClass = new ReflectionClass($toolMethod->class);
            $declaresTheAdmission = $toolMethod->getAttributes(MCPToolParallelSafe::class) !== [] || $packageReflectionClass->getAttributes(MCPToolParallelSafe::class) !== [];
            self::assertFalse(
                $declaresTheAdmission && MCPToolNotParallelSafe::isDeclaredOn($packageReflectionClass, $toolMethod),
                $toolName . ' declares both #[MCPToolParallelSafe] and #[MCPToolNotParallelSafe]'
            );
        }
    }

    public function testTheCatalogBuildRefusesAToolWithBothDeclarations(): void
    {
        $packageWithBothDeclarations = new class {
            #[MCPTool, MCPToolParallelSafe('writes only its own row'), MCPToolNotParallelSafe(MCPToolNotParallelSafe::CODE_WRITES_CONVERSATION, 'writes a widget')]
            public function contradictoryTool(): void
            {
            }
        };
        $packageReflectionClass = new ReflectionClass($packageWithBothDeclarations);
        $this->expectException(\LogicException::class);
        $this->expectExceptionMessage('contradictoryTool declares both');
        MCPToolNotParallelSafe::throwWhenDeclaredBesideParallelSafe($packageReflectionClass, $packageReflectionClass->getMethod('contradictoryTool'));
    }

    public function testAnUnknownCodeIsRefused(): void
    {
        $this->expectException(\InvalidArgumentException::class);
        new MCPToolNotParallelSafe('X', 'no such code');
    }

    public function testAReadThatAttachesPicturesIsNotAdmittedByDefault(): void
    {
        foreach ($this->findToolMethodsOfThePackage() as $toolName => $toolMethod) {
            if (MCPToolNotParallelSafe::isAdmittedByDefault(new ReflectionClass($toolMethod->class), $toolMethod)) {
                self::assertSame([], $toolMethod->getAttributes(\DDD\Domain\AI\Entities\MCPPackages\MCPToolImageBudget::class), $toolName);
            }
        }
    }

    /** @return ReflectionMethod[] every #[MCPTool] method of the package's MCP packages, by tool name */
    protected function findToolMethodsOfThePackage(): array
    {
        $toolMethodsByToolName = [];
        $sourceDirectory = dirname(__DIR__, 3) . '/src/Presentation/Mcp';
        foreach (new RecursiveIteratorIterator(new RecursiveDirectoryIterator($sourceDirectory)) as $file) {
            if (!str_ends_with($file->getFilename(), 'MCPPackage.php')) {
                continue;
            }
            $className = 'DDD\\Presentation\\Mcp\\' . str_replace(['/', '.php'], ['\\', ''], substr($file->getPathname(), strlen($sourceDirectory) + 1));
            if (!class_exists($className)) {
                continue;
            }
            foreach ((new ReflectionClass($className))->getMethods(ReflectionMethod::IS_PUBLIC) as $reflectionMethod) {
                if ($reflectionMethod->getAttributes(MCPTool::class) !== []) {
                    $toolMethodsByToolName[$reflectionMethod->getName()] ??= $reflectionMethod;
                }
            }
        }
        return $toolMethodsByToolName;
    }
}
