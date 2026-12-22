<?php

declare(strict_types=1);

namespace DDD\Presentation\Api\Agents\Conversations\Controller;

use DDD\Domain\AI\Entities\Conversations\StepConfirmations\AgentStepConfirmation;
use DDD\Domain\AI\Services\Connections\AgentConnectionChatStepCardsService;
use DDD\Domain\AI\Services\Conversations\AIConversationsService;
use DDD\Domain\AI\Services\Conversations\Agent\AgentAdminOperatedOwnerInputService;
use DDD\Domain\AI\Services\Conversations\Agent\AgentStepConfirmationsService;
use DDD\Infrastructure\Exceptions\ForbiddenException;
use DDD\Infrastructure\Services\AuthService;
use DDD\Infrastructure\Services\DDDService;
use DDD\Presentation\Api\Agents\Conversations\Dtos\AIConversationStepConfirmationExecutePostRequestDto;
use DDD\Presentation\Api\Agents\Conversations\Dtos\AIConversationStepConfirmationGetRequestDto;
use DDD\Presentation\Api\Agents\Conversations\Dtos\AIConversationStepConfirmationGetResponseDto;
use DDD\Presentation\Base\OpenApi\Attributes\Summary;
use DDD\Presentation\Base\Router\Routes\Get;
use DDD\Presentation\Base\Router\Routes\Post;

