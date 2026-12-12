<?php

declare(strict_types=1);

namespace DDD\Tests\Agents\Presentation;

use DDD\Domain\AI\Entities\MCPPackages\MCPHiddenQueryOptions;
use DDD\Presentation\Base\Dtos\RequestDto;
use DDD\Presentation\Base\QueryOptions\DtoQueryOptions;
use PHPUnit\Framework\TestCase;
use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;
use ReflectionClass;
use ReflectionMethod;
use ReflectionNamedType;

/**
 * Every route and tool of the package whose request takes an `expand` (a request class with `#[DtoQueryOptions]` that
 * does not narrow the families without `expand`) calls `expand()` on what it read: the read fetch-joins only the
 * relations a database load serves, a relation loaded by a method or another repository (a `CLASS_METHOD` lazy load
 * such as `AgentSpace::$agentSpaceChoice` or `AgentMandate::$sourceConversation`) is loaded by `expand()` alone. A route
 * that forgets it answers such an expand without the relation and without an error.
 *
 * The check reads the source: the body of the public method, or of a method of the same class it calls through
 * `$this->` (one level), names `->expand(`. Exempt: an MCP tool that hides `expand` from its schema
 * (`#[MCPHiddenQueryOptions(DtoQueryOptions::EXPAND)]`), and the routes of {@see self::ROUTES_WHOSE_ANSWER_CARRIES_NO_READ_ENTITY},
 * whose answer does not carry the entities the options narrow.
 */
class RoutesThatTakeAnExpandExpandTheirReadsTest extends TestCase
{
    /**
     * Routes whose request takes query options of a set it does not return: `Class::method` => why no expand applies.
     */
    protected const array ROUTES_WHOSE_ANSWER_CARRIES_NO_READ_ENTITY = [
        'DDD\Presentation\Api\Agents\Conversations\Controller\AgentConversationSubjectsTrait::listSubjectsOfConversations'
            => 'the options narrow the conversations whose subjects are listed; the answer carries subjects, not conversations',
        'DDD\Presentation\Api\Agents\Conversations\Controller\AgentConversationSubjectsTrait::getAIConversationSubject'
            => 'the request class of one conversation names its id; the answer carries the subject record, not the conversation',
        'DDD\Presentation\Api\Agents\Conversations\Controller\AgentConversationWritesTrait::delete'
            => 'the request class of one conversation names its id; the deletion answers without the conversation',
    ];

    public function testEveryRouteThatTakesAnExpandExpandsWhatItRead(): void
    {
        $routesTakingAnExpand = [];
        $routesWithoutExpand = [];
        foreach ($this->findPresentationClassNames() as $className) {
            $reflectionClass = new ReflectionClass($className);
            foreach ($reflectionClass->getMethods(ReflectionMethod::IS_PUBLIC) as $reflectionMethod) {
                if ($reflectionMethod->getDeclaringClass()->getName() !== $className || !$this->takesAnExpand($reflectionMethod)) {
                    continue;
                }
                $routeName = $className . '::' . $reflectionMethod->getName();
                $routesTakingAnExpand[] = $routeName;
                if (isset(self::ROUTES_WHOSE_ANSWER_CARRIES_NO_READ_ENTITY[$routeName]) || $this->callsExpand($reflectionClass, $reflectionMethod)) {
                    continue;
                }
                $routesWithoutExpand[] = $routeName;
            }
        }

        self::assertNotEmpty($routesTakingAnExpand, 'the scan finds the routes that take query options');
        self::assertSame([], $routesWithoutExpand, 'these routes take an `expand` but never call expand() on what they read');
        foreach (array_keys(self::ROUTES_WHOSE_ANSWER_CARRIES_NO_READ_ENTITY) as $exemptRouteName) {
            self::assertContains($exemptRouteName, $routesTakingAnExpand, 'an exemption names a route that still takes query options');
        }
    }

    /** Whether one parameter of the method is a request class whose query options include `expand`, and the method does not hide it from its tool schema. */
    protected function takesAnExpand(ReflectionMethod $reflectionMethod): bool
    {
        foreach ($reflectionMethod->getAttributes(MCPHiddenQueryOptions::class) as $hiddenQueryOptionsAttribute) {
            if ($hiddenQueryOptionsAttribute->newInstance()->hides(DtoQueryOptions::EXPAND)) {
                return false;
            }
        }
        foreach ($reflectionMethod->getParameters() as $reflectionParameter) {
            $parameterType = $reflectionParameter->getType();
            if (!$parameterType instanceof ReflectionNamedType || $parameterType->isBuiltin() || !is_subclass_of($parameterType->getName(), RequestDto::class)) {
                continue;
            }
            if ($this->requestClassExposesExpand($parameterType->getName())) {
                return true;
            }
        }
        return false;
    }

    /** The `#[DtoQueryOptions]` of the request class or its nearest parent, read without building it (no container). */
    protected function requestClassExposesExpand(string $requestClassName): bool
    {
        for ($reflectionClass = new ReflectionClass($requestClassName); $reflectionClass !== false; $reflectionClass = $reflectionClass->getParentClass()) {
            foreach ($reflectionClass->getAttributes(DtoQueryOptions::class) as $dtoQueryOptionsAttribute) {
                $attributeArguments = $dtoQueryOptionsAttribute->getArguments();
                $exposedFamilies = $attributeArguments['expose'] ?? $attributeArguments[1] ?? null;
                return $exposedFamilies === null || in_array(DtoQueryOptions::EXPAND, $exposedFamilies, true);
            }
        }
        return false;
    }

    /** Whether the method's body, or the body of a method of the same class it calls through `$this->`, calls `->expand(`. */
    protected function callsExpand(ReflectionClass $reflectionClass, ReflectionMethod $reflectionMethod): bool
    {
        $methodSource = $this->readMethodSource($reflectionMethod);
        if (str_contains($methodSource, '->expand(')) {
            return true;
        }
        preg_match_all('/\$this->(\w+)\(/', $methodSource, $calledMethodMatches);
        foreach (array_unique($calledMethodMatches[1]) as $calledMethodName) {
            if ($reflectionClass->hasMethod($calledMethodName) && str_contains($this->readMethodSource($reflectionClass->getMethod($calledMethodName)), '->expand(')) {
                return true;
            }
        }
        return false;
    }

    protected function readMethodSource(ReflectionMethod $reflectionMethod): string
    {
        $fileName = $reflectionMethod->getFileName();
        if ($fileName === false) {
            return '';
        }
        $fileLines = file($fileName) ?: [];
        return implode('', array_slice($fileLines, $reflectionMethod->getStartLine() - 1, $reflectionMethod->getEndLine() - $reflectionMethod->getStartLine() + 1));
    }

    /**
     * The classes and traits below `src/Presentation`, by their PSR-4 names.
     *
     * @return string[]
     */
    protected function findPresentationClassNames(): array
    {
        $sourceDirectory = dirname(__DIR__, 2) . '/src';
        $classNames = [];
        $fileIterator = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($sourceDirectory . '/Presentation', RecursiveDirectoryIterator::SKIP_DOTS));
        foreach ($fileIterator as $fileInfo) {
            if ($fileInfo->getExtension() !== 'php') {
                continue;
            }
            $relativePath = substr($fileInfo->getPathname(), strlen($sourceDirectory) + 1, -4);
            $className = 'DDD\\' . str_replace('/', '\\', $relativePath);
            if (class_exists($className) || trait_exists($className)) {
                $classNames[] = $className;
            }
        }
        sort($classNames);
        return $classNames;
    }
}
