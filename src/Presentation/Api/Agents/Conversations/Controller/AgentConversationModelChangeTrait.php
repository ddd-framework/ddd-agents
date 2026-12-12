<?php

declare(strict_types=1);

namespace DDD\Presentation\Api\Agents\Conversations\Controller;

use DDD\Domain\AI\Services\Conversations\Agent\AIConversationModelCallsService;
use DDD\Domain\AI\Services\Conversations\AIConversationsService;
use DDD\Infrastructure\Exceptions\BadRequestException;
use DDD\Infrastructure\Exceptions\ForbiddenException;
use DDD\Infrastructure\Exceptions\NotFoundException;
use DDD\Presentation\Api\Agents\Conversations\Dtos\AIConversationModelChangePostRequestDto;
use DDD\Presentation\Api\Agents\Conversations\Dtos\AIConversationModelChangePostResponseDto;
use DDD\Presentation\Base\OpenApi\Attributes\Summary;
use DDD\Presentation\Base\Router\Routes\Post;

/**
 * The model change of an existing conversation (`POST …/{id}/model`): the model picker of the chat stores the pick at
 * once, and the next answer runs on it. Its own trait, like every route a package update adds; it brings the picker
 * list ({@see AgentSelectableModelsTrait}) along, because a change is checked against that list. Any model of the list
 * may follow any other: a run switches the skill loading when its model needs it.
 *
 * Access: the application's gate ({@see self::authorizeConversationAccess()}), then the access hook
 * {@see self::throwForbiddenUnlessConversationModelChangeAllowed()}, which refuses by default, then the caller's
 * visibility of the conversation. An application that mounts the route overrides the hook for the accounts that may
 * pick the model:
 *
 *     protected function throwForbiddenUnlessConversationModelChangeAllowed(): void { … who may pick the model … }
 */
trait AgentConversationModelChangeTrait
{
    use AgentSelectableModelsTrait;

    /**
     * Sets the model the next turns of the conversation run on. 403 unless the access hook lets the caller pick the
     * model, 404 for a conversation the caller does not see, 400 for a model that is not on the picker list.
     *
     * @param AIConversationModelChangePostRequestDto $requestDto
     * @param AIConversationsService $aiConversationsService
     * @param AIConversationModelCallsService $aIConversationModelCallsService
     * @return AIConversationModelChangePostResponseDto
     * @throws BadRequestException
     * @throws ForbiddenException
     * @throws NotFoundException
     */
    #[Post('/{aiConversationId}/model', requirements: ['aiConversationId' => '\d+'])]
    #[Summary('AIConversation Model Change')]
    public function changeAIConversationModel(
        AIConversationModelChangePostRequestDto $requestDto,
        AIConversationsService $aiConversationsService,
        AIConversationModelCallsService $aIConversationModelCallsService
    ): AIConversationModelChangePostResponseDto {
        $this->authorizeConversationAccess();
        $this->throwForbiddenUnlessConversationModelChangeAllowed();
        $requestDto = $this->resolveRequestDtoOfRoutedMethod(__FUNCTION__, $requestDto);
        return $this->buildConversationModelChangedResponse($requestDto, $aiConversationsService, $aIConversationModelCallsService);
    }

    /**
     * @throws BadRequestException
     * @throws NotFoundException
     */
    protected function buildConversationModelChangedResponse(
        AIConversationModelChangePostRequestDto $requestDto,
        AIConversationsService $aiConversationsService,
        AIConversationModelCallsService $aIConversationModelCallsService
    ): AIConversationModelChangePostResponseDto {
        $aiConversationsService->throwErrors = true;
        $aiConversation = $this->findWritableConversation($aiConversationsService, (int)$requestDto->aiConversationId);
        $aiModelName = trim($requestDto->aiModelName);
        if ($aiModelName === '' || !$this->findSelectableAgentModels($aIConversationModelCallsService)->containsModelName($aiModelName)) {
            throw new BadRequestException('This model is not on the model picker list.');
        }
        if (($aiConversation->aiModelNameOverride ?? null) !== $aiModelName) {
            $aiConversation->aiModelNameOverride = $aiModelName;
            $aiConversationsService->persistAiModelNameOverride($aiConversation);
        }
        $responseDto = new AIConversationModelChangePostResponseDto();
        $responseDto->aiConversationId = (int)$aiConversation->id;
        $responseDto->aiModelName = $aiModelName;
        return $responseDto;
    }

    /**
     * The access hook of the model change, called after the application's gate and before anything is read. Refuses
     * by default: picking the model changes what a conversation costs. The application overrides it and returns for
     * the accounts that may pick the model.
     *
     * @return void
     * @throws ForbiddenException
     */
    protected function throwForbiddenUnlessConversationModelChangeAllowed(): void
    {
        throw new ForbiddenException('Changing the model of a conversation is not available for this account.');
    }
}
