<?php

declare(strict_types=1);

namespace DDD\Tests\Agents\Presentation\Mcp\AI;

use DDD\Domain\AI\Entities\Conversations\Agent\OptimisationGoals\AgentOptimisationGoals;
use DDD\Domain\AI\Entities\Conversations\Agent\AgentToolCallProvenance;
use DDD\Presentation\Mcp\Client\Agents\AgentImageGenerationMCPPackage;

/**
 * The picture tools with the conversation's goals and the goals' picture quality fixed by the test, no turn budget and
 * no taken picture names, the root's owner turn text fixed: the cost fence and the set's start run without a container,
 * a database or a drive.
 */
class AgentImageGenerationMCPPackageWithFixedGoalsDouble extends AgentImageGenerationMCPPackage
{
    /** @var string[] The goals of the conversation, most important first */
    public array $goals = [];

    /** @var string|null The quality the goals pick for a call that names none */
    public ?string $goalQuality = null;

    protected function findOptimisationGoalsOfCall(AgentToolCallProvenance $callProvenance): ?AgentOptimisationGoals
    {
        return AgentOptimisationGoals::fromList($this->goals);
    }

    protected function findQualityOfCall(?string $requestedQuality, AgentToolCallProvenance $callProvenance): ?string
    {
        return $requestedQuality !== null && trim($requestedQuality) !== '' ? $requestedQuality : $this->goalQuality;
    }

    /** @var string|null The text of the root conversation's current owner turn a sub-agent reads */
    public ?string $rootOwnerText = null;

    /** @var int[] The root conversations whose owner turn was read */
    public array $rootOwnerTextReads = [];

    protected function findOwnerTextOfRootConversation(int $rootConversationId): ?string
    {
        $this->rootOwnerTextReads[] = $rootConversationId;
        return $this->rootOwnerText;
    }

    protected function findTurnCostLeftInUSD(AgentToolCallProvenance $callProvenance): ?float
    {
        return null;
    }

    public function findTakenPictureNamesOfSet(array $delegationTasks, AgentToolCallProvenance $callProvenance): array
    {
        return [];
    }
}
