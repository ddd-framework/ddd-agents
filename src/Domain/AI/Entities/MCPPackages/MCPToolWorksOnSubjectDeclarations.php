<?php

declare(strict_types=1);

namespace DDD\Domain\AI\Entities\MCPPackages;

use DDD\Domain\AI\Entities\Conversations\Subjects\AIConversationOwnedSubjectInterface;
use DDD\Domain\Base\Entities\Entity;
use DDD\Presentation\Base\Dtos\RequestDto;
use DDD\Presentation\Base\QueryOptions\DtoQueryOptionsTrait;
use ReflectionClass;
use ReflectionMethod;
use ReflectionNamedType;

/**
 * The surface check of {@see MCPToolWorksOnSubject}: a host's test asks {@see findViolations()} over its tool packages
 * and expects no answer. A declaration is valid when
 *
 * - the tool is a WRITE or DELETE (`#[MCPToolEffect]`): a read never works on a record;
 * - the tool is no list, find, search or filter tool (by its name, or a request DTO with query options): such a tool
 *   names many records it only looked at;
 * - the class is an entity class the application binds (`$allowedSubjectEntityClasses`) or a row class that answers
 *   its owners ({@see AIConversationOwnedSubjectInterface});
 * - the argument is a property of the tool's request DTO.
 *
 * Every violation is one line naming the tool, the declaration and the reason.
 */
class MCPToolWorksOnSubjectDeclarations
{
    /** @var string[] Name prefixes of tools that only read many records */
    public const array LISTING_TOOL_NAME_PREFIXES = ['list', 'find', 'search', 'filter'];

    /**
     * @param string[] $packageClasses the MCP package classes to check
     * @param string[] $allowedSubjectEntityClasses the entity classes the application binds as worked records
     * @return string[] one line per violation; empty when every declaration is valid
     */
    public static function findViolations(array $packageClasses, array $allowedSubjectEntityClasses): array
    {
        $allowedClasses = array_map(static fn(string $entityClass): string => ltrim($entityClass, '\\'), $allowedSubjectEntityClasses);
        $violations = [];
        foreach ($packageClasses as $packageClass) {
            foreach ((new ReflectionClass($packageClass))->getMethods(ReflectionMethod::IS_PUBLIC) as $reflectionMethod) {
                if ($reflectionMethod->getAttributes(MCPTool::class) === []) {
                    continue;
                }
                foreach (static::findViolationsOfTool($reflectionMethod, $allowedClasses) as $violation) {
                    $violations[] = $violation;
                }
            }
        }
        return $violations;
    }

    /**
     * @param ReflectionMethod $toolMethod
     * @param string[] $allowedClasses normalized (no leading backslash)
     * @return string[]
     */
    public static function findViolationsOfTool(ReflectionMethod $toolMethod, array $allowedClasses): array
    {
        $declarations = $toolMethod->getAttributes(MCPToolWorksOnSubject::class);
        if ($declarations === []) {
            return [];
        }
        $toolLabel = $toolMethod->getDeclaringClass()->getShortName() . '::' . $toolMethod->getName();
        $violations = [];
        $effectAttributes = $toolMethod->getAttributes(MCPToolEffect::class);
        $effect = $effectAttributes !== [] ? $effectAttributes[0]->newInstance()->effect : null;
        if ($effect !== MCPToolEffect::WRITE && $effect !== MCPToolEffect::DELETE) {
            $violations[] = "{$toolLabel}: #[MCPToolWorksOnSubject] on a tool that is no WRITE or DELETE (" . ($effect ?? 'no effect') . ')';
        }
        $requestDtoClass = static::findRequestDtoClass($toolMethod);
        if (static::isListingTool($toolMethod->getName(), $requestDtoClass)) {
            $violations[] = "{$toolLabel}: #[MCPToolWorksOnSubject] on a list, find, search or filter tool: it only reads records";
        }
        foreach ($declarations as $reflectionAttribute) {
            $mCPToolWorksOnSubject = $reflectionAttribute->newInstance();
            $subjectEntityClass = ltrim($mCPToolWorksOnSubject->subjectEntityClass, '\\');
            $declarationLabel = "{$toolLabel} ({$subjectEntityClass}, argument {$mCPToolWorksOnSubject->argument})";
            if (!class_exists($subjectEntityClass) || !is_subclass_of($subjectEntityClass, Entity::class)) {
                $violations[] = "{$declarationLabel}: the class is no entity class";
            } elseif (!in_array($subjectEntityClass, $allowedClasses, true)
                && !is_subclass_of($subjectEntityClass, AIConversationOwnedSubjectInterface::class)) {
                $violations[] = "{$declarationLabel}: the class is no record the application binds and does not implement AIConversationOwnedSubjectInterface";
            }
            if ($requestDtoClass === null) {
                $violations[] = "{$declarationLabel}: the tool has no request DTO to carry the argument";
            } elseif (!property_exists($requestDtoClass, $mCPToolWorksOnSubject->argument)) {
                $violations[] = "{$declarationLabel}: the request DTO " . (new ReflectionClass($requestDtoClass))->getShortName() . ' has no such property';
            }
        }
        return $violations;
    }

    /** Whether a tool reads many records: its name starts with list/find/search/filter, or its request DTO takes query options. */
    public static function isListingTool(string $toolName, ?string $requestDtoClass): bool
    {
        foreach (static::LISTING_TOOL_NAME_PREFIXES as $prefix) {
            if (str_starts_with($toolName, $prefix) && preg_match('/^' . $prefix . '[A-Z]/', $toolName) === 1) {
                return true;
            }
        }
        return $requestDtoClass !== null && in_array(DtoQueryOptionsTrait::class, static::findTraitsOfClass($requestDtoClass), true);
    }

    /** The class of the tool's request DTO parameter, or null when it takes none. */
    public static function findRequestDtoClass(ReflectionMethod $toolMethod): ?string
    {
        foreach ($toolMethod->getParameters() as $reflectionParameter) {
            $parameterType = $reflectionParameter->getType();
            if ($parameterType instanceof ReflectionNamedType && !$parameterType->isBuiltin()
                && is_subclass_of($parameterType->getName(), RequestDto::class)) {
                return $parameterType->getName();
            }
        }
        return null;
    }

    /**
     * @param string $className
     * @return string[] the traits of the class and its parents
     */
    protected static function findTraitsOfClass(string $className): array
    {
        $traits = [];
        for ($reflectionClass = new ReflectionClass($className); $reflectionClass !== false; $reflectionClass = $reflectionClass->getParentClass()) {
            foreach ($reflectionClass->getTraitNames() as $traitName) {
                $traits[] = $traitName;
            }
        }
        return $traits;
    }
}
