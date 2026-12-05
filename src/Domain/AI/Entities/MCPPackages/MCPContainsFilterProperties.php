<?php

declare(strict_types=1);

namespace DDD\Domain\AI\Entities\MCPPackages;

use Attribute;

/**
 * The text properties a list tool lets the agent search for a PART of their value — "contains", written
 * `city eq '*Berlin*'` (the framework's `*` wildcard, a LIKE without a fulltext index), declared on the TOOL METHOD.
 * Per property, not general: a LIKE with a leading wildcard reads every row of the table, so a tool names only the
 * columns where that is affordable and answers an owner's question (a place of residence, a name).
 *
 *   #[MCPTool]
 *   #[MCPExposedFilterProperties('city', 'status')]
 *   #[MCPContainsFilterProperties('city')]
 *   public function getAccounts(AccountsGetRequestDto $requestDto, ...): ... {}
 *
 * Two readers, one list:
 *  - the MCP schema generator marks each listed property in the tool's `filters` parameter with the contains form
 *    ({@see MCPObjectProperty::narrowAllowedFilterPropertiesTo()}; the properties must be among the exposed ones);
 *  - the executor refuses a `*` in a filter value on any OTHER property of the tool, naming the properties that take
 *    one ({@see \DDD\Presentation\Mcp\Services\MCPToolExecutorService}).
 * A tool without this attribute keeps the framework's behaviour: a `*` works on every text property, undocumented.
 */
#[Attribute(Attribute::TARGET_METHOD)]
readonly class MCPContainsFilterProperties
{
    /** @var string The value form the schema shows for a contains search; `%s` = the property */
    public const string CONTAINS_FORM = "%s eq '*text*'";

    /** @var string[] The property names the agent may search for a part of their value */
    public array $propertyNames;

    public function __construct(string ...$propertyNames)
    {
        $this->propertyNames = array_values($propertyNames);
    }

    /** True if the agent may use the `*` wildcard on the given property. */
    public function allowsWildcard(string $propertyName): bool
    {
        return in_array($propertyName, $this->propertyNames, true);
    }
}
