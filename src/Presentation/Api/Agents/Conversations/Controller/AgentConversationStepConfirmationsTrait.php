<?php

declare(strict_types=1);

namespace DDD\Presentation\Api\Agents\Conversations\Controller;

use DDD\Domain\AI\Services\Conversations\AIConversationsService;
use DDD\Domain\AI\Services\Conversations\Agent\AgentStepConfirmationsService;
use DDD\Infrastructure\Exceptions\ForbiddenException;
use DDD\Infrastructure\Services\AuthService;
use DDD\Presentation\Api\Agents\Conversations\Dtos\AIConversationStepConfirmationExecutePostRequestDto;
use DDD\Presentation\Api\Agents\Conversations\Dtos\AIConversationStepConfirmationGetRequestDto;
use DDD\Presentation\Api\Agents\Conversations\Dtos\AIConversationStepConfirmationGetResponseDto;
use DDD\Presentation\Base\OpenApi\Attributes\Summary;
use DDD\Presentation\Base\Router\Routes\Get;
use DDD\Presentation\Base\Router\Routes\Post;

/**
 * The owner's click on one step of the chat (plan agent-approvals/01, section 7; `AI.ownerConsent.stepConfirmation.byButtonInChat`):
 * read the stored step an `OwnerStepConfirmation` widget names, run it with the hash the widget carried, or discard it
 * ({@see AgentStepConfirmationsService}). Its own trait, like every route a package update adds: an application mounts
 * it in the controller of its chat when it switches the run button on. Only the owner of the conversation reads, runs
 * or discards its steps.
 */
trait AgentConversationStepConfirmationsTrait
{
    use AgentConversationControllerHooksTrait;

    /**
     * A stored step that waits for the owner's click (the OwnerStepConfirmation widget names it): what it does, what
     * follows, its status and, once run, its result. Only the owner of the conversation reads it.
     *
     * @throws \DDD\Infrastructure\Exceptions\ForbiddenException
     * @throws \DDD\Infrastructure\Exceptions\NotFoundException
     */
    #[Get('/{aiConversationId}/stepConfirmations/{stepConfirmationId}', requirements: ['aiConversationId' => '\d+', 'stepConfirmationId' => '\d+'])]
    #[Summary('AIConversation Step Confirmation')]
    public function getStepConfirmation(
        AIConversationStepConfirmationGetRequestDto $requestDto,
        AgentStepConfirmationsService $agentStepConfirmationsService,
        AIConversationsService $aiConversationsService
    ): AIConversationStepConfirmationGetResponseDto {
        $this->authorizeConversationAccess();
        $requestDto = $this->resolveRequestDtoOfRoutedMethod(__FUNCTION__, $requestDto);
        $responseDto = new AIConversationStepConfirmationGetResponseDto();
        $responseDto->agentStepConfirmation = $agentStepConfirmationsService->requireStepOfOwner(
            $this->findConversationIdOfStepConfirmation($requestDto, $aiConversationsService),
            (int)$requestDto->stepConfirmationId,
            $this->requireAccountIdOfStepConfirmation()
        );
        return $responseDto;
    }

    /**
     * The owner's click on "Run" (plan agent-approvals/01, section 7): runs the STORED step once — 400 when the hash
     * no longer matches, 403 when it is no longer open or the caller is not the conversation's owner. The outcome
     * reaches the conversation as a signal and the agent continues.
     *
     * @throws \DDD\Infrastructure\Exceptions\BadRequestException
     * @throws \DDD\Infrastructure\Exceptions\ForbiddenException
     * @throws \DDD\Infrastructure\Exceptions\NotFoundException
     */
    #[Post('/{aiConversationId}/stepConfirmations/{stepConfirmationId}/execute', requirements: ['aiConversationId' => '\d+', 'stepConfirmationId' => '\d+'])]
    #[Summary('AIConversation Step Confirmation Execute')]
    public function executeStepConfirmation(
        AIConversationStepConfirmationExecutePostRequestDto $requestDto,
        AgentStepConfirmationsService $agentStepConfirmationsService,
        AIConversationsService $aiConversationsService
    ): AIConversationStepConfirmationGetResponseDto {
        $this->authorizeConversationAccess();
        $requestDto = $this->resolveRequestDtoOfRoutedMethod(__FUNCTION__, $requestDto);
        $responseDto = new AIConversationStepConfirmationGetResponseDto();
        $responseDto->agentStepConfirmation = $agentStepConfirmationsService->execute(
            $this->findConversationIdOfStepConfirmation($requestDto, $aiConversationsService),
            (int)$requestDto->stepConfirmationId,
            $requestDto->contentHash,
            $this->requireAccountIdOfStepConfirmation()
        );
        return $responseDto;
    }

    /**
     * The owner discards a stored step: it never runs.
     *
     * @throws \DDD\Infrastructure\Exceptions\ForbiddenException
     * @throws \DDD\Infrastructure\Exceptions\NotFoundException
     */
    #[Post('/{aiConversationId}/stepConfirmations/{stepConfirmationId}/discard', requirements: ['aiConversationId' => '\d+', 'stepConfirmationId' => '\d+'])]
    #[Summary('AIConversation Step Confirmation Discard')]
    public function discardStepConfirmation(
        AIConversationStepConfirmationGetRequestDto $requestDto,
        AgentStepConfirmationsService $agentStepConfirmationsService,
        AIConversationsService $aiConversationsService
    ): AIConversationStepConfirmationGetResponseDto {
        $this->authorizeConversationAccess();
        $requestDto = $this->resolveRequestDtoOfRoutedMethod(__FUNCTION__, $requestDto);
        $responseDto = new AIConversationStepConfirmationGetResponseDto();
        $responseDto->agentStepConfirmation = $agentStepConfirmationsService->discard(
            $this->findConversationIdOfStepConfirmation($requestDto, $aiConversationsService),
            (int)$requestDto->stepConfirmationId,
            $this->requireAccountIdOfStepConfirmation()
        );
        return $responseDto;
    }

    /** The conversation of a step route, resolved under the customer's read rights (404 when not visible) */
    protected function findConversationIdOfStepConfirmation(AIConversationStepConfirmationGetRequestDto $requestDto, AIConversationsService $aiConversationsService): int
    {
        $aiConversationsService->throwErrors = true;
        return (int)$this->findVisibleConversation($aiConversationsService, (int)$requestDto->aiConversationId)->id;
    }

    /**
     * The account whose click counts: the authenticated account. The service runs the step only when it owns the
     * conversation.
     *
     * @throws ForbiddenException
     */
    protected function requireAccountIdOfStepConfirmation(): int
    {
        $accountId = AuthService::instance()->getAccount()?->id;
        if ($accountId === null) {
            throw new ForbiddenException('Only the owner of the conversation runs its steps.');
        }
        return (int)$accountId;
    }

}
