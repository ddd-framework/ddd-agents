<?php

declare(strict_types=1);

namespace DDD\Domain\AI\Entities\MCPPackages;

/**
 * The ids of a markdown-rendered tool result, kept at their paths: the result's serialized shape pruned to every key
 * `id`, every key ending in `Id` (a scalar) and every key ending in `Ids` (a list of scalars), with the objects and
 * lists that lead to them (`entityId`, `note.id`, `elements.0.id`). The model reads the markdown; the stored
 * `structuredContent` of such a result carries only the loop-control fields, so without this a reader that addresses
 * the result by path (the evaluation harness's `path` extractions: an undo, `argsFromToolResult`) found no id.
 * Persisted with the result as {@see \DDD\Presentation\Mcp\Dtos\MCPToolResponse::$resultIdentifiers}, never on the
 * model wire.
 *
 * A static library: no state, no service.
 */
class MCPToolResultIdentifiers
{
    /** @var int How deep the pruning walks into the result */
    public const int MAX_DEPTH = 4;

    /** @var int The entries of one list the pruning reads (a page of records) */
    public const int MAX_LIST_ENTRIES = 50;

    /**
     * The ids of `$serializedResult` at their paths; null when it carries none.
     *
     * @param mixed $serializedResult the result as the executor serialized it for the model (objects, arrays, scalars)
     * @return array<array-key, mixed>|null
     */
    public static function extractFromSerializedResult(mixed $serializedResult): ?array
    {
        $decodedResult = json_decode((string)json_encode($serializedResult, JSON_PARTIAL_OUTPUT_ON_ERROR), true);
        if (!is_array($decodedResult)) {
            return null;
        }
        $identifiers = static::pruneToIdentifiers($decodedResult, 0);
        return $identifiers !== [] ? $identifiers : null;
    }

    /**
     * @param array<array-key, mixed> $nestedValue
     * @return array<array-key, mixed>
     */
    protected static function pruneToIdentifiers(array $nestedValue, int $depth): array
    {
        $identifiers = [];
        $entryCount = 0;
        foreach ($nestedValue as $key => $value) {
            if (array_is_list($nestedValue) && ++$entryCount > static::MAX_LIST_ENTRIES) {
                break;
            }
            if (is_string($key) && static::isIdentifierKey($key) && (is_int($value) || (is_string($value) && $value !== ''))) {
                $identifiers[$key] = $value;
                continue;
            }
            if (is_string($key) && str_ends_with($key, 'Ids') && is_array($value) && static::isListOfScalarIds($value)) {
                $identifiers[$key] = array_slice($value, 0, static::MAX_LIST_ENTRIES);
                continue;
            }
            if (is_array($value) && $depth < static::MAX_DEPTH) {
                $nestedIdentifiers = static::pruneToIdentifiers($value, $depth + 1);
                if ($nestedIdentifiers !== []) {
                    $identifiers[$key] = $nestedIdentifiers;
                }
            }
        }
        return $identifiers;
    }

    /**
     * Whether `$value` is a non-empty list of ints and strings.
     *
     * @param array<array-key, mixed> $value
     */
    protected static function isListOfScalarIds(array $value): bool
    {
        if ($value === [] || !array_is_list($value)) {
            return false;
        }
        foreach ($value as $listValue) {
            if (!is_int($listValue) && !is_string($listValue)) {
                return false;
            }
        }
        return true;
    }

    /** Whether `$key` names an id: `id` or a name ending in `Id` */
    protected static function isIdentifierKey(string $key): bool
    {
        return $key === 'id' || (str_ends_with($key, 'Id') && strlen($key) > 2);
    }
}