/**
 * The owner's click on one step of the chat (`AI.ownerConsent.stepConfirmation.byButtonInChat`):
 * read the stored step an `OwnerStepConfirmation` widget names, run it with the hash the widget carried, or discard it
 * ({@see AgentStepConfirmationsService}). Its own trait, like every route a package update adds: an application mounts
 * it in the controller of its chat when it switches the run button on. Only the owner of the conversation reads, runs
 * or discards its steps. Every answer carries the step's bundle (`bundleSteps`, `bundleHash`): the click on the head
 * of a bundle runs (or discards) the whole list, and a client sends the `bundleHash` it read with the run — 409 when
 * the list changed since, and 409 when a list of several steps is run without it (fail-closed for an old client).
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
        return $this->buildStepConfirmationResponse($agentStepConfirmationsService, $agentStepConfirmationsService->requireStepOfOwner(
            $this->findConversationIdOfStepConfirmation($requestDto, $aiConversationsService),
            (int)$requestDto->stepConfirmationId,
            $this->requireAccountIdOfStepConfirmation()
        ));
    }

    /**
     * The owner's click on "Run": runs the STORED step once — 400 when the hash
     * no longer matches, 403 when it is no longer open or the caller is not the conversation's owner. The head of a
     * bundle runs its whole list: 409 when `bundleHash` differs from the list as stored now, or is missing on a list of
     * several steps. The outcome reaches the conversation as a signal and the agent continues.
     *
     * @throws \DDD\Infrastructure\Exceptions\BadRequestException
     * @throws \DDD\Infrastructure\Exceptions\ConflictException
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
        $aiConversationId = $this->findConversationIdOfStepConfirmation($requestDto, $aiConversationsService);
        $clickingAccountId = $this->requireAccountIdOfStepConfirmation();
        $this->prepareChatThreadsOfStepAnswer($aiConversationId);
        // a verified admin operating the owner's session (an admin login or impersonation): the stored step's call
        // names the admin (AgentToolCallProvenance::isCausedByAdmin()); decided from the request's authentication only
        $adminAccountIdOfClick = $this->findAdminAccountIdOperatingThisRequest();
        $agentStepConfirmation = $adminAccountIdOfClick !== null
            ? $agentStepConfirmationsService->executeClickedByOperatingAdmin(
                $adminAccountIdOfClick,
                $aiConversationId,
                (int)$requestDto->stepConfirmationId,
                $requestDto->contentHash,
                $clickingAccountId,
                $requestDto->bundleHash
            )
            : $agentStepConfirmationsService->execute(
                $aiConversationId,
                (int)$requestDto->stepConfirmationId,
                $requestDto->contentHash,
                $clickingAccountId,
                bundleHash: $requestDto->bundleHash
            );
        $this->showStepAnswerInChat($agentStepConfirmation, $clickingAccountId);
        return $this->buildStepConfirmationResponse($agentStepConfirmationsService, $agentStepConfirmation);
    }

    /**
     * The owner discards a stored step: it never runs. The head of a bundle discards its whole list.
     *
     * @throws \DDD\Infrastructure\Exceptions\BadRequestException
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
        $aiConversationId = $this->findConversationIdOfStepConfirmation($requestDto, $aiConversationsService);
        $clickingAccountId = $this->requireAccountIdOfStepConfirmation();
        $this->prepareChatThreadsOfStepAnswer($aiConversationId);
        $agentStepConfirmation = $agentStepConfirmationsService->discard($aiConversationId, (int)$requestDto->stepConfirmationId, $clickingAccountId);
        $this->showStepAnswerInChat($agentStepConfirmation, $clickingAccountId);
        return $this->buildStepConfirmationResponse($agentStepConfirmationsService, $agentStepConfirmation);
    }

    /**
     * A conversation of a chat thread (Slack): the thread owes the answer of the resumed turn, before the step is
     * answered (a fast worker answers before this request returns)
     */
    /**
     * The account id of the verified admin operating the session of this request
     * ({@see AgentAdminOperatedOwnerInputService::findAdminAccountIdOperatingCurrentRequest()}); null for the owner's
     * own session.
     */
    protected function findAdminAccountIdOperatingThisRequest(): ?int
    {
        /** @var AgentAdminOperatedOwnerInputService $agentAdminOperatedOwnerInputService */
        $agentAdminOperatedOwnerInputService = DDDService::instance()->getService(AgentAdminOperatedOwnerInputService::class);
        return $agentAdminOperatedOwnerInputService->findAdminAccountIdOperatingCurrentRequest();
    }

    protected function prepareChatThreadsOfStepAnswer(int $aiConversationId): void
    {
        /** @var AgentConnectionChatStepCardsService $agentConnectionChatStepCardsService */
        $agentConnectionChatStepCardsService = DDDService::instance()->getService(AgentConnectionChatStepCardsService::class);
        $agentConnectionChatStepCardsService->beforeStepAnswer($aiConversationId);
    }

    /** The step's approval card in a chat thread shows the answer given here (no card: nothing to do) */
    protected function showStepAnswerInChat(AgentStepConfirmation $agentStepConfirmation, int $clickingAccountId): void
    {
        /** @var AgentConnectionChatStepCardsService $agentConnectionChatStepCardsService */
        $agentConnectionChatStepCardsService = DDDService::instance()->getService(AgentConnectionChatStepCardsService::class);
        $agentConnectionChatStepCardsService->afterStepAnsweredInAdmin($agentStepConfirmation, $clickingAccountId);
    }

    /** The answer of a step route: the step and its bundle as stored now */
    protected function buildStepConfirmationResponse(
        AgentStepConfirmationsService $agentStepConfirmationsService,
        AgentStepConfirmation $agentStepConfirmation
    ): AIConversationStepConfirmationGetResponseDto {
        $responseDto = new AIConversationStepConfirmationGetResponseDto();
        $responseDto->agentStepConfirmation = $agentStepConfirmation;
        $responseDto->bundleSteps = $agentStepConfirmationsService->findStepsOfBundle($agentStepConfirmation);
        $responseDto->bundleHash = AgentStepConfirmation::computeBundleHash($responseDto->bundleSteps);
        return $responseDto;
    }

    /** The conversation of a step route, resolved under the customer's write rights (404 when not the caller's to answer) */
    protected function findConversationIdOfStepConfirmation(AIConversationStepConfirmationGetRequestDto $requestDto, AIConversationsService $aiConversationsService): int
    {
        $aiConversationsService->throwErrors = true;
        return (int)$this->findWritableConversation($aiConversationsService, (int)$requestDto->aiConversationId)->id;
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
