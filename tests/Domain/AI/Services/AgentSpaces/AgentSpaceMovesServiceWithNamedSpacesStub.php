<?php

declare(strict_types=1);

namespace DDD\Tests\Agents\Domain\AI\Services\AgentSpaces;

use DDD\Domain\AI\Services\AgentSpaces\AgentSpaceMovesService;

/**
 * The move service with the names of the moved-from and moved-to space given (no anchor lookup), and the stored text
 * of a move's timeline line opened up for a test. A space id below 1 keeps kind, id and key out of the lookup.
 */
class AgentSpaceMovesServiceWithNamedSpacesStub extends AgentSpaceMovesService
{
    /** @var string[] The name per space id */
    public array $agentSpaceNamesById = [];

    public function buildStoredTimelineLineText(int $fromAgentSpaceId, int $toAgentSpaceId): string
    {
        return $this->buildMovedTimelineLineTextWithSpaces($fromAgentSpaceId, $toAgentSpaceId);
    }

    protected function findNameOfAgentSpaceForMove(int $agentSpaceId, string $fallbackName): string
    {
        return $this->agentSpaceNamesById[$agentSpaceId] ?? $fallbackName;
    }
}
