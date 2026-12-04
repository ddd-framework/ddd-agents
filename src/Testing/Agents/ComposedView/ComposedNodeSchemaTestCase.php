<?php

declare(strict_types=1);

namespace DDD\Testing\Agents\ComposedView;

use DDD\Domain\AI\Entities\Conversations\Widgets\Composed\ComposedViewNodeClasses;
use DDD\Domain\AI\Entities\Conversations\Widgets\Composed\ComposedViewNodeSchemaFilePaths;
use DDD\Domain\AI\Entities\Conversations\Widgets\Composed\ComposedViewNodeSchemaParts;
use DDD\Domain\AI\Entities\Conversations\Widgets\Composed\DataSources\ComposedViewDataSourceClasses;
use DDD\Domain\AI\Entities\Conversations\Widgets\Composed\EntityReferences\EntityReferenceResolverClasses;
use DDD\Domain\AI\Entities\Conversations\Widgets\ConversationWidgetClasses;
use DDD\Domain\AI\Entities\Discovery\AgentSourceRoot;
use DDD\Domain\AI\Entities\Discovery\AgentSourceRoots;
use DDD\Domain\AI\Services\Conversations\Discovery\AgentSourceRootsService;
use DDD\Infrastructure\Modules\DDDModule;
use DDD\Infrastructure\Services\DDDService;
use DDD\Modules\Agents\AgentsModule;
use PHPUnit\Framework\TestCase;
use ReflectionClass;
use ReflectionProperty;

/**
 * Pins the `ComposedView` node schema file a DDD package ships against the package's classes, and rewrites it on
 * request. Every package whose classes declare node types, widgets, data sources or entity types runs one subclass that
 * names its module:
 *
 *   class ComposedNodeSchemaTest extends \DDD\Testing\Agents\ComposedView\ComposedNodeSchemaTestCase
 *   {
 *       protected function getModuleClass(): string { return \DDD\Modules\CloudDrive\CloudDriveModule::class; }
 *   }
 *
 * The file: for this package (`AgentsModule`) the module's schema
 * ({@see ComposedViewNodeSchemaFilePaths::MODULE_SCHEMA_FILE_RELATIVE_PATH}), for a sister package its part
 * ({@see ComposedViewNodeSchemaFilePaths::PACKAGE_SCHEMA_PART_FILE_RELATIVE_PATH}, {@see ComposedViewNodeSchemaParts::buildPackageSchemaPart()}),
 * both below the package's root. With the environment variable {@see REGENERATE_ENVIRONMENT_VARIABLE} set the test
 * writes the file and is reported as skipped; otherwise it fails on any difference and names the way to rewrite it.
 * In a host, `app:agent:export-composed-view-node-schema` compares the same files and never writes them.
 *
 * The registries read the source roots of the running kernel. A package suite whose kernel does not register the
 * package as a module of the framework namespace names its roots in {@see findSourceRoots()} (usually
 * {@see buildPackageSourceRoots()}); the test then uses them, rebuilds the registries and restores both afterwards.
 */
abstract class ComposedNodeSchemaTestCase extends TestCase
{
    /** Set to rewrite the package's schema file instead of comparing */
    public const string REGENERATE_ENVIRONMENT_VARIABLE = 'REGENERATE_COMPOSED_NODE_SCHEMA';

    /** @var array<class-string, string[]> The registries of the schema and their caches, emptied when the roots change */
    public const array REGISTRY_CACHE_PROPERTIES = [
        ConversationWidgetClasses::class => ['widgetClassesByWidgetType', 'formSubmitWidgetClassesByWidgetType'],
        ComposedViewNodeClasses::class => ['nodeClassesByNodeType', 'nodeClassesByLegacyNodeType'],
        ComposedViewDataSourceClasses::class => ['dataSourceClassesByName'],
        EntityReferenceResolverClasses::class => ['resolverClassesByEntityType'],
    ];

    /** Whether this test replaced the source roots (restored in {@see tearDown()}) */
    protected bool $sourceRootsReplaced = false;

    /**
     * @return class-string<DDDModule> The module of the package whose file this test pins
     */
    abstract protected function getModuleClass(): string;

    /**
     * @return AgentSourceRoots|null The source roots the registries read; null = the roots of the running kernel
     */
    protected function findSourceRoots(): ?AgentSourceRoots
    {
        return null;
    }

