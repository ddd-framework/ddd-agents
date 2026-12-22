<?php

declare(strict_types=1);

namespace DDD\Presentation\Api\Agents\Conversations\Controller;

use DDD\Domain\AI\Entities\AgentSpaces\AgentSpace;
use DDD\Domain\AI\Entities\AgentSpaces\Anchors\AgentSpaceKey;
use DDD\Domain\AI\Services\AgentSpaces\AgentSpaceAnchorsService;
use DDD\Domain\AI\Services\AgentSpaces\AgentSpaceMovesService;
use DDD\Domain\AI\Services\AgentSpaces\AgentWorkingContextsService;
use DDD\Domain\AI\Services\Conversations\AIConversationsService;
use DDD\Domain\Common\Entities\Accounts\Account;
use DDD\Infrastructure\Exceptions\BadRequestException;
use DDD\Infrastructure\Exceptions\ConflictException;
use DDD\Infrastructure\Exceptions\ForbiddenException;
use DDD\Infrastructure\Exceptions\InternalErrorException;
use DDD\Infrastructure\Exceptions\NotFoundException;
use DDD\Infrastructure\Exceptions\UnauthorizedException;
use DDD\Infrastructure\Services\AuthService;
use DDD\Infrastructure\Services\DDDService;
use DDD\Presentation\Api\Agents\Conversations\Dtos\AgentSpacesGetRequestDto;
use DDD\Presentation\Api\Agents\Conversations\Dtos\AgentSpacesGetResponseDto;
use DDD\Presentation\Api\Agents\Conversations\Dtos\AIConversationAgentSpaceMovePostRequestDto;
use DDD\Presentation\Api\Agents\Conversations\Dtos\AIConversationAgentSpaceMovePostResponseDto;
use DDD\Presentation\Api\Agents\Conversations\Dtos\AIConversationWorkingContextPostRequestDto;
use DDD\Presentation\Api\Agents\Conversations\Dtos\AIConversationWorkingContextPostResponseDto;
use DDD\Presentation\Base\OpenApi\Attributes\Summary;
use DDD\Presentation\Base\Router\Routes\Get;
use DDD\Presentation\Base\Router\Routes\Post;
use Throwable;

/**
 * The anchored spaces of the caller ({@see AgentSpaceAnchorsService}) for the chat's space chip:
 *
 * - `GET …/agentSpaces?search=&top=&skip=` — the spaces the caller may choose, grouped (Shared, Personal; record kinds
 *   in a later release), with the default space and whether the feature is available (`isAvailable` false: no chip).
 *   Listing never creates a space.
 * - `POST …/{id}/moveToAgentSpace?agentSpaceKey=&confirmSharing=` — switches the caller's own conversation into another
 *   of its spaces and drives one turn with the switch's note ({@see AgentSpaceMovesService}: 400 with the reason, 409
 *   while work of the conversation still runs, 403 `feature_not_available`). With the personal space beside the
 *   application's own spaces (`personal.besideApplicationSpaces`) a conversation of an application space moves into
 *   the personal space too (that space becomes its working context), never back.
 * - `POST …/{id}/workingContext?workingContextAgentSpaceId=` — sets (or, without the id, clears) the working context of
 *   the caller's own conversation of its personal space ({@see AgentWorkingContextsService}: 403
 *   `feature_not_available`, 409 before the column exists, 400 not a personal conversation or an anchored space, 403 a
 *   space the caller may not use). The conversation never moves.
 *
 * Start a conversation in a space with {@see AgentConversationControllerHooksTrait::findAnchoredAgentSpaceOfStartRequest()}
 * and filter the history with the conversations list (`agentSpaceId`, `agentSpaceKind`).
 *
 * Access: the application's gate ({@see self::authorizeConversationAccess()}), then
 * {@see self::throwForbiddenUnlessConversationAgentSpacesAccessAllowed()} (empty by default: the service's rules
 * decide; an application with a narrower rule throws there).
 */
trait AgentConversationAgentSpacesTrait
{
    use AgentConversationControllerHooksTrait;

    /**
     * The spaces the caller may choose.
     *
     * @param AgentSpacesGetRequestDto $requestDto
     * @return AgentSpacesGetResponseDto
     * @throws BadRequestException
     * @throws ForbiddenException
     * @throws InternalErrorException
     * @throws UnauthorizedException
     */
    #[Get('/agentSpaces')]
    #[Summary('AgentSpaces Of The Caller List')]
    public function listAgentSpacesOfCaller(AgentSpacesGetRequestDto $requestDto): AgentSpacesGetResponseDto
    {
        $this->authorizeConversationAccess();
        $this->throwForbiddenUnlessConversationAgentSpacesAccessAllowed();
        $requestDto = $this->resolveRequestDtoOfRoutedMethod(__FUNCTION__, $requestDto);
        return $this->buildAgentSpacesOfCallerResponse($requestDto);
    }

