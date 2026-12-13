<?php

declare(strict_types=1);

namespace DDD\Domain\AI\Entities\MCPPackages;

use DDD\Domain\Base\Entities\DefaultObject;
use ReflectionClass;
use ReflectionNamedType;
use ReflectionType;
use ReflectionUnionType;

/**
 * A tool argument sent as the TEXT of a JSON array or object where the tool's request property takes a list or an
 * object (`{"files": "[\"drive/28752\"]"}` — a model that encoded the value twice) is read as that array or object, for
 * every tool: the executor decodes it before the request is hydrated
 * ({@see \DDD\Presentation\Mcp\Services\MCPToolExecutorService::buildMethodArguments()}). A text that is no JSON array or
 * object, or a property that takes a string, keeps the value as sent. The HTTP hydration of the framework is not
 * touched.
 */
class MCPToolJsonTextArguments
{
    /**
     * The arguments with every JSON text decoded whose request property (`$requestClassName`, a property with the same
     * name) takes an array or an object.
     *
     * @param class-string $requestClassName
     * @param array<array-key, mixed> $arguments
     * @return array<array-key, mixed>
     */
    public static function decodeForRequestClass(string $requestClassName, array $arguments): array
    {
        if ($arguments === [] || !class_exists($requestClassName)) {
            return $arguments;
        }
        $reflectionClass = new ReflectionClass($requestClassName);
        foreach ($arguments as $argumentName => $argumentValue) {
            if (!is_string($argumentName) || !is_string($argumentValue) || !$reflectionClass->hasProperty($argumentName)) {
                continue;
            }
            $reflectionProperty = $reflectionClass->getProperty($argumentName);
            if ($reflectionProperty->isStatic() || !static::takesArrayOrObject($reflectionProperty->getType())) {
                continue;
            }
            $decodedValue = static::decodeJsonArrayOrObjectText($argumentValue);
            if ($decodedValue !== null) {
                $arguments[$argumentName] = $decodedValue;
            }
        }
        return $arguments;
    }

    /** The value of a method parameter typed `array` sent as JSON text, decoded; every other value as it came. */
    public static function decodeForParameterType(?ReflectionType $parameterType, mixed $argumentValue): mixed
    {
        if (!is_string($argumentValue) || !static::takesArrayOrObject($parameterType)) {
            return $argumentValue;
        }
        return static::decodeJsonArrayOrObjectText($argumentValue) ?? $argumentValue;
    }

    /** The array a text decodes to when it is a JSON array or object (surrounding whitespace allowed); null otherwise. */
    public static function decodeJsonArrayOrObjectText(string $text): ?array
    {
        $trimmedText = trim($text);
        if ($trimmedText === '' || !in_array($trimmedText[0], ['[', '{'], true)) {
            return null;
        }
        $decodedValue = json_decode($trimmedText, true);
        return is_array($decodedValue) ? $decodedValue : null;
    }

    /**
     * Whether a declared type takes a list or an object and no string: `array`, `object`, a framework object (a value
     * object, an object set), or a union of them with null.
     */
    public static function takesArrayOrObject(?ReflectionType $reflectionType): bool
    {
        $namedTypes = match (true) {
            $reflectionType instanceof ReflectionNamedType => [$reflectionType],
            $reflectionType instanceof ReflectionUnionType => $reflectionType->getTypes(),
            default => [],
        };
        $takesArrayOrObject = false;
        foreach ($namedTypes as $namedType) {
            if (!$namedType instanceof ReflectionNamedType) {
                continue;
            }
            $typeName = $namedType->getName();
            if (in_array($typeName, ['string', 'mixed'], true)) {
                return false;
            }
            if (in_array($typeName, ['array', 'object', 'iterable'], true)
                || (!$namedType->isBuiltin() && is_a($typeName, DefaultObject::class, true))
            ) {
                $takesArrayOrObject = true;
            }
        }
        return $takesArrayOrObject;
    }
}
