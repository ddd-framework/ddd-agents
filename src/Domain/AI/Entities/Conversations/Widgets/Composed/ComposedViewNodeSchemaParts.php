<?php

declare(strict_types=1);

namespace DDD\Domain\AI\Entities\Conversations\Widgets\Composed;

use DDD\DDDBundle;
use DDD\Domain\AI\Entities\Conversations\Widgets\Composed\DataSources\ComposedViewDataSourceClasses;
use DDD\Domain\AI\Entities\Conversations\Widgets\Composed\EntityReferences\EntityReferenceResolverClasses;
use DDD\Domain\AI\Entities\Conversations\Widgets\ConversationWidgetClasses;
use DDD\Infrastructure\Modules\DDDModule;
use DDD\Infrastructure\Modules\DDDModules;
use DDD\Infrastructure\Services\DDDService;
use DDD\Modules\Agents\AgentsModule;
use InvalidArgumentException;
use stdClass;

/**
 * The committed files of the `ComposedView` node schema, built from the registered classes
 * ({@see ComposedViewNodeSchema::build()}) and split by the package that declares each type:
 *
 * - the module's schema: the whole schema with only the node types, widgets, data sources and entity types this
 *   package declares (the file this package's frontend ships, {@see buildModuleSchema()});
 * - a package's part: only the types another DDD package (a sister package such as the cloud drive) declares, in the
 *   form of the application's part. The package commits it below its root
 *   ({@see ComposedViewNodeSchemaFilePaths::PACKAGE_SCHEMA_PART_FILE_RELATIVE_PATH}) and registers it in the frontend
 *   ({@see buildPackageSchemaPart()});
 * - the application's part: only the types the application's classes declare. The frontend adds it to the module's
 *   schema and the packages' parts at start ({@see buildApplicationSchemaPart()}).
 *
 * Which package declares a type: the class that declares it first — the most distant parent below the framework
 * namespace ({@see DDDService::FRAMEWORK_ROOT_NAMESPACE}) that carries the same type name; an application subclass that
 * overrides a package class keeps the package's type — lies below a namespace prefix an installed module owns
 * ({@see DDDModule::getOwnedNamespaces()}; the longest matching prefix wins). A type no class below the framework
 * namespace declares is the application's. The rule for a class below the framework namespace that no module owns:
 * {@see OWNER_OF_UNOWNED_FRAMEWORK_TYPES}.
 *
 * A package widget an application's class replaces
 * ({@see \DDD\Domain\AI\Entities\Conversations\Widgets\ConversationWidget::REPLACES_PACKAGE_WIDGET}) stays in the schema
 * of its package as the package declares it; the application's part names it in `replacedPackageWidgets` and carries
 * the application's own entry. Reads nothing but the class registries and the installed modules.
 */
class ComposedViewNodeSchemaParts
{
    /** @var string The note the application's part carries in place of the schema's `generatedBy` */
    public const string APPLICATION_SCHEMA_PART_GENERATED_BY = 'The application\'s part of the ComposedView node schema (its node types, widgets, data sources and entity types), written by app:agent:export-composed-view-node-schema from the application\'s classes — never edit by hand';

    /** @var string The note a package's part carries in place of the schema's `generatedBy` */
    public const string PACKAGE_SCHEMA_PART_GENERATED_BY = 'A package\'s part of the ComposedView node schema (the node types, widgets, data sources and entity types its classes declare), written by the package\'s composed-node-schema test with REGENERATE_COMPOSED_NODE_SCHEMA=1 — never edit by hand';

    /**
     * @var class-string<DDDModule> THE RULE FOR UNOWNED FRAMEWORK CLASSES: a type declared by a class below the
     *     framework namespace that no installed module owns (no module names a prefix it lies below — Core's base
     *     types, or a module that declares no owned namespaces) belongs to this package, the owner of the schema's base
     *     types. It lands in the module's schema, never in a package's part or the application's part.
     */
    public const string OWNER_OF_UNOWNED_FRAMEWORK_TYPES = AgentsModule::class;

    /** @var string[] The sections of a part that hold types */
    public const array TYPE_SECTIONS = ['nodeTypes', 'embeddableWidgets', 'widgetTypes', 'dataSources', 'entityTypes'];

