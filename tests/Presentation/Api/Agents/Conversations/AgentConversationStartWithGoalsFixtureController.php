<?php

declare(strict_types=1);

namespace DDD\Tests\Agents\Presentation\Api\Agents\Conversations;

use DDD\Domain\AI\Entities\Conversations\AIConversation;
use DDD\Domain\AI\Entities\Conversations\Messages\RunSettings;
use DDD\Domain\AI\Services\Conversations\Agent\AgentOptimisationGoalsService;
use DDD\Presentation\Api\Agents\Conversations\Controller\AgentConversationOptimisationGoalsTrait;
use DDD\Presentation\Api\Agents\Conversations\Controller\AgentConversationStartTrait;
use DDD\Presentation\Api\Agents\Conversations\Dtos\AIConversationStartWithMessagePostRequestDto;
use DDD\Presentation\Api\Agents\Conversations\Dtos\AIConversationStartWithMessagePostResponseDto;
use DDD\Tests\Agents\Domain\AI\Services\Conversations\Agent\OptimisationGoals\AgentOptimisationGoalsServiceDouble;

/** A chat controller that mounts the start beside the goals route (one shared access hook), with a goals service double. */
class AgentConversationStartWithGoalsFixtureController
{
    use AgentConversationStartTrait, AgentConversationOptimisationGoalsTrait;

    public AgentOptimisationGoalsServiceDouble $agentOptimisationGoalsService;

    public function __construct()
    {
        $this->agentOptimisationGoalsService = new AgentOptimisationGoalsServiceDouble();
    }

    public function runSettingsOfStart(AIConversationStartWithMessagePostRequestDto $requestDto, ?RunSettings $runSettings): ?RunSettings
    {
        return $this->buildRunSettingsWithStartOptimisationGoals($requestDto, $runSettings);
    }

    /** @return string[] */
    public function optimisationGoalNamesOfStartedConversation(AIConversation $aiConversation): array
    {
        return $this->findOptimisationGoalNamesOfStartedConversation($aiConversation);
    }

    public function optimisationGoalsStateOfStartedResponse(AIConversationStartWithMessagePostResponseDto $responseDto): AIConversationStartWithMessagePostResponseDto
    {
        $this->addOptimisationGoalsStateToStartedResponse($responseDto);
        return $responseDto;
    }

    protected function findOptimisationGoalsServiceOfStart(): AgentOptimisationGoalsService
    {
        return $this->agentOptimisationGoalsService;
    }

    protected function authorizeConversationAccess(): void
    {
    }
}
