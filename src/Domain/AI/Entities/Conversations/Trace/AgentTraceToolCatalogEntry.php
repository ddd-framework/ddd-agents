<?php

declare(strict_types=1);

namespace DDD\Domain\AI\Entities\Conversations\Trace;

use DDD\Domain\Base\Entities\ValueObject;

/**
 * What the tool catalog says about one tool for the trace: its MCP package and the skills that bring that package.
 * Both null for a name the catalog does not know.
 */
class AgentTraceToolCatalogEntry extends ValueObject
{
    /** @var string|null The short class name of the MCP package of the tool */
    public ?string $packageName = null;

    /** @var string[]|null The skills that bring the package; null for none */
    public ?array $skillNames = null;

    /**
     * @param string|null $packageName
     * @param string[]|null $skillNames
     * @return static
     */
    public static function of(?string $packageName, ?array $skillNames): static
    {
        $agentTraceToolCatalogEntry = new static();
        $agentTraceToolCatalogEntry->packageName = $packageName;
        $agentTraceToolCatalogEntry->skillNames = $skillNames;
        return $agentTraceToolCatalogEntry;
    }
}
