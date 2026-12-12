<?php

declare(strict_types=1);

namespace DDD\Domain\AI\Entities\MCPPackages;

/**
 * An MCPPackage whose tools spend money per call (a picture, a paid search) names what ONE call will cost before it
 * runs. The loop reserves this from the turn's cost budget for each call it runs side by side
 * ({@see \DDD\Domain\AI\Services\Conversations\AgentToolCallForkJoinService::startChildren()}): a call the rest of the
 * budget does not cover is refused before it spends, instead of every call of the response passing the check at once.
 */
interface MCPToolCallCostEstimator
{
    /**
     * The estimated cost in USD of one call of the tool with these arguments; null = unknown or free (no reservation).
     *
     * @param array<string, mixed> $arguments
     */
    public static function estimateToolCallCostInUSD(string $toolName, array $arguments): ?float;
}
