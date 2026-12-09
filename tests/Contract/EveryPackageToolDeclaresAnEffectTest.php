<?php

declare(strict_types=1);

namespace DDD\Tests\Agents\Contract;

use DDD\Domain\AI\Entities\MCPPackages\MCPPackage;
use DDD\Domain\AI\Entities\MCPPackages\MCPTool;
use DDD\Domain\AI\Entities\MCPPackages\MCPToolEffect;
use DDD\Tests\Agents\Support\UnitTestCase;
use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;
use ReflectionClass;

/**
 * Every tool of every MCP package the package ships declares its real effect with {@see MCPToolEffect}: the write
 * ledger, the eval read-only gate, the fork-join, the identical-write refusal and the MCP annotations read it, and a
 * tool without it falls back to the most harmful rank. The connection packages (mail, calendar, contacts, chat, files,
 * documents) are named on their own, so a tool that moves between them stays covered.
 */
class EveryPackageToolDeclaresAnEffectTest extends UnitTestCase
{
    /** @var string The namespace of the connection packages */
    public const string CONNECTION_PACKAGES_NAMESPACE = 'DDD\\Presentation\\Mcp\\Client\\Connections\\';

    public function testEveryToolOfEveryPackageDeclaresAnEffect(): void
    {
        $toolCount = 0;
        $toolsWithoutEffect = [];
        foreach ($this->findPackageClasses() as $packageClass) {
            foreach ((new ReflectionClass($packageClass))->getMethods() as $reflectionMethod) {
                if ($reflectionMethod->getAttributes(MCPTool::class) === []) {
                    continue;
                }
                $toolCount++;
                $effectAttributes = $reflectionMethod->getAttributes(MCPToolEffect::class);
                if ($effectAttributes === [] || !array_key_exists($effectAttributes[0]->newInstance()->effect, MCPToolEffect::HARM_RANK_BY_EFFECT)) {
                    $toolsWithoutEffect[] = $packageClass . '::' . $reflectionMethod->getName();
                }
            }
        }
        self::assertGreaterThan(90, $toolCount, 'the scan finds the package\'s tools');
        self::assertSame([], $toolsWithoutEffect, 'declare #[MCPToolEffect(READ|WORKSPACE|WRITE|DELETE)] on each tool');
    }

    public function testEveryConnectionToolDeclaresAnEffect(): void
    {
        $connectionToolEffects = [];
        foreach ($this->findPackageClasses() as $packageClass) {
            if (!str_starts_with($packageClass, static::CONNECTION_PACKAGES_NAMESPACE)) {
                continue;
            }
            foreach ((new ReflectionClass($packageClass))->getMethods() as $reflectionMethod) {
                if ($reflectionMethod->getAttributes(MCPTool::class) === []) {
                    continue;
                }
                $effectAttributes = $reflectionMethod->getAttributes(MCPToolEffect::class);
                $connectionToolEffects[$reflectionMethod->getName()] = $effectAttributes !== [] ? $effectAttributes[0]->newInstance()->effect : null;
            }
        }
        self::assertGreaterThanOrEqual(42, count($connectionToolEffects), 'every connection tool is found');
        self::assertNotContains(null, $connectionToolEffects, 'a connection tool without an effect');
        self::assertSame(MCPToolEffect::READ, $connectionToolEffects['searchMail']);
        self::assertSame(MCPToolEffect::WRITE, $connectionToolEffects['sendMail']);
        self::assertSame(MCPToolEffect::DELETE, $connectionToolEffects['trashDriveItem']);
        self::assertSame(MCPToolEffect::DELETE, $connectionToolEffects['cancelCalendarEvent']);
    }

    /** @return class-string<MCPPackage>[] The concrete MCP package classes below `src/` */
    protected function findPackageClasses(): array
    {
        $packageClasses = [];
        $sourceDirectory = dirname(__DIR__, 2) . '/src';
        foreach (new RecursiveIteratorIterator(new RecursiveDirectoryIterator($sourceDirectory, RecursiveDirectoryIterator::SKIP_DOTS)) as $sourceFile) {
            if (!str_ends_with((string)$sourceFile, 'MCPPackage.php')) {
                continue;
            }
            $sourceText = (string)file_get_contents((string)$sourceFile);
            if (preg_match('/^namespace ([^;]+);/m', $sourceText, $namespaceMatch) !== 1 || preg_match('/^(?:abstract )?class (\w+)/m', $sourceText, $classMatch) !== 1) {
                continue;
            }
            $className = $namespaceMatch[1] . '\\' . $classMatch[1];
            if (!class_exists($className)) {
                continue;
            }
            $reflectionClass = new ReflectionClass($className);
            if ($reflectionClass->isAbstract() || !$reflectionClass->isSubclassOf(MCPPackage::class)) {
                continue;
            }
            $packageClasses[] = $className;
        }
        sort($packageClasses);
        return $packageClasses;
    }
}