    /**
     * The roots of a package suite without a kernel module list: the package's own source directory and this package's,
     * both in the framework namespace.
     *
     * @return AgentSourceRoots
     */
    protected function buildPackageSourceRoots(): AgentSourceRoots
    {
        $moduleClass = $this->getModuleClass();
        $agentSourceRoots = AgentSourceRoots::newInstance();
        $agentSourceRoots->addSourceRootOnce(AgentSourceRoot::forDirectory(DDDService::FRAMEWORK_ROOT_NAMESPACE, $moduleClass::getSourcePath(), false));
        $agentSourceRoots->addSourceRootOnce(AgentSourceRoot::forDirectory(DDDService::FRAMEWORK_ROOT_NAMESPACE, AgentsModule::getSourcePath(), false));
        return $agentSourceRoots;
    }

    /**
     * @return string The absolute path of the file the package ships
     */
    protected function getSchemaFilePath(): string
    {
        $moduleClass = $this->getModuleClass();
        return $moduleClass === AgentsModule::class
            ? ComposedViewNodeSchemaFilePaths::findPackageRootDirectory($moduleClass) . '/' . ComposedViewNodeSchemaFilePaths::MODULE_SCHEMA_FILE_RELATIVE_PATH
            : ComposedViewNodeSchemaFilePaths::findPackageSchemaPartFilePath($moduleClass);
    }

    /**
     * @return string The file's content built from the registered classes
     */
    protected function buildSchemaJson(): string
    {
        $moduleClass = $this->getModuleClass();
        return $moduleClass === AgentsModule::class
            ? ComposedViewNodeSchemaParts::buildModuleSchemaJson()
            : ComposedViewNodeSchemaParts::buildPackageSchemaPartJson($moduleClass);
    }

    protected function setUp(): void
    {
        parent::setUp();
        $agentSourceRoots = $this->findSourceRoots();
        if ($agentSourceRoots !== null) {
            $this->getAgentSourceRootsService()->replaceSourceRoots($agentSourceRoots);
            $this->sourceRootsReplaced = true;
            $this->resetRegistries();
        }
    }

    protected function tearDown(): void
    {
        if ($this->sourceRootsReplaced) {
            $this->getAgentSourceRootsService()->replaceSourceRoots(null);
            $this->sourceRootsReplaced = false;
            $this->resetRegistries();
        }
        parent::tearDown();
    }

    public function testTheCommittedSchemaFileIsTheExport(): void
    {
        $schemaFilePath = $this->getSchemaFilePath();
        $schemaJson = $this->buildSchemaJson();
        if ($this->isRegenerationRequested()) {
            $schemaDirectory = dirname($schemaFilePath);
            if (!is_dir($schemaDirectory)) {
                mkdir($schemaDirectory, 0775, true);
            }
            file_put_contents($schemaFilePath, $schemaJson);
            self::markTestSkipped('The composed-node schema file was written: ' . $schemaFilePath);
        }
        $rewriteHint = sprintf('Rewrite it with %s=1 and this test (--filter %s).', static::REGENERATE_ENVIRONMENT_VARIABLE, (new ReflectionClass($this))->getShortName());
        self::assertFileExists($schemaFilePath, 'The package ships no composed-node schema file yet. ' . $rewriteHint);
        self::assertSame($schemaJson, file_get_contents($schemaFilePath), 'The composed-node schema file differs from the package\'s classes. ' . $rewriteHint);
    }

    protected function isRegenerationRequested(): bool
    {
        $regenerationRequest = getenv(static::REGENERATE_ENVIRONMENT_VARIABLE);
        return $regenerationRequest !== false && $regenerationRequest !== '' && $regenerationRequest !== '0';
    }

    /** Empties the caches of the schema's registries, so the next read builds them over the current roots. */
    protected function resetRegistries(): void
    {
        foreach (static::REGISTRY_CACHE_PROPERTIES as $registryClass => $cachePropertyNames) {
            foreach ($cachePropertyNames as $cachePropertyName) {
                (new ReflectionProperty($registryClass, $cachePropertyName))->setValue(null, null);
            }
        }
    }

    protected function getAgentSourceRootsService(): AgentSourceRootsService
    {
        /** @var AgentSourceRootsService $agentSourceRootsService */
        $agentSourceRootsService = DDDService::instance()->getService(AgentSourceRootsService::class);
        return $agentSourceRootsService;
    }
}
