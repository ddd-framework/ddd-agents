<?php

declare(strict_types=1);

namespace DDD\Tests\Agents\Domain\AI\Entities\Conversations\Widgets\Composed;

use DDD\Domain\AI\Entities\Conversations\Widgets\Composed\ComposedViewNodeClasses;
use DDD\Domain\AI\Entities\Conversations\Widgets\Composed\ComposedViewNodeSchema;
use DDD\Domain\AI\Entities\Conversations\Widgets\Composed\ComposedViewNodeSchemaParts;
use DDD\Modules\Agents\AgentsModule;
use DDD\Tests\Agents\Fixtures\ComposedViewSchema\ComposedViewNodeSchemaPartsWithSisterModule;
use DDD\Tests\Agents\Fixtures\ComposedViewSchema\ComposedViewSchemaSisterModule;
use DDD\Tests\Agents\Fixtures\Discovery\ModuleB\Domain\Demo\Entities\AI\Conversations\Widgets\DemoExtraConversationWidget;
use DDD\Tests\Agents\Support\UnitTestCase;
use InvalidArgumentException;

/**
 * The split of the node schema by the declaring package: without an application or a sister package every registered
 * type is this package's, so the module's schema is the whole schema and the application's part carries no type; a
 * type without a registered class is the application's. A type of a class below the namespace a sister module owns is
 * that package's (the longest owned prefix wins) and lands in its part, not in the module's schema; a class below the
 * framework namespace that no module owns is this package's (the rule for unowned framework classes).
 */
class ComposedViewNodeSchemaPartsTest extends UnitTestCase
{
    public function testWithoutAnApplicationTheModulesSchemaIsTheWholeSchema(): void
    {
        self::assertSame(ComposedViewNodeSchema::buildJson(), ComposedViewNodeSchemaParts::buildModuleSchemaJson());
    }

    public function testWithoutAnApplicationItsPartCarriesNoType(): void
    {
        $applicationSchemaPart = json_decode(ComposedViewNodeSchemaParts::buildApplicationSchemaPartJson(), true, 512, JSON_THROW_ON_ERROR);

        self::assertSame(['version', 'generatedBy', 'nodeTypes', 'embeddableWidgets', 'widgetTypes', 'dataSources', 'entityTypes'], array_keys($applicationSchemaPart));
        self::assertSame(ComposedViewNodeSchema::SCHEMA_VERSION, $applicationSchemaPart['version']);
        self::assertSame(ComposedViewNodeSchemaParts::APPLICATION_SCHEMA_PART_GENERATED_BY, $applicationSchemaPart['generatedBy']);
        self::assertSame([], $applicationSchemaPart['nodeTypes']);
        self::assertSame([], $applicationSchemaPart['widgetTypes']);
        self::assertFalse(ComposedViewNodeSchemaParts::declaresTypes($applicationSchemaPart));
        self::assertStringContainsString('"nodeTypes": {}', ComposedViewNodeSchemaParts::buildApplicationSchemaPartJson(), 'an empty map stays a JSON object');
    }

    public function testATypeIsSplitByItsRegisteredClass(): void
    {
        $nodeClassesByNodeType = ComposedViewNodeClasses::getNodeClassesByNodeType();
        $moduleNodeType = (string)array_key_first($nodeClassesByNodeType);
        $entriesByType = [$moduleNodeType => ['summary' => 'module'], 'UnregisteredNode' => ['summary' => 'application']];
        $moduleClasses = ComposedViewNodeSchemaParts::findModuleClasses();

        self::assertTrue(ComposedViewNodeSchemaParts::isTypeDeclaredByModule($nodeClassesByNodeType[$moduleNodeType], 'NODE_TYPE'));
        self::assertSame(AgentsModule::class, ComposedViewNodeSchemaParts::findDeclaringModuleClass($nodeClassesByNodeType[$moduleNodeType], 'NODE_TYPE', $moduleClasses));
        self::assertSame([$moduleNodeType => ['summary' => 'module']], ComposedViewNodeSchemaParts::filterEntriesByDeclaringSide($entriesByType, $nodeClassesByNodeType, 'NODE_TYPE', AgentsModule::class, $moduleClasses));
        self::assertSame(['UnregisteredNode' => ['summary' => 'application']], ComposedViewNodeSchemaParts::filterEntriesByDeclaringSide($entriesByType, $nodeClassesByNodeType, 'NODE_TYPE', null, $moduleClasses));
        self::assertSame(['UnregisteredNode'], ComposedViewNodeSchemaParts::filterTypesByDeclaringSide([$moduleNodeType, 'UnregisteredNode'], $nodeClassesByNodeType, 'NODE_TYPE', null, $moduleClasses));
    }

    public function testTheInstalledModulesAlwaysIncludeThisPackagesModule(): void
    {
        self::assertContains(AgentsModule::class, ComposedViewNodeSchemaParts::findModuleClasses());
    }

