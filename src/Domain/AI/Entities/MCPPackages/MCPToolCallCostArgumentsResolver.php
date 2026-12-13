<?php

declare(strict_types=1);

namespace DDD\Domain\AI\Entities\MCPPackages;

use DDD\Domain\AI\Entities\Conversations\AIConversation;

/**
 * An {@see MCPToolCallCostEstimator} whose call runs with other arguments than the model named, decided by the
 * conversation (a picture quality the cost goal lowers): it names the arguments the call will RUN with, so the
 * reservation of a call run side by side prices what is executed
 * ({@see \DDD\Domain\AI\Services\Conversations\AgentToolCallForkJoinService::reserveTurnCostOfToolCall()}).
 */
interface MCPToolCallCostArgumentsResolver
{
    /**
     * The arguments one call of the tool runs with in `$conversation`; `$arguments` unchanged when nothing differs.
     *
     * @param array<string, mixed> $arguments the arguments the model named
     * @return array<string, mixed>
     */
    public function resolveArgumentsOfCostEstimate(string $toolName, array $arguments, ?AIConversation $conversation): array;
}
