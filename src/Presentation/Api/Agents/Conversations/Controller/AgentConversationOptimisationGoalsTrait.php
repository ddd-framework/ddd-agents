<?php

declare(strict_types=1);

namespace DDD\Presentation\Api\Agents\Conversations\Controller;

use DDD\Domain\AI\Entities\Conversations\Agent\OptimisationGoals\AgentOptimisationGoal;
use DDD\Domain\AI\Entities\Conversations\Agent\OptimisationGoals\AgentOptimisationGoals;
use DDD\Domain\AI\Entities\Conversations\AIConversation;
use DDD\Domain\AI\Services\Conversations\Agent\AgentOptimisationGoalsService;
use DDD\Domain\AI\Services\Conversations\AIConversationsService;
use DDD\Infrastructure\Exceptions\BadRequestException;
use DDD\Infrastructure\Exceptions\ForbiddenException;
use DDD\Infrastructure\Exceptions\NotFoundException;
use DDD\Infrastructure\Services\AuthService;
use DDD\Presentation\Api\Agents\Conversations\Dtos\AIConversationOptimisationGoalsGetRequestDto;
use DDD\Presentation\Api\Agents\Conversations\Dtos\AIConversationOptimisationGoalsPostRequestDto;
use DDD\Presentation\Api\Agents\Conversations\Dtos\AIConversationOptimisationGoalsResponseDto;
use DDD\Presentation\Base\OpenApi\Attributes\Summary;
use DDD\Presentation\Base\Router\Routes\Get;
use DDD\Presentation\Base\Router\Routes\Post;

/**
 * The optimisation goals of an existing conversation (`GET` / `POST …/{id}/optimisationGoals`): what it is optimised
 * for (`COST`, `QUALITY`, `SPEED`, in the order of priority), beside the model picker. Its own trait, like every route a
 * package update adds.
 *
 * Access: the application's gate ({@see self::authorizeConversationAccess()}); the read needs the caller's visibility
 * of the conversation, the write its write rights and the access hook
 * {@see self::throwForbiddenUnlessOptimisationGoalsChangeAllowed()}, which by default lets through the accounts holding
 * the right `setOptimisationGoals` ({@see \DDD\Domain\AI\Entities\Conversations\Entitlements\AgentAccountRights::SET_OPTIMISATION_GOALS},
 * mapped to roles in `AI.accountRights`). Everybody else runs under the host's default (`AI.optimisationGoals.default`).
 */
trait AgentConversationOptimisationGoalsTrait
{
    /**
     * The goals the conversation runs under, its own, the host's default and whether the caller may change them. 404
     * for a conversation the caller does not see.
     *
     * @throws ForbiddenException
     * @throws NotFoundException
     */
    #[Get('/{aiConversationId}/optimisationGoals', requirements: ['aiConversationId' => '\d+'])]
    #[Summary('AIConversation Optimisation Goals')]
    public function getAIConversationOptimisationGoals(
        AIConversationOptimisationGoalsGetRequestDto $requestDto,
        AIConversationsService $aiConversationsService,
        AgentOptimisationGoalsService $agentOptimisationGoalsService
    ): AIConversationOptimisationGoalsResponseDto {
        $this->authorizeConversationAccess();
        $requestDto = $this->resolveRequestDtoOfRoutedMethod(__FUNCTION__, $requestDto);
        $aiConversationsService->throwErrors = true;
        $aiConversation = $this->findVisibleConversation($aiConversationsService, (int)$requestDto->aiConversationId);
        return $this->buildOptimisationGoalsResponse($aiConversation, $agentOptimisationGoalsService);
    }

    /**
     * Sets the goals the conversation runs under from its next model call on (an empty list: back to the host's
     * default). 403 unless the access hook lets the caller set them, 404 for a conversation the caller may not write,
     * 400 for a value that is no goal.
     *
     * @throws BadRequestException
     * @throws ForbiddenException
     * @throws NotFoundException
     */
    #[Post('/{aiConversationId}/optimisationGoals', requirements: ['aiConversationId' => '\d+'])]
    #[Summary('AIConversation Optimisation Goals Change')]
    public function changeAIConversationOptimisationGoals(
        AIConversationOptimisationGoalsPostRequestDto $requestDto,
        AIConversationsService $aiConversationsService,
        AgentOptimisationGoalsService $agentOptimisationGoalsService
    ): AIConversationOptimisationGoalsResponseDto {
        $this->authorizeConversationAccess();
        $this->throwForbiddenUnlessOptimisationGoalsChangeAllowed($agentOptimisationGoalsService);
        $requestDto = $this->resolveRequestDtoOfRoutedMethod(__FUNCTION__, $requestDto);
        $unknownGoalNames = AgentOptimisationGoals::findUnknownGoalNames($requestDto->goals);
        if ($unknownGoalNames !== []) {
            throw new BadRequestException('No optimisation goal: ' . implode(', ', $unknownGoalNames) . ' (goals: ' . implode(', ', AgentOptimisationGoal::GOALS) . ').');
        }
        $aiConversationsService->throwErrors = true;
        $aiConversation = $this->findWritableConversation($aiConversationsService, (int)$requestDto->aiConversationId);
        $agentOptimisationGoals = AgentOptimisationGoals::fromList($requestDto->goals);
        if ($aiConversation->getOwnOptimisationGoals()->goals !== $agentOptimisationGoals->goals) {
            $setByAccountId = (int)(AuthService::instance()->getAccount()?->id ?? 0) ?: null;
            $agentOptimisationGoalsService->applyGoalsToConversation($aiConversation, $agentOptimisationGoals, $setByAccountId);
        }
        return $this->buildOptimisationGoalsResponse($aiConversation, $agentOptimisationGoalsService);
    }

    protected function buildOptimisationGoalsResponse(AIConversation $aiConversation, AgentOptimisationGoalsService $agentOptimisationGoalsService): AIConversationOptimisationGoalsResponseDto
    {
        $responseDto = new AIConversationOptimisationGoalsResponseDto();
        $responseDto->aiConversationId = (int)$aiConversation->id;
        $responseDto->goals = $agentOptimisationGoalsService->findGoalsOfConversation($aiConversation)->goals;
        $responseDto->conversationGoals = $aiConversation->getOwnOptimisationGoals()->goals;
        $responseDto->defaultGoals = $agentOptimisationGoalsService->getGoalSettings()->defaultGoals->goals;
        $responseDto->availableGoals = AgentOptimisationGoal::GOALS;
        $responseDto->mayChange = $this->mayChangeOptimisationGoals($agentOptimisationGoalsService);
        return $responseDto;
    }

    /** Whether the caller may change the goals: the hook lets it through. */
    protected function mayChangeOptimisationGoals(AgentOptimisationGoalsService $agentOptimisationGoalsService): bool
    {
        try {
            $this->throwForbiddenUnlessOptimisationGoalsChangeAllowed($agentOptimisationGoalsService);
            return true;
        } catch (ForbiddenException) {
            return false;
        }
    }

    /**
     * The access hook of the change, called after the application's gate and before anything is read. The default:
     * the account holds the right `setOptimisationGoals`. An application overrides it for a rule of its own.
     *
     * @throws ForbiddenException
     */
    protected function throwForbiddenUnlessOptimisationGoalsChangeAllowed(AgentOptimisationGoalsService $agentOptimisationGoalsService): void
    {
        if (!$agentOptimisationGoalsService->mayCurrentAccountSetGoals()) {
            throw new ForbiddenException('Setting the optimisation goals of a conversation is not available for this account.');
        }
    }
}