    public function testATypeOfAModuleWithItsOwnNamespaceIsThatPackagesType(): void
    {
        $moduleClasses = [AgentsModule::class, ComposedViewSchemaSisterModule::class];
        $classesByType = ['DemoExtra' => DemoExtraConversationWidget::class];

        self::assertSame(ComposedViewSchemaSisterModule::class, ComposedViewNodeSchemaParts::findOwningModuleClass(DemoExtraConversationWidget::class, $moduleClasses));
        self::assertSame(ComposedViewSchemaSisterModule::class, ComposedViewNodeSchemaParts::findDeclaringModuleClass(DemoExtraConversationWidget::class, 'WIDGET_TYPE', $moduleClasses));
        self::assertSame(['DemoExtra'], ComposedViewNodeSchemaParts::filterTypesByDeclaringSide(['DemoExtra'], $classesByType, 'WIDGET_TYPE', ComposedViewSchemaSisterModule::class, $moduleClasses));
        self::assertSame([], ComposedViewNodeSchemaParts::filterTypesByDeclaringSide(['DemoExtra'], $classesByType, 'WIDGET_TYPE', AgentsModule::class, $moduleClasses));
        self::assertSame([], ComposedViewNodeSchemaParts::filterTypesByDeclaringSide(['DemoExtra'], $classesByType, 'WIDGET_TYPE', null, $moduleClasses), 'a package\'s type is never the application\'s');
    }

    public function testAFrameworkClassNoModuleOwnsIsThisPackagesType(): void
    {
        self::assertSame(AgentsModule::class, ComposedViewNodeSchemaParts::OWNER_OF_UNOWNED_FRAMEWORK_TYPES);
        // the discovery fixture lies below the framework namespace, but no installed module owns it
        self::assertNull(ComposedViewNodeSchemaParts::findOwningModuleClass(DemoExtraConversationWidget::class, ComposedViewNodeSchemaParts::findModuleClasses()));
        self::assertSame(AgentsModule::class, ComposedViewNodeSchemaParts::findDeclaringModuleClass(DemoExtraConversationWidget::class, 'WIDGET_TYPE', ComposedViewNodeSchemaParts::findModuleClasses()));
        self::assertSame(AgentsModule::class, ComposedViewNodeSchemaParts::findDeclaringModuleClass(DemoExtraConversationWidget::class, 'WIDGET_TYPE', []), 'also when no module is known');
        self::assertSame(
            ['DemoExtra'],
            ComposedViewNodeSchemaParts::filterTypesByDeclaringSide(['DemoExtra'], ['DemoExtra' => DemoExtraConversationWidget::class], 'WIDGET_TYPE', AgentsModule::class, [AgentsModule::class])
        );
    }

    public function testTheLongestOwnedPrefixWins(): void
    {
        $moduleClasses = [AgentsModule::class, ComposedViewSchemaSisterModule::class];
        $nodeClassesByNodeType = ComposedViewNodeClasses::getNodeClassesByNodeType();

        self::assertSame(ComposedViewSchemaSisterModule::class, ComposedViewNodeSchemaParts::findOwningModuleClass($nodeClassesByNodeType['Stack'], $moduleClasses));
        self::assertSame(AgentsModule::class, ComposedViewNodeSchemaParts::findOwningModuleClass($nodeClassesByNodeType['Text'], $moduleClasses));
    }

    public function testASisterPackagesPartCarriesOnlyItsTypesAndTheModulesSchemaNoLongerDoes(): void
    {
        $layoutNodeTypes = $this->findLayoutNodeTypes();
        self::assertContains('Stack', $layoutNodeTypes);

        $packageSchemaPart = ComposedViewNodeSchemaPartsWithSisterModule::buildPackageSchemaPart(ComposedViewSchemaSisterModule::class);
        self::assertSame(['version', 'generatedBy', ...ComposedViewNodeSchemaParts::TYPE_SECTIONS], array_keys($packageSchemaPart));
        self::assertSame(ComposedViewNodeSchemaParts::PACKAGE_SCHEMA_PART_GENERATED_BY, $packageSchemaPart['generatedBy']);
        self::assertSame($layoutNodeTypes, array_keys((array)$packageSchemaPart['nodeTypes']));
        self::assertSame([], $packageSchemaPart['widgetTypes']);
        self::assertTrue(ComposedViewNodeSchemaParts::declaresTypes($packageSchemaPart));

        $moduleSchema = ComposedViewNodeSchemaPartsWithSisterModule::buildModuleSchema();
        $wholeSchema = ComposedViewNodeSchema::build();
        self::assertSame([], array_values(array_intersect($layoutNodeTypes, array_keys((array)$moduleSchema['nodeTypes']))));
        self::assertEqualsCanonicalizing(array_keys((array)$wholeSchema['nodeTypes']), [...array_keys((array)$moduleSchema['nodeTypes']), ...$layoutNodeTypes]);
        self::assertSame($wholeSchema['widgetTypes'], $moduleSchema['widgetTypes']);
    }

    public function testThePackageCountsAsInstalledForItsOwnPart(): void
    {
        self::assertSame(
            ComposedViewNodeSchemaPartsWithSisterModule::buildPackageSchemaPartJson(ComposedViewSchemaSisterModule::class),
            ComposedViewNodeSchemaParts::buildPackageSchemaPartJson(ComposedViewSchemaSisterModule::class)
        );
    }

    public function testThisPackageShipsTheModulesSchemaNotAPart(): void
    {
        $this->expectException(InvalidArgumentException::class);
        ComposedViewNodeSchemaParts::buildPackageSchemaPart(AgentsModule::class);
    }

    /** @return string[] the registered node types below the layout folder, in registry order */
    protected function findLayoutNodeTypes(): array
    {
        $layoutNodeTypes = [];
        foreach (ComposedViewNodeClasses::getNodeClassesByNodeType() as $nodeType => $nodeClass) {
            if (str_starts_with($nodeClass, ComposedViewSchemaSisterModule::OWNED_NAMESPACES[1])) {
                $layoutNodeTypes[] = (string)$nodeType;
            }
        }
        return $layoutNodeTypes;
    }
}
