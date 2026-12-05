<?php

declare(strict_types=1);

namespace DDD\Domain\AI\Entities\MCPPackages;

use Attribute;

/**
 * The properties a list tool lets the agent SORT on beyond its filter properties ({@see MCPExposedFilterProperties}),
 * declared on the TOOL METHOD next to that allow-list: a column worth ordering by (a name, a title) that the owner never
 * filters on, or that would be too costly to filter on a large table.
 *
 *   #[MCPTool]
 *   #[MCPExposedFilterProperties('status', 'created')]
 *   #[MCPExposedSortProperties('name')]
 *   public function getChallenges(ChallengesGetRequestDto $requestDto, ...): ... {}
 *
 * Two readers, one list:
 *  - the MCP schema generator documents them under the tool's `orderBy` parameter
 *    ({@see MCPObjectProperty::narrowAllowedSortPropertiesTo()});
 *  - the executor accepts them in `orderBy` and still refuses them in `filters`
 *    ({@see \DDD\Presentation\Mcp\Services\MCPToolExecutorService}).
 * A property the base entity does not know as a filter is left out of the documentation: the query sorts only on
 * properties of its filter definitions. Without {@see MCPExposedFilterProperties} on the method the tool sorts on every
 * filter property of the entity already, and this list changes nothing.
 */
#[Attribute(Attribute::TARGET_METHOD)]
readonly class MCPExposedSortProperties
{
    /** @var string[] The property names the agent may sort on but not filter on */
    public array $propertyNames;

    public function __construct(string ...$propertyNames)
    {
        $this->propertyNames = array_values($propertyNames);
    }

    /** True if the agent may sort on the given property through this list. */
    public function exposes(string $propertyName): bool
    {
        return in_array($propertyName, $this->propertyNames, true);
    }
}