    /**
     * Switches the conversation into another space of the caller and drives one turn with the switch's note.
     *
     * @param AIConversationAgentSpaceMovePostRequestDto $requestDto
     * @param AIConversationsService $aiConversationsService
     * @return AIConversationAgentSpaceMovePostResponseDto
     * @throws BadRequestException
     * @throws ConflictException
     * @throws ForbiddenException
     * @throws InternalErrorException
     * @throws NotFoundException
     * @throws UnauthorizedException
     * @throws Throwable
     */
    #[Post('/{aiConversationId}/moveToAgentSpace', requirements: ['aiConversationId' => '\d+'])]
    #[Summary('AIConversation Move To AgentSpace')]
    public function moveAIConversationToAgentSpace(
        AIConversationAgentSpaceMovePostRequestDto $requestDto,
        AIConversationsService $aiConversationsService
    ): AIConversationAgentSpaceMovePostResponseDto {
        $this->authorizeConversationAccess();
        $this->throwForbiddenUnlessConversationAgentSpacesAccessAllowed();
        $requestDto = $this->resolveRequestDtoOfRoutedMethod(__FUNCTION__, $requestDto);
        return $this->buildConversationMovedToAgentSpaceResponse($requestDto, $aiConversationsService);
    }

    /**
     * Sets or clears the working context of the caller's own conversation of its personal space.
     *
     * @param AIConversationWorkingContextPostRequestDto $requestDto
     * @param AIConversationsService $aiConversationsService
     * @return AIConversationWorkingContextPostResponseDto
     * @throws BadRequestException
     * @throws ConflictException
     * @throws ForbiddenException
     * @throws InternalErrorException
     * @throws NotFoundException
     * @throws UnauthorizedException
     * @throws Throwable
     */
    #[Post('/{aiConversationId}/workingContext', requirements: ['aiConversationId' => '\d+'])]
    #[Summary('AIConversation Working Context Update')]
    public function changeAIConversationWorkingContext(
        AIConversationWorkingContextPostRequestDto $requestDto,
        AIConversationsService $aiConversationsService
    ): AIConversationWorkingContextPostResponseDto {
        $this->authorizeConversationAccess();
        $this->throwForbiddenUnlessConversationAgentSpacesAccessAllowed();
        $requestDto = $this->resolveRequestDtoOfRoutedMethod(__FUNCTION__, $requestDto);
        return $this->buildConversationWorkingContextChangedResponse($requestDto, $aiConversationsService);
    }

    /**
     * The body of the working-context route: reads the conversation under the caller's write rights (404 for a reader
     * of another account's conversation) and changes its working context.
     *
     * @throws BadRequestException
     * @throws ConflictException
     * @throws ForbiddenException
     * @throws InternalErrorException
     * @throws NotFoundException
     * @throws UnauthorizedException
     * @throws Throwable
     */
    protected function buildConversationWorkingContextChangedResponse(
        AIConversationWorkingContextPostRequestDto $requestDto,
        AIConversationsService $aiConversationsService
    ): AIConversationWorkingContextPostResponseDto {
        $authAccount = $this->requireSignedInAccountForAgentSpaces();
        $throwErrorsBefore = $aiConversationsService->enableThrowErrors();
        try {
            $aiConversation = $this->findWritableConversation($aiConversationsService, (int)$requestDto->aiConversationId);
        } finally {
            $aiConversationsService->restoreThrowErrors($throwErrorsBefore);
        }
        /** @var AgentWorkingContextsService $agentWorkingContextsService */
        $agentWorkingContextsService = DDDService::instance()->getService(AgentWorkingContextsService::class);
        $workingContextAgentSpaceId = ($requestDto->workingContextAgentSpaceId ?? 0) > 0 ? (int)$requestDto->workingContextAgentSpaceId : null;
        $agentWorkingContext = $agentWorkingContextsService->changeWorkingContextOfConversation($aiConversation, $authAccount, $workingContextAgentSpaceId);
        $responseDto = new AIConversationWorkingContextPostResponseDto();
        $responseDto->aiConversationId = (int)$aiConversation->id;
        $responseDto->workingContextAgentSpaceId = $workingContextAgentSpaceId;
        $responseDto->isWorkingContextAvailable = $agentWorkingContext->isAvailable();
        return $responseDto;
    }

