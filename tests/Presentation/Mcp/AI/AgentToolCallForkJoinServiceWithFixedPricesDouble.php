<?php

declare(strict_types=1);

namespace DDD\Tests\Agents\Presentation\Mcp\AI;

use DDD\Domain\AI\Entities\MCPPackages\MCPToolCallCostArgumentsResolver;
use DDD\Domain\AI\Services\Conversations\AgentToolCallForkJoinService;

/**
 * The fork-join with the test's picture package (fixed goals) as the resolver of every call's arguments and a price per
 * quality instead of the model catalog: the reservation of a call run side by side without a container.
 */
class AgentToolCallForkJoinServiceWithFixedPricesDouble extends AgentToolCallForkJoinService
{
    /** @var array<string, float> The price of one picture by quality */
    public const array PRICES_BY_QUALITY = ['low' => 0.01, 'medium' => 0.04, 'high' => 0.17];

    public ?AgentImageGenerationMCPPackageWithFixedGoalsDouble $package = null;

    protected function findPackageClassOfTool(string $toolName): ?string
    {
        return $toolName === 'generateImages' ? AgentImageGenerationMCPPackageWithFixedGoalsDouble::class : null;
    }

    protected function buildCostArgumentsResolverOfPackage(string $packageClass): MCPToolCallCostArgumentsResolver
    {
        return $this->package;
    }

    protected function estimateToolCallCostInUSDWithArguments(string $packageClass, string $toolName, array $arguments): ?float
    {
        return static::PRICES_BY_QUALITY[(string)($arguments['quality'] ?? 'medium')] ?? null;
    }
}
