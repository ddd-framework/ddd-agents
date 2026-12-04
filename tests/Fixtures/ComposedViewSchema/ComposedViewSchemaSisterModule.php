<?php

declare(strict_types=1);

namespace DDD\Tests\Agents\Fixtures\ComposedViewSchema;

use DDD\Infrastructure\Modules\DDDModule;

/**
 * A sister package of the schema tests: a module with namespaces of its own. It owns the widgets of the discovery
 * fixture `ModuleB` (a namespace no installed module owns) and — a prefix longer than this package's — the layout node
 * types of the kit, so a test sees real registered types move from the module's schema into the sister's part. Its
 * package root is the parent of {@see $sourcePath}, which a test points at a temporary directory.
 */
class ComposedViewSchemaSisterModule extends DDDModule
{
    /** @var string[] */
    public const array OWNED_NAMESPACES = [
        'DDD\\Tests\\Agents\\Fixtures\\Discovery\\ModuleB\\',
        'DDD\\Domain\\AI\\Entities\\Conversations\\Widgets\\Composed\\Nodes\\Layout\\',
    ];

    /** @var string The module's source directory; its parent is the package root */
    public static string $sourcePath = __DIR__;

    public static function getSourcePath(): string
    {
        return static::$sourcePath;
    }

    /** @return string[] */
    public static function getOwnedNamespaces(): array
    {
        return self::OWNED_NAMESPACES;
    }
}