    /**
     * The module's schema: the full schema, restricted to the types this package declares
     * ({@see OWNER_OF_UNOWNED_FRAMEWORK_TYPES} included).
     *
     * @return array<string, mixed>
     */
    public static function buildModuleSchema(): array
    {
        $moduleClasses = static::findModuleClasses();
        $schema = ComposedViewNodeSchema::build();
        return array_replace($schema, static::buildTypeSections($schema, AgentsModule::class, $moduleClasses));
    }

    /**
     * The part of a sister package: the types the classes of `$moduleClass` declare, in the form of the application's
     * part. `$moduleClass` counts as installed even when the module list of the running kernel lacks it (a package
     * suite that registers no module of its own).
     *
     * @param class-string<DDDModule> $moduleClass
     * @return array<string, mixed>
     * @throws InvalidArgumentException for this package's module, whose types are the module's schema
     */
    public static function buildPackageSchemaPart(string $moduleClass): array
    {
        if ($moduleClass === AgentsModule::class) {
            throw new InvalidArgumentException(AgentsModule::class . ' ships the whole module schema (buildModuleSchema()), not a part.');
        }
        $moduleClasses = array_values(array_unique([...static::findModuleClasses(), $moduleClass]));
        $schema = ComposedViewNodeSchema::build();
        return [
            'version' => $schema['version'],
            'generatedBy' => self::PACKAGE_SCHEMA_PART_GENERATED_BY,
            ...static::buildTypeSections($schema, $moduleClass, $moduleClasses),
        ];
    }

    /**
     * The application's part: the types the application's classes declare.
     *
     * @return array<string, mixed>
     */
    public static function buildApplicationSchemaPart(): array
    {
        $schema = ComposedViewNodeSchema::build();
        $applicationSchemaPart = [
            'version' => $schema['version'],
            'generatedBy' => self::APPLICATION_SCHEMA_PART_GENERATED_BY,
            ...static::buildTypeSections($schema, null, static::findModuleClasses()),
        ];
        $replacedPackageWidgetTypes = array_map('strval', array_keys(ConversationWidgetClasses::getReplacedPackageWidgetClassesByWidgetType()));
        if ($replacedPackageWidgetTypes !== []) {
            // the frontend drops the package's embeddable entry of these; the application's own entry stands above
            $applicationSchemaPart['replacedPackageWidgets'] = $replacedPackageWidgetTypes;
        }
        return $applicationSchemaPart;
    }

    /** @return string the module's schema as the committed file holds it */
    public static function buildModuleSchemaJson(): string
    {
        return static::encodeSchemaJson(static::buildModuleSchema());
    }

    /**
     * @param class-string<DDDModule> $moduleClass
     * @return string the part of a sister package as its committed file holds it
     */
    public static function buildPackageSchemaPartJson(string $moduleClass): string
    {
        return static::encodeSchemaJson(static::buildPackageSchemaPart($moduleClass));
    }

    /** @return string the application's part as the committed file holds it */
    public static function buildApplicationSchemaPartJson(): string
    {
        return static::encodeSchemaJson(static::buildApplicationSchemaPart());
    }

    /**
     * Whether a part (a package's or the application's) declares at least one type.
     *
     * @param array<string, mixed> $schemaPart
     * @return bool
     */
    public static function declaresTypes(array $schemaPart): bool
    {
        foreach (self::TYPE_SECTIONS as $typeSection) {
            if ((array)($schemaPart[$typeSection] ?? []) !== []) {
                return true;
            }
        }
        return false;
    }

    /**
     * The installed DDD modules ({@see DDDModules::getModuleClasses()}: the container parameter `ddd.modules`, else
     * Composer's list), and always this package's module, whose classes run this code.
     *
     * @return array<int, class-string<DDDModule>>
     */
    public static function findModuleClasses(): array
    {
        $moduleClasses = [];
        foreach (DDDModules::getModuleClasses(DDDBundle::getContainer(), DDDService::instance()->getRootDir()) as $moduleClass) {
            if (is_string($moduleClass) && is_subclass_of($moduleClass, DDDModule::class)) {
                $moduleClasses[] = $moduleClass;
            }
        }
        $moduleClasses[] = AgentsModule::class;
        return array_values(array_unique($moduleClasses));
    }

