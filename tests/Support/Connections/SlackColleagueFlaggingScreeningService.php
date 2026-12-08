<?php

declare(strict_types=1);

namespace DDD\Tests\Agents\Support\Connections;

use DDD\Domain\AI\Entities\Conversations\AIConversation;
use DDD\Domain\AI\Entities\MCPPackages\ToolResultInjectionScreeningOutcome;
use DDD\Domain\AI\Services\Conversations\AgentToolResultScreeningService;

/** The screening of a read-along text: flags every text and counts the questions */
class SlackColleagueFlaggingScreeningService extends AgentToolResultScreeningService
{
    public int $calls = 0;

    public function __construct()
    {
    }

    public function findScreeningOutcomeOfMarkedTextForConversation(string $toolName, string $markedText, ?AIConversation $conversation): ToolResultInjectionScreeningOutcome
    {
        $this->calls++;
        $screeningOutcome = new ToolResultInjectionScreeningOutcome();
        $screeningOutcome->chunkCount = 1;
        $screeningOutcome->answeredChunkCount = 1;
        $screeningOutcome->highestInjectionProbability = 0.99;
        return $screeningOutcome;
    }
}