    /**
     * @throws BadRequestException
     * @throws InternalErrorException
     * @throws UnauthorizedException
     */
    protected function buildAgentSpacesOfCallerResponse(AgentSpacesGetRequestDto $requestDto): AgentSpacesGetResponseDto
    {
        $authAccount = $this->requireSignedInAccountForAgentSpaces();
        /** @var AgentSpaceAnchorsService $agentSpaceAnchorsService */
        $agentSpaceAnchorsService = DDDService::instance()->getService(AgentSpaceAnchorsService::class);
        $agentSpaceChoicesPage = $agentSpaceAnchorsService->findAgentSpaceChoicesPageOfAccount($authAccount, $requestDto->search, $requestDto->top, $requestDto->skip);
        $responseDto = new AgentSpacesGetResponseDto();
        $responseDto->agentSpaceChoices = $agentSpaceChoicesPage->agentSpaceChoices;
        $responseDto->totalCount = $agentSpaceChoicesPage->totalCount;
        $responseDto->defaultAgentSpaceKey = $agentSpaceChoicesPage->defaultAgentSpaceKey;
        $responseDto->isAvailable = $agentSpaceChoicesPage->isAvailable;
        return $responseDto;
    }

    /**
     * The body of the switch: reads the conversation under the caller's write rights (404 for a reader of a colleague's
     * shared conversation) and moves it.
     *
     * @throws BadRequestException
     * @throws ConflictException
     * @throws ForbiddenException
     * @throws InternalErrorException
     * @throws NotFoundException
     * @throws UnauthorizedException
     * @throws Throwable
     */
    protected function buildConversationMovedToAgentSpaceResponse(
        AIConversationAgentSpaceMovePostRequestDto $requestDto,
        AIConversationsService $aiConversationsService
    ): AIConversationAgentSpaceMovePostResponseDto {
        $authAccount = $this->requireSignedInAccountForAgentSpaces();
        $targetAgentSpaceKey = AgentSpaceKey::fromString($requestDto->agentSpaceKey)
            ?? throw new BadRequestException(AgentSpaceAnchorsService::UNKNOWN_AGENT_SPACE_KEY_MESSAGE);
        $throwErrorsBefore = $aiConversationsService->enableThrowErrors();
        try {
            $aiConversation = $this->findWritableConversation($aiConversationsService, (int)$requestDto->aiConversationId);
        } finally {
            $aiConversationsService->restoreThrowErrors($throwErrorsBefore);
        }
        /** @var AgentSpaceMovesService $agentSpaceMovesService */
        $agentSpaceMovesService = DDDService::instance()->getService(AgentSpaceMovesService::class);
        $movedConversation = $agentSpaceMovesService->moveConversationToAgentSpace($aiConversation, $authAccount, $targetAgentSpaceKey, $requestDto->confirmSharing);
        /** @var AgentSpaceAnchorsService $agentSpaceAnchorsService */
        $agentSpaceAnchorsService = DDDService::instance()->getService(AgentSpaceAnchorsService::class);
        $agentSpaceId = (int)AgentSpace::getIdOfStoredAgentSpace($movedConversation->agentSpace);
        $responseDto = new AIConversationAgentSpaceMovePostResponseDto();
        $responseDto->aiConversationId = (int)$movedConversation->id;
        $responseDto->agentSpaceId = $agentSpaceId;
        $responseDto->agentSpaceKey = $targetAgentSpaceKey->toString();
        $responseDto->agentSpaceChoice = $agentSpaceAnchorsService->findAgentSpaceChoiceOfAgentSpaceId($agentSpaceId)
            ?? throw new InternalErrorException('The space of the moved conversation has no anchor.');
        $responseDto->workingContextAgentSpaceId = $movedConversation->workingContextAgentSpaceId ?? null;
        return $responseDto;
    }

    /**
     * The access hook of the space routes: empty by default (the service's rules decide); an application whose rule is
     * narrower (a product flag, a right) throws ForbiddenException (HTTP 403) here.
     */
    protected function throwForbiddenUnlessConversationAgentSpacesAccessAllowed(): void
    {
    }

    /** @throws UnauthorizedException */
    protected function requireSignedInAccountForAgentSpaces(): Account
    {
        $authAccount = AuthService::instance()->getAccount();
        if (!$authAccount instanceof Account) {
            throw new UnauthorizedException('Sign in to use your spaces.');
        }
        return $authAccount;
    }
}