    /**
     * The module that owns `$className`: of the installed modules, the one with the longest owned namespace prefix
     * the class lies below; null when no module owns it.
     *
     * @param string $className
     * @param array<int, class-string<DDDModule>> $moduleClasses
     * @return class-string<DDDModule>|null
     */
    public static function findOwningModuleClass(string $className, array $moduleClasses): ?string
    {
        $owningModuleClass = null;
        $longestPrefixLength = 0;
        foreach ($moduleClasses as $moduleClass) {
            foreach ($moduleClass::getOwnedNamespaces() as $ownedNamespace) {
                if (strlen($ownedNamespace) > $longestPrefixLength && str_starts_with($className, $ownedNamespace)) {
                    $owningModuleClass = $moduleClass;
                    $longestPrefixLength = strlen($ownedNamespace);
                }
            }
        }
        return $owningModuleClass;
    }

    /**
     * The class that declares the type of `$className` first: of the class and its parents, the most distant one below
     * the framework namespace that carries the same value in `$typeConstantName`; null when none does (the
     * application declares the type).
     *
     * @param class-string $className
     * @param string $typeConstantName
     * @return class-string|null
     */
    public static function findDeclaringFrameworkClass(string $className, string $typeConstantName): ?string
    {
        $typeName = constant($className . '::' . $typeConstantName);
        $declaringFrameworkClass = null;
        for ($declaringClassName = $className; $declaringClassName !== false; $declaringClassName = get_parent_class($declaringClassName)) {
            if (
                str_starts_with($declaringClassName, DDDService::FRAMEWORK_ROOT_NAMESPACE . '\\')
                && defined($declaringClassName . '::' . $typeConstantName)
                && constant($declaringClassName . '::' . $typeConstantName) === $typeName
            ) {
                $declaringFrameworkClass = $declaringClassName;
            }
        }
        return $declaringFrameworkClass;
    }

    /**
     * The package that declares the type of `$className`: the module owning its first declaring class
     * ({@see findDeclaringFrameworkClass()}), {@see OWNER_OF_UNOWNED_FRAMEWORK_TYPES} when no module owns that class,
     * null when the application declares the type.
     *
     * @param class-string $className
     * @param string $typeConstantName
     * @param array<int, class-string<DDDModule>> $moduleClasses
     * @return class-string<DDDModule>|null
     */
    public static function findDeclaringModuleClass(string $className, string $typeConstantName, array $moduleClasses): ?string
    {
        $declaringFrameworkClass = static::findDeclaringFrameworkClass($className, $typeConstantName);
        if ($declaringFrameworkClass === null) {
            return null;
        }
        return static::findOwningModuleClass($declaringFrameworkClass, $moduleClasses) ?? self::OWNER_OF_UNOWNED_FRAMEWORK_TYPES;
    }

    /**
     * Whether a package declares the type of `$className` (any class below the framework namespace), not the
     * application.
     *
     * @param class-string $className
     * @param string $typeConstantName
     * @return bool
     */
    public static function isTypeDeclaredByModule(string $className, string $typeConstantName): bool
    {
        return static::findDeclaringFrameworkClass($className, $typeConstantName) !== null;
    }

    /**
     * The entries (keyed by type) whose registered class `$declaringModuleClass` declares (null = the application); a
     * type without a registered class is the application's.
     *
     * @param array<string, mixed> $entriesByType
     * @param array<string, class-string> $classesByType
     * @param string $typeConstantName
     * @param class-string<DDDModule>|null $declaringModuleClass
     * @param array<int, class-string<DDDModule>> $moduleClasses
     * @return array<string, mixed>
     */
    public static function filterEntriesByDeclaringSide(array $entriesByType, array $classesByType, string $typeConstantName, ?string $declaringModuleClass, array $moduleClasses): array
    {
        $keptEntriesByType = [];
        foreach ($entriesByType as $typeName => $entry) {
            if (static::findDeclaringModuleClassOfType((string)$typeName, $classesByType, $typeConstantName, $moduleClasses) === $declaringModuleClass) {
                $keptEntriesByType[$typeName] = $entry;
            }
        }
        return $keptEntriesByType;
    }

