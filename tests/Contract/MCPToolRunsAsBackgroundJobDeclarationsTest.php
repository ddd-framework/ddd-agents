<?php

declare(strict_types=1);

namespace DDD\Tests\Agents\Contract;

use DDD\Domain\AI\Entities\MCPPackages\MCPPackage;
use DDD\Domain\AI\Entities\MCPPackages\MCPPackageDocumentation;
use DDD\Domain\AI\Entities\MCPPackages\MCPTool;
use DDD\Domain\AI\Entities\MCPPackages\MCPToolExecutionTimeout;
use DDD\Domain\AI\Entities\MCPPackages\MCPToolRunsAsBackgroundJob;
use DDD\Domain\AI\Entities\MCPPackages\ToolDefinition;
use DDD\Domain\Base\Entities\LazyLoad\LazyLoadRepo;
use DDD\Infrastructure\Libs\Config;
use DDD\Presentation\Mcp\Client\Agents\AgentFilesMCPPackage;
use DDD\Presentation\Mcp\Client\Agents\AgentWebSearchMCPPackage;
use DDD\Tests\Agents\Fixtures\BackgroundJobs\BackgroundJobDeclarationBreachesFixture;
use DDD\Tests\Agents\Support\UnitTestCase;
use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;
use ReflectionClass;
use ReflectionMethod;

/**
 * Every #[MCPToolRunsAsBackgroundJob] of the package keeps the rules of the attribute that the code shows
 * ({@see MCPToolRunsAsBackgroundJob::findDeclarationViolations()}: effect READ, WRITE or DELETE, no meta tool, no owner
 * confirmation, no image budget), the package declares it exactly on its first tools with their limits, and the
 * declaration reaches the tool definition the dispatch reads. An application runs the same check over its own packages.
 */
class MCPToolRunsAsBackgroundJobDeclarationsTest extends UnitTestCase
{
    /** @var array<string, int> The package's tools that run as background jobs, with their limits */
    public const array DECLARED_TOOLS_WITH_LIMITS = [
        'AgentChronicleMCPPackage::writeDueChronicleNodes' => 1500,
        'AgentFilesMCPPackage::readDocument' => 300,
        'AgentFilesMCPPackage::readDocuments' => 300,
        'AgentWebSearchMCPPackage::extractInformationFromWebPagesWithFastLLM' => 180,
    ];

    public function testEveryDeclarationOfThePackageKeepsTheRules(): void
    {
        $violations = [];
        $declaredToolsWithLimits = [];
        foreach ($this->findPackageClasses() as $packageReflectionClass) {
            foreach ($packageReflectionClass->getMethods(ReflectionMethod::IS_PUBLIC) as $reflectionMethod) {
                if ($reflectionMethod->getAttributes(MCPTool::class) === [] || $reflectionMethod->getAttributes(MCPToolRunsAsBackgroundJob::class) === []) {
                    continue;
                }
                array_push($violations, ...MCPToolRunsAsBackgroundJob::findDeclarationViolations($packageReflectionClass, $reflectionMethod));
                $timeoutAttributes = $reflectionMethod->getAttributes(MCPToolExecutionTimeout::class);
                $declaredToolsWithLimits[$packageReflectionClass->getShortName() . '::' . $reflectionMethod->getName()] = $timeoutAttributes !== []
                    ? $timeoutAttributes[0]->newInstance()->seconds
                    : null;
                self::assertNotSame('', trim($reflectionMethod->getAttributes(MCPToolRunsAsBackgroundJob::class)[0]->newInstance()->reason), $reflectionMethod->getName() . ' names what it reads and writes');
            }
        }
        ksort($declaredToolsWithLimits);

        self::assertSame([], $violations);
        self::assertSame(self::DECLARED_TOOLS_WITH_LIMITS, $declaredToolsWithLimits, 'the first tools, each with its own limit');
    }

    public function testThePageImagesToolStaysInTheTurn(): void
    {
        $reflectionMethod = new ReflectionMethod(AgentFilesMCPPackage::class, 'viewDocumentPages');

        self::assertSame([], $reflectionMethod->getAttributes(MCPToolRunsAsBackgroundJob::class), 'a result with images needs the shared image store');
    }

    public function testTheCheckFindsEveryBreach(): void
    {
        $fixtureReflectionClass = new ReflectionClass(BackgroundJobDeclarationBreachesFixture::class);
        $violationsByMethod = [];
        foreach ($fixtureReflectionClass->getMethods(ReflectionMethod::IS_PUBLIC) as $reflectionMethod) {
            $violationsByMethod[$reflectionMethod->getName()] = MCPToolRunsAsBackgroundJob::findDeclarationViolations($fixtureReflectionClass, $reflectionMethod);
        }

        self::assertSame([
            'readsOnly' => [],
            'changesTheWorkspace' => ['BackgroundJobDeclarationBreachesFixture::changesTheWorkspace: the effect must be READ, WRITE or DELETE (declared: WORKSPACE)'],
            'namesNoEffect' => ['BackgroundJobDeclarationBreachesFixture::namesNoEffect: the effect must be READ, WRITE or DELETE (declared: none)'],
            'asksTheOwner' => ['BackgroundJobDeclarationBreachesFixture::asksTheOwner: a tool that asks for the owner\'s confirmation never runs as a background job'],
            'returnsImages' => ['BackgroundJobDeclarationBreachesFixture::returnsImages: a tool with images does not run as a background job yet'],
            'load_skills' => ['BackgroundJobDeclarationBreachesFixture::load_skills: a meta tool never runs as a background job'],
        ], $violationsByMethod);
    }

    public function testTheDeclarationReachesTheToolDefinition(): void
    {
        if (Config::getSetting('Base.LazyLoad.defaultRepoType') === null) {
            LazyLoadRepo::setDafaultRepoType(LazyLoadRepo::DB);
        }
        $flagsByToolName = [];
        foreach ([AgentFilesMCPPackage::class, AgentWebSearchMCPPackage::class] as $packageClass) {
            foreach (MCPPackageDocumentation::createFromClassName($packageClass)->functions as $mcpTool) {
                $flagsByToolName[$mcpTool->name] = ToolDefinition::fromMcpTool($mcpTool)->runsAsBackgroundJob;
            }
        }

        self::assertTrue($flagsByToolName['readDocument']);
        self::assertTrue($flagsByToolName['readDocuments']);
        self::assertTrue($flagsByToolName['extractInformationFromWebPagesWithFastLLM']);
        self::assertFalse($flagsByToolName['viewDocumentPages']);
        self::assertFalse($flagsByToolName['searchTheWeb']);
    }

    /** @return ReflectionClass[] Every concrete MCP package class of the package's src */
    protected function findPackageClasses(): array
    {
        $sourceDirectory = dirname(__DIR__, 2) . '/src';
        $packageClasses = [];
        foreach (new RecursiveIteratorIterator(new RecursiveDirectoryIterator($sourceDirectory)) as $file) {
            if (!$file->isFile() || !str_ends_with($file->getFilename(), 'MCPPackage.php')) {
                continue;
            }
            $className = 'DDD\\' . str_replace(['/', '.php'], ['\\', ''], substr($file->getPathname(), strlen($sourceDirectory) + 1));
            if (!class_exists($className)) {
                continue;
            }
            $reflectionClass = new ReflectionClass($className);
            if (!$reflectionClass->isAbstract() && $reflectionClass->isSubclassOf(MCPPackage::class)) {
                $packageClasses[] = $reflectionClass;
            }
        }
        self::assertNotEmpty($packageClasses, 'the package classes were found');
        return $packageClasses;
    }
}
