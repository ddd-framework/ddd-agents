<?php

declare(strict_types=1);

namespace DDD\Domain\AI\Entities\Conversations\Widgets\Composed;

use DDD\Domain\Base\Entities\ValueObject;
use DDD\Infrastructure\Modules\DDDModule;
use RuntimeException;

/**
 * Where the two committed files of the `ComposedView` node schema lie ({@see ComposedViewNodeSchemaParts}):
 *
 * - {@see $moduleSchemaFilePath}: the module's schema, which the installed module ships with its frontend — compared,
 *   never written;
 * - {@see $applicationSchemaPartFilePath}: the application's part, written (or, in a check, compared) — null when the
 *   application keeps no such file;
 * - {@see $displayRootDirectory}: the directory the printed paths are relative to.
 *
 * The part of a sister package lies at a fixed path below that package's root
 * ({@see PACKAGE_SCHEMA_PART_FILE_RELATIVE_PATH}, {@see findPackageSchemaPartFilePath()}) and is compared, never written.
 *
 * @phpstan-consistent-constructor
 */
class ComposedViewNodeSchemaFilePaths extends ValueObject
{
    /** @var string The module's schema file below the module's root directory */
    public const string MODULE_SCHEMA_FILE_RELATIVE_PATH = 'web/src/renderer/widget-tree/composed-node-schema.json';

    /**
     * @var string The part of a sister package below that package's root directory: the types its classes declare
     *     ({@see ComposedViewNodeSchemaParts::buildPackageSchemaPart()}), compared by the export command, written by
     *     the package's own test ({@see \DDD\Testing\Agents\ComposedView\ComposedNodeSchemaTestCase})
     */
    public const string PACKAGE_SCHEMA_PART_FILE_RELATIVE_PATH = 'web/src/composed-node-schema-part.json';

    /** @var string|null The absolute path of the module's schema file; null = not compared */
    public ?string $moduleSchemaFilePath = null;

    /** @var string|null The absolute path of the application's part; null = the application keeps none */
    public ?string $applicationSchemaPartFilePath = null;

    /** @var string The directory the printed paths are relative to, without a trailing slash */
    public string $displayRootDirectory = '';

    /**
     * @param string|null $moduleSchemaFilePath
     * @param string|null $applicationSchemaPartFilePath
     * @param string $displayRootDirectory
     * @return static
     */
    public static function forPaths(?string $moduleSchemaFilePath, ?string $applicationSchemaPartFilePath, string $displayRootDirectory): static
    {
        $composedViewNodeSchemaFilePaths = new static();
        $composedViewNodeSchemaFilePaths->moduleSchemaFilePath = $moduleSchemaFilePath;
        $composedViewNodeSchemaFilePaths->applicationSchemaPartFilePath = $applicationSchemaPartFilePath;
        $composedViewNodeSchemaFilePaths->displayRootDirectory = rtrim($displayRootDirectory, '/');
        return $composedViewNodeSchemaFilePaths;
    }

    /**
     * The root directory of the package a module ships in: the parent of its source directory
     * ({@see DDDModule::getSourcePath()}), resolved.
     *
     * @param class-string<DDDModule> $moduleClass
     * @return string
     * @throws RuntimeException when the module's source directory does not exist
     */
    public static function findPackageRootDirectory(string $moduleClass): string
    {
        $sourceDirectory = realpath($moduleClass::getSourcePath());
        if ($sourceDirectory === false) {
            throw new RuntimeException('The source directory of ' . $moduleClass . ' does not exist: ' . $moduleClass::getSourcePath());
        }
        return dirname($sourceDirectory);
    }

    /**
     * The absolute path of a sister package's part ({@see PACKAGE_SCHEMA_PART_FILE_RELATIVE_PATH}).
     *
     * @param class-string<DDDModule> $moduleClass
     * @return string
     */
    public static function findPackageSchemaPartFilePath(string $moduleClass): string
    {
        return static::findPackageRootDirectory($moduleClass) . '/' . self::PACKAGE_SCHEMA_PART_FILE_RELATIVE_PATH;
    }

    /**
     * `$filePath` relative to {@see $displayRootDirectory}; as given when it lies outside it.
     *
     * @param string $filePath
     * @return string
     */
    public function getDisplayPath(string $filePath): string
    {
        $displayRootPrefix = $this->displayRootDirectory . '/';
        return $this->displayRootDirectory !== '' && str_starts_with($filePath, $displayRootPrefix)
            ? substr($filePath, strlen($displayRootPrefix))
            : $filePath;
    }
}