    /**
     * The type names whose registered class `$declaringModuleClass` declares (null = the application).
     *
     * @param string[] $typeNames
     * @param array<string, class-string> $classesByType
     * @param string $typeConstantName
     * @param class-string<DDDModule>|null $declaringModuleClass
     * @param array<int, class-string<DDDModule>> $moduleClasses
     * @return string[]
     */
    public static function filterTypesByDeclaringSide(array $typeNames, array $classesByType, string $typeConstantName, ?string $declaringModuleClass, array $moduleClasses): array
    {
        $keptTypeNames = [];
        foreach ($typeNames as $typeName) {
            if (static::findDeclaringModuleClassOfType($typeName, $classesByType, $typeConstantName, $moduleClasses) === $declaringModuleClass) {
                $keptTypeNames[] = $typeName;
            }
        }
        return $keptTypeNames;
    }

    /**
     * The five type sections of `$schema` restricted to the types `$declaringModuleClass` declares (null = the
     * application). A package widget an application replaced counts with its package's class.
     *
     * @param array<string, mixed> $schema
     * @param class-string<DDDModule>|null $declaringModuleClass
     * @param array<int, class-string<DDDModule>> $moduleClasses
     * @return array<string, mixed>
     */
    protected static function buildTypeSections(array $schema, ?string $declaringModuleClass, array $moduleClasses): array
    {
        $widgetClassesByWidgetType = $declaringModuleClass === null
            ? ConversationWidgetClasses::getWidgetClassesByWidgetType()
            // a package widget an application replaced stays its package's as the package declares it
            : array_replace(ConversationWidgetClasses::getWidgetClassesByWidgetType(), ConversationWidgetClasses::getReplacedPackageWidgetClassesByWidgetType());
        $embeddableWidgetEntries = $declaringModuleClass === null
            ? (array)$schema['embeddableWidgets']
            : ComposedViewNodeSchema::buildEmbeddableWidgetEntries($widgetClassesByWidgetType);
        return [
            'nodeTypes' => static::buildSchemaObject(static::filterEntriesByDeclaringSide((array)$schema['nodeTypes'], ComposedViewNodeClasses::getNodeClassesByNodeType(), 'NODE_TYPE', $declaringModuleClass, $moduleClasses)),
            'embeddableWidgets' => static::buildSchemaObject(static::filterEntriesByDeclaringSide($embeddableWidgetEntries, $widgetClassesByWidgetType, 'WIDGET_TYPE', $declaringModuleClass, $moduleClasses)),
            'widgetTypes' => static::filterTypesByDeclaringSide($schema['widgetTypes'], $widgetClassesByWidgetType, 'WIDGET_TYPE', $declaringModuleClass, $moduleClasses),
            'dataSources' => static::buildSchemaObject(static::filterEntriesByDeclaringSide((array)$schema['dataSources'], ComposedViewDataSourceClasses::getDataSourceClassesByName(), 'NAME', $declaringModuleClass, $moduleClasses)),
            'entityTypes' => static::filterTypesByDeclaringSide($schema['entityTypes'], EntityReferenceResolverClasses::getResolverClassesByEntityType(), 'ENTITY_TYPE', $declaringModuleClass, $moduleClasses),
        ];
    }

    /**
     * @param string $typeName
     * @param array<string, class-string> $classesByType
     * @param string $typeConstantName
     * @param array<int, class-string<DDDModule>> $moduleClasses
     * @return class-string<DDDModule>|null the declaring package of the type; null = the application's (also a type
     *     without a registered class)
     */
    protected static function findDeclaringModuleClassOfType(string $typeName, array $classesByType, string $typeConstantName, array $moduleClasses): ?string
    {
        return isset($classesByType[$typeName])
            ? static::findDeclaringModuleClass($classesByType[$typeName], $typeConstantName, $moduleClasses)
            : null;
    }

    /**
     * An empty map as a JSON object, as the schema writes it.
     *
     * @param array<string, mixed> $entriesByType
     * @return array<string, mixed>|stdClass
     */
    protected static function buildSchemaObject(array $entriesByType): array|stdClass
    {
        return $entriesByType !== [] ? $entriesByType : new stdClass();
    }

    /**
     * The schema as the committed files hold it: pretty JSON, unescaped slashes and unicode, one trailing newline
     * ({@see ComposedViewNodeSchema::buildJson()}).
     *
     * @param array<string, mixed> $schema
     * @return string
     */
    protected static function encodeSchemaJson(array $schema): string
    {
        return json_encode($schema, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR) . "\n";
    }
}
